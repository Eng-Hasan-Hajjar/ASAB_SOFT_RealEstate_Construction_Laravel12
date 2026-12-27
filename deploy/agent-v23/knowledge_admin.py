"""Root-only atomic publication of explicitly approved, customer-facing knowledge."""
import json, os, pathlib, re, sys, tempfile, time
ROOT=pathlib.Path('/opt/asabsoft-realestate-v17')
def validate(d):
    if not isinstance(d,dict) or set(d)!={'schema_version','company','items'} or d['schema_version']!=1 or d['company']!='aswar-alkhaleej':
        raise ValueError('invalid knowledge schema/company')
    if not isinstance(d['items'],list) or len(d['items'])>200:raise ValueError('max 200 items')
    seen=set()
    for x in d['items']:
        if not isinstance(x,dict) or set(x)!={'id','title','answer','approved_public'} or x['approved_public'] is not True:raise ValueError('explicit public approval required')
        if not isinstance(x['id'],str) or not re.fullmatch(r'[A-Za-z0-9_-]{1,40}',x['id']) or x['id'] in seen:raise ValueError('invalid/duplicate id')
        seen.add(x['id'])
        for k,cap in [('title',160),('answer',1800)]:
            if not isinstance(x[k],str) or not x[k].strip() or len(x[k])>cap:raise ValueError('invalid text')
    return d
def atomic(path,data):
    fd,tmp=tempfile.mkstemp(dir=path.parent,prefix='.v17-')
    try:
        with os.fdopen(fd,'w',encoding='utf8') as f:
            json.dump(data,f,ensure_ascii=False);f.flush();os.fsync(f.fileno())
            if hasattr(os,'fchmod'):os.fchmod(f.fileno(),0o644)
        if not hasattr(os,'fchmod'):os.chmod(tmp,0o644)
        os.replace(tmp,path)
    finally:
        if os.path.exists(tmp):os.unlink(tmp)
def main():
    if os.geteuid()!=0 or len(sys.argv)!=3 or sys.argv[1] not in ('import','merge'):raise SystemExit('Usage: knowledge_admin.py import|merge FILE.json (root)')
    src=pathlib.Path(sys.argv[2])
    if src.stat().st_size>300000:raise SystemExit('max 300 KB')
    d=validate(json.loads(src.read_text()))
    path=ROOT/'data/knowledge.json'
    if path.exists():
        prev=validate(json.loads(path.read_text()))
        backup=ROOT/'knowledge-backups';backup.mkdir(mode=0o700,exist_ok=True)
        snapshot=backup/f'knowledge-{time.time_ns()}.json'
        snapshot.write_text(json.dumps(prev,ensure_ascii=False));os.chmod(snapshot,0o600)
        if sys.argv[1]=='merge':
            combined={x['id']:x for x in prev['items']}
            combined.update({x['id']:x for x in d['items']})
            d=validate(dict(d,items=list(combined.values())))
    atomic(path,d)
    print('PUBLIC_KNOWLEDGE_PUBLISHED',len(d['items']))
if __name__=='__main__':main()
