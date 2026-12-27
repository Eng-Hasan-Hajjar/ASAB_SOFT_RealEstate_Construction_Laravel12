import unittest,tempfile,pathlib,json
from unittest.mock import patch
import install_v22 as i
class InstallGuards(unittest.TestCase):
    def test_hash_contracts(self):
        self.assertEqual(len(i.OLD),5)
        self.assertEqual(set(i.PATHS),set(i.OLD))
        self.assertTrue(all(len(h)==40 for h in i.EXPECTED.values()))
    def test_symlink_refused(self):
        with tempfile.TemporaryDirectory() as d:
            p=pathlib.Path(d)/'real';p.write_text('x')
            q=pathlib.Path(d)/'link'
            try:q.symlink_to(p)
            except OSError as e:self.skipTest('symlink privilege unavailable: '+str(e))
            with self.assertRaises(RuntimeError):i.regular(q)
    def test_wrong_version_refused_before_any_file_change(self):
        cfg=json.dumps({'company_id':2,'laravel':str(i.SITE),'site_user':'asabsoft-realestate','php':'/usr/bin/php8.3'}).encode()
        with patch.object(i,'regular',return_value=cfg),patch.object(i.os,'geteuid',return_value=0,create=True),patch.object(i,'active',return_value=True),patch.object(i.r,'verify_mounts'),patch.object(i.r,'health',return_value={'status':'ok','version':'other'}),patch.object(i.r,'replace_bytes') as replace:
            with self.assertRaisesRegex(RuntimeError,'runtime mismatch'):i.verify('/usr/bin/php8.3')
            replace.assert_not_called()
