import hashlib,json,pathlib,tempfile,time,unittest
from types import SimpleNamespace
from unittest.mock import patch
import install_v22 as i
import agent as a

class ReleaseV23(unittest.TestCase):
    def test_versions_and_probe_scripts(self):
        self.assertEqual(i.OLD_VERSION,'22a-dialogue-recovery')
        self.assertEqual(i.VERSION,'23-final-operations')
        self.assertIn("'version':'23-final-operations'",(i.HERE/'agent.py').read_text())
        for script in (i.PROBE,i.DIALOG_PROBE,i.MODEL_PROBE):
            compile(script,'<probe>','exec')
        self.assertIn("wrong='111111' if code[1]!='111111' else '222222'",i.DIALOG_PROBE)
        self.assertNotIn("send('تأكيد الإجراء '+code",i.DIALOG_PROBE)
    def test_existing_digest_exact_and_private(self):
        with tempfile.TemporaryDirectory() as d:
            p=pathlib.Path(d)
            digest=p/'digest.json';digest.write_text('{"status":"staff_report"}');digest.chmod(0o600)
            php='/usr/bin/php8.3'
            def system(*args,**kwargs):
                if args[1]=='show':
                    return SimpleNamespace(returncode=0,stdout=('FragmentPath='+str(p/args[2])+'\nDropInPaths=\n').encode())
                return SimpleNamespace(returncode=0,stdout=b'')
            with patch.object(i,'UNITDIR',p),patch.object(i,'DIGEST',digest),patch.object(i,'system',side_effect=system),patch.object(i,'active',return_value=True):
                for name,content in i.digest_contract(php).items():(p/name).write_bytes(content)
                i.verify_digest(php)
                with patch.object(i,'active',return_value=False):
                    with self.assertRaisesRegex(RuntimeError,'inactive'):i.verify_digest(php)
                digest.chmod(0o644)
                with self.assertRaisesRegex(RuntimeError,'private digest'):i.verify_digest(php)
                digest.chmod(0o600)
                (p/i.DIGEST_UNIT).write_text('modified')
                with self.assertRaisesRegex(RuntimeError,'unit mismatch'):i.verify_digest(php)
    def test_location_article_boundary(self):
        self.assertTrue(a.location_match('نرجس','حي النرجس'))
        self.assertTrue(a.location_match('الرياض','مدينة الرياض'))
        self.assertFalse(a.location_match('نرجس','حي النرجسية'))
    def test_clear_public_search_cancels_server_draft(self):
        cid='demo-test-tg-883';actor=hashlib.sha256(cid.encode()).hexdigest()
        for allowed in (True,False):
            a.SESSION.clear();a.PENDING.clear()
            a.SESSION[actor]={'staff_flow':{'action':'create','stage':'draft','need':'','expires':time.monotonic()+600},
                'at':time.monotonic(),'busy':False,'filters':{},'last_question':'','last_intent':'operations','seen':{},'pending':{}}
            cat={'version':1,'company_id':2,'generated_at':time.time(),'units':[]}
            def model(q,h,*args,**kw):
                self.assertTrue(allowed)
                return a.clean({'intent':'search','city':'الرياض','type':'apartment','transaction':'rent'})
            with patch.object(a,'read_sources',return_value=([],cat)),patch.object(a,'ops_rpc',return_value={'status':'staff_cancelled' if allowed else 'error'}) as rpc:
                out=a.process(cid,'tg-883-1','أريد شقة للإيجار في الرياض',model)
            rpc.assert_called_once_with(actor,'staff_cancel')
            self.assertEqual(out['kind'],'search' if allowed else 'operations')
            self.assertEqual('staff_flow' in a.SESSION[actor],not allowed)

    def test_rollback_restores_v22a_and_reuses_digest(self):
        # Simulate failure after new runtime starts; no actual services or database touched.
        with tempfile.TemporaryDirectory() as d:
            p=pathlib.Path(d);root=p/'runtime';root.mkdir()
            php=p/'php';php.write_text('')
            (root/'config.json').write_text(json.dumps({'php':str(php)}))
            paths={n:root/n for n in i.PATHS}
            old={n:('old '+n).encode() for n in paths}
            for n,f in paths.items():f.write_bytes(old[n])
            hashes={n:i.sha(b) for n,b in old.items()}
            events=[]
            def system(*args,**kwargs):
                events.append(args)
                if args[:2]==('docker','exec') and args[-1]==i.PROBE:
                    return SimpleNamespace(returncode=1,stdout=b'test forced failure\n',stderr=b'')
                return SimpleNamespace(returncode=0,stdout=b'',stderr=b'')
            def replace(f,b,st):f.write_bytes(b)
            def restart(version,digest):
                events.append(('runtime',version,digest))
                self.assertEqual(i.sha(paths['agent.py'].read_bytes()),digest)
            def as_site(php,op,*args,**kwargs):
                return '{"status":"ok"}' if op=='preflight' else 'staff:OK'
            backup=p/'backup';backup.mkdir()
            with patch.multiple(i,ROOT=root,PATHS=paths,OLD=hashes),patch.object(i,'verify'),patch.object(i,'system',side_effect=system),patch.object(i,'as_site',side_effect=as_site),patch.object(i,'wait_socket'),patch.object(i.tempfile,'mkdtemp',return_value=str(backup)),patch.object(i.r,'replace_bytes',side_effect=replace),patch.object(i.r,'restart_and_verify',side_effect=restart),patch.object(i,'refresh_digest') as refresh,patch.object(i,'verify_digest') as digest:
                with self.assertRaisesRegex(RuntimeError,'HTTP acceptance failed'):i.main()
            for n,f in paths.items():self.assertEqual(f.read_bytes(),old[n])
            self.assertIn(('runtime',i.VERSION,i.sha((i.HERE/'agent.py').read_bytes())),events)
            self.assertIn(('runtime',i.OLD_VERSION,hashes['agent.py']),events)
            refresh.assert_called_once()
            digest.assert_called_once_with(str(php))
            self.assertFalse(any('disable' in cmd or 'enable' in cmd or 'daemon-reload' in cmd for cmd in events))
