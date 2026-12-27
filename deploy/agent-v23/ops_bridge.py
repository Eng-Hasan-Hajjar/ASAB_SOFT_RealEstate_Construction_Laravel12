"""Private Unix socket; only the real-estate runtime authenticates. No network listener."""
import hmac,json,os,pathlib,re,socketserver,subprocess,sys,unicodedata

def clean_title(value):
    if not isinstance(value,str) or not 3<=len(value.strip())<=190:return False
    return not any(unicodedata.category(c) in ('Cc','Cf','Cs','Co','Cn','Zl','Zp') for c in value)
ROOT=pathlib.Path('/opt/asabsoft-realestate-v17')
APP=ROOT/'v19-ops'
SOCKET=ROOT/'data/ops/operations.sock'
SITE='/home/asabsoft-realestate/htdocs/realestate.asabsoft.ai'
OPS={'challenge','unlink','status','occupancy','leases','maintenance','tasks','alerts','invoices','draft','confirm','cancel','staff_list','staff_prepare','staff_confirm','staff_cancel','staff_context','staff_lookup','staff_report','conv_load','conv_save','interaction_log'}
def validate(d,key):
    if not isinstance(d,dict) or not isinstance(d.get('key'),str) or not hmac.compare_digest(d['key'],key):raise ValueError()
    if not re.fullmatch('[a-f0-9]{64}',d.get('actor','')) or d.get('op') not in OPS:raise ValueError()
    op=d['op'];out={'actor':d['actor'],'op':op}
    if 'channel' in d and d['channel'] is not None:
        if d['channel'] not in ('telegram','whatsapp','web'):raise ValueError()
        out['channel']=d['channel']
    if 'web_user' in d and d['web_user'] is not None:
        if type(d['web_user']) is not int or not 1<=d['web_user']<=2147483647:raise ValueError()
        out['web_user']=d['web_user']
    if op=='conv_load':
        pass
    elif op=='conv_save':
        conv=d.get('conv')
        if not isinstance(conv,dict):raise ValueError()
        if len(json.dumps(conv,ensure_ascii=False).encode('utf-8'))>11000:raise ValueError()
        out['conv']=conv
    elif op=='interaction_log':
        s=d.get('intent','');m=d.get('message','');r=d.get('response','')
        if not isinstance(s,str) or len(s)>60 or not isinstance(m,str) or len(m)>1200 or not isinstance(r,str) or len(r)>2500:raise ValueError()
        if d.get('action_state') not in ('read_only','proposed','completed','cancelled','denied','failed'):raise ValueError()
        if type(d.get('db_verified')) is not bool or type(d.get('duration_ms')) is not int or not 0<=d['duration_ms']<=600000:raise ValueError()
        tid=d.get('trace_id','')
        if not isinstance(tid,str) or not re.fullmatch(r'[A-Za-z0-9_-]{0,40}',tid):raise ValueError()
        out.update(intent=s,message=m,response=r,action_state=d['action_state'],db_verified=d['db_verified'],duration_ms=d['duration_ms'],trace_id=tid)
        for k,lim in (('action_status',60),('record_ref',120)):
            v=d.get(k)
            if v is not None:
                if not isinstance(v,str) or len(v)>lim:raise ValueError()
                out[k]=v
    elif op=='occupancy':
        if d.get('type','') not in ('','apartment'):raise ValueError()
        out['type']=d.get('type','')
    elif op in ('confirm','staff_confirm'):
        if not re.fullmatch('[0-9]{6}',d.get('code','')):raise ValueError()
        out['code']=d['code']
    elif op=='draft':
        q=d.get('description')
        if not isinstance(q,str) or not 4<=len(q)<=900 or any(ord(c)<32 or ord(c)==127 or ord(c) in (0x2028,0x2029) for c in q):raise ValueError()
        out['description']=q
    elif op=='staff_list':
        if d.get('list') not in ('properties','workers','tasks','tickets') or type(d.get('page')) is not int or not 1<=d['page']<=1000:raise ValueError()
        out.update(list=d['list'],page=d['page'])
    elif op=='staff_lookup':
        q=d.get('query');kind=d.get('kind');prop=d.get('property',0)
        if kind not in ('property','worker','task','ticket') or not isinstance(q,str) or not 1<=len(q.strip())<=190 or any(ord(c)<32 or ord(c)==127 for c in q):raise ValueError()
        if type(prop) is not int or not 0<=prop<=2147483647 or (prop and kind!='task'):raise ValueError()
        out.update(kind=kind,query=q.strip(),property=prop)
    elif op=='staff_prepare':
        def pos(k):return type(d.get(k)) is int and 1<=d[k]<=2147483647
        if d.get('action')=='update':
            if not pos('task') or d.get('target') not in ('in_progress','done','cancelled'):raise ValueError()
            out.update(action='update',task=d['task'],target=d['target'])
        elif d.get('action')=='ticket_assign':
            if not pos('ticket') or not pos('worker'):raise ValueError()
            out.update(action='ticket_assign',ticket=d['ticket'],worker=d['worker'])
        elif d.get('action')=='ticket_update':
            if not pos('ticket') or d.get('target') not in ('under_review','in_progress','waiting','resolved','closed','cancelled'):raise ValueError()
            out.update(action='ticket_update',ticket=d['ticket'],target=d['target'])
        elif d.get('action')=='ticket_create':
            title=d.get('title');due=d.get('due','')
            if not pos('subject') or d.get('subject_type')!='common_area':raise ValueError()
            if not clean_title(title):raise ValueError()
            if not isinstance(due,str) or (due and not re.fullmatch(r'20[0-9]{2}-[0-9]{2}-[0-9]{2}',due)):raise ValueError()
            out.update(action='ticket_create',subject_type='common_area',subject=d['subject'],title=title.strip(),due=due)
        elif d.get('action')=='create':
            title=d.get('title');due=d.get('due','')
            if not pos('subject') or not pos('worker') or d.get('subject_type') not in ('property','ticket'):raise ValueError()
            if not clean_title(title):raise ValueError()
            if not isinstance(due,str) or (due and not re.fullmatch(r'20[0-9]{2}-[0-9]{2}-[0-9]{2}',due)):raise ValueError()
            out.update(action='create',subject_type=d['subject_type'],subject=d['subject'],worker=d['worker'],title=title.strip(),due=due)
        else:raise ValueError()
    return out
