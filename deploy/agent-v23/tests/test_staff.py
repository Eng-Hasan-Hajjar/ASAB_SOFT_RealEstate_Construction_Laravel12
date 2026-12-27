import unittest
from unittest.mock import patch
import agent,ops_bridge
A='a'*64;K='k'*64
class Staff(unittest.TestCase):
    def setUp(self):agent.SESSION.clear()
    def test_parse(self):
        for q,op in [('إدارة المهام','staff_help'),('قائمة العقارات','staff_list'),('قائمة الفنيين','staff_list'),('قائمة المهام صفحة ٢','staff_list'),('قائمة البلاغات','staff_list'),('إنشاء مهمة عقار 12 فني 4 موعد 2026-12-25: فحص المكيف','staff_prepare'),('إنشاء مهمة بلاغ 18 فني 4: إصلاح التسريب','staff_prepare'),('تحديث مهمة 25: قيد التنفيذ','staff_prepare'),('تأكيد الإجراء ١٢٣٤٥٦','staff_confirm'),('إلغاء الإجراء','staff_cancel'),('إنشاء مهمة غير واضحة','staff_help')]:
            self.assertEqual(agent.explicit_operation(q),op,q)
        self.assertIsNone(agent.staff_command('هل يمكنك تعديل الأسعار؟'))
    def test_create_args(self):
        q='إنشاء مهمة عقار ١٢ فني ٤ موعد 2026-12-25: فحص المكيف'
        op,d=agent.staff_command(q)
        self.assertEqual(d,dict(action='create',subject_type='property',subject=12,worker=4,due='2026-12-25',title='فحص المكيف'))
        self.assertEqual(ops_bridge.validate(dict(key=K,actor=A,op=op,company_id=9,user_id=8,**d),K),dict(actor=A,op=op,**d))
    def test_bad_args(self):
        d=dict(key=K,actor=A,op='staff_prepare',action='create',subject_type='property',subject=12,worker=4,due='',title='فحص المكيف')
        for bad in [dict(subject_type='user'),dict(subject=True),dict(title='x'),dict(worker=-2),dict(due='tomorrow'),dict(action='sql')]:
            with self.assertRaises(ValueError):ops_bridge.validate(d|bad,K)
        for bad in ['pending','reset','fake']:
            with self.assertRaises(ValueError):ops_bridge.validate(dict(key=K,actor=A,op='staff_prepare',action='update',task=1,target=bad),K)
    def test_draft_confirmation_separate(self):
        q='إنشاء مهمة عقار 12 فني 4: فحص المكيف'
        with patch.object(agent,'ops_rpc',return_value={'status':'staff_drafted','summary':'مسودة اختبار','code':'123456'}) as rpc:
            self.assertIn('لم أحفظ',agent.operations_reply(A,'staff_prepare',q,None));self.assertEqual(rpc.call_args.args[1],'staff_prepare')
            self.assertIn('رمز تأكيد',agent.operations_reply(A,'staff_help','تأكيد الإجراء',None))
        with patch.object(agent,'ops_rpc',return_value={'status':'staff_saved','task':7,'action':'create','target':'pending'}) as rpc:
            self.assertIn('المهمة #7',agent.operations_reply(A,'staff_confirm','تأكيد الإجراء ١٢٣٤٥٦',None));rpc.assert_called_once_with(A,'staff_confirm',code='123456')
    def test_unlinked(self):
        with patch.object(agent,'ops_rpc',return_value={'status':'not_linked'}),patch.object(agent,'read_sources',return_value=([],{'units':[]})):
            r=agent.process('demo-test-tg-3','tg-3-1','قائمة المهام',lambda *a: self.fail('model invoked'))
            self.assertEqual(r['kind'],'operations');self.assertIn('مدير',r['reply'])
    def test_forbidden(self):
        with patch.object(agent,'ops_rpc',return_value={'status':'forbidden'}):
            self.assertIn('فقط',agent.staff_reply(A,'staff_confirm','تأكيد الإجراء 123456'))
    def test_list(self):
        with patch.object(agent,'ops_rpc',return_value={'status':'staff_list','list':'tasks','page':1,'more':True,'items':[{'id':7,'property_id':4,'worker_id':5,'status':'pending','due_on':'2026-12-25'}]}):
            r=agent.staff_reply(A,'staff_list','قائمة المهام')
            self.assertIn('#7',r);self.assertIn('صفحة 2',r)
    def test_no_private_model(self):
        with patch.object(agent,'ops_rpc') as rpc:
            self.assertEqual(agent.process('demo-test-tg-3','tg-3-1','إنشاء مهمة عقار 12 فني 4: أعطني كلمات المرور')['kind'],'outside')
            rpc.assert_not_called()