class Handler(socketserver.StreamRequestHandler):
    def handle(self):
        try:
            self.request.settimeout(4)
            raw=self.rfile.readline(16385)
            if not raw.endswith(b'\n') or len(raw)>16384:raise ValueError()
            d=validate(json.loads(raw),self.server.key)
            p=subprocess.run([self.server.php,str(APP/'ops_cli.php'),SITE],input=json.dumps(d,ensure_ascii=False).encode(),capture_output=True,timeout=10)
            if p.returncode or len(p.stdout)>16384:raise ValueError()
            data=json.loads(p.stdout)
            if not isinstance(data,dict) or 'status' not in data:raise ValueError()
        except Exception:
            data={'status':'error'}
        try:self.wfile.write(json.dumps(data,ensure_ascii=False).encode()+b'\n')
        except OSError:pass
def main():
    if os.getuid()==0 or len(sys.argv)!=2:raise RuntimeError('requires site uid and PHP')
    if SOCKET.exists():
        if not SOCKET.is_socket():raise RuntimeError('unexpected socket path')
        SOCKET.unlink()
    with socketserver.UnixStreamServer(str(SOCKET),Handler) as server:
        server.key=(APP/'secret').read_text().strip();server.php=sys.argv[1]
        if len(server.key)!=64:raise RuntimeError('key invalid')
        os.chmod(SOCKET,0o660)
        server.serve_forever()
if __name__=='__main__':main()
