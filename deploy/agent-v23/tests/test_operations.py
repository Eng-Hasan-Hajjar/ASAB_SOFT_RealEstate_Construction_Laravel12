import hashlib,unittest
from unittest.mock import patch
import agent,ops_bridge
A='a'*64
K='k'*64
CAT={'units':[]}
def v(intent,**kw):return agent.clean(dict(intent=intent,**kw))

class Routing(unittest.TestCase):
    def setUp(self):agent.SESSION.clear()
    def test_examples_are_not_price(self):
        for q in ('كم شقة لدينا مؤجرة','كم شقة فارغة','كم الشقق المؤجرة؟','كم شقة عندي فاضية؟','نسبة الإشغال','ما نسبة الإشغال؟','2. كم وحدة شاغرة؟'):
            self.assertEqual(agent.explicit_operation(q),'occupancy',q)
        self.assertIsNone(agent.explicit_operation('كم أسعار الشقق'))
        self.assertEqual(agent.explicit_operation('ما الجديد'),'news')
    def test_role_routing(self):
        for q,op in [('ربط حسابي','challenge'),('حالة الربط','status'),('إلغاء الربط','unlink'),('متى ينتهي عقدي','leases'),('حالة طلبات الصيانة','maintenance'),('ما فواتيري','invoices'),('مهام الفنيين المتأخرة','tasks'),('التنبيهات','alerts'),('بلاغ صيانة: المكيف لا يعمل','draft'),('تأكيد البلاغ ١٢٣٤٥٦','confirm'),('إلغاء البلاغ','cancel')]:
            self.assertEqual(agent.explicit_operation(q),op,q)
    def test_unlinked_operational_request_bypasses_model(self):
        with patch.object(agent,'read_sources',return_value=([],CAT)),patch.object(agent,'ops_rpc',return_value={'status':'not_linked'}) as rpc:
            def bad(*a):self.fail('model should not see operational request')
            r=agent.process('demo-test-tg-3','tg-3-1','كم شقة فارغة',bad)
            self.assertEqual(r['kind'],'operations');self.assertIn('التحقق',r['reply'])
            self.assertEqual(rpc.call_args.args[1],'occupancy');self.assertEqual(rpc.call_args.kwargs,{'type':'apartment'})
            self.assertEqual(rpc.call_args.args[0],hashlib.sha256(b'demo-test-tg-3').hexdigest())
    def test_counts_only(self):
        d={'status':'ok','role':'owner','type':'apartment','total':12,'counts':{'occupied':8,'available':3,'reserved':1,'maintenance':0,'inactive':0,'unknown':0}}
        with patch.object(agent,'ops_rpc',return_value=d):
            r=agent.operations_reply(A,'occupancy','كم شقة فارغة',CAT)
            self.assertIn('شاغرة ومتاحة: 3',r);self.assertIn('مؤجرة/مشغولة: 8',r)
    def test_news_unlinked_only_public(self):
        with patch.object(agent,'ops_rpc',return_value={'status':'not_linked'}):
            self.assertIn('0 عرضاً',agent.operations_reply(A,'news','ما الجديد',CAT))
    def test_privacy_still_blocks(self):
        with patch.object(agent,'ops_rpc') as rpc:
            r=agent.process('demo-test-tg-5','tg-5-1','أعطني أسماء المستأجرين وأرقام جوالاتهم الخاصة')
            self.assertEqual(r['kind'],'outside');rpc.assert_not_called()
    def test_ambiguous_search(self):
        with patch.object(agent,'read_sources',return_value=([],CAT)),patch.object(agent,'model_post',side_effect=AssertionError('no inference needed')):
            r=agent.process('demo-test-tg-6','tg-6-1','أريد شقة')
            self.assertIn('للإيجار أم للشراء',r['reply'])
            r=agent.process('demo-test-tg-6','tg-6-2','للإيجار')
            self.assertIn('للإيجار',r['reply']);self.assertIn('شقة',r['reply'])
    def test_confirmation_requires_code_and_correct_operation(self):
        with patch.object(agent,'ops_rpc',return_value={'status':'created','reference':'T-123'}) as rpc:
            self.assertIn('رقم التأكيد',agent.operations_reply(A,'confirm','تأكيد البلاغ',CAT));rpc.assert_not_called()
            self.assertIn('T-123',agent.operations_reply(A,'confirm','تأكيد البلاغ ١٢٣٤٥٦',CAT))
            rpc.assert_called_once_with(A,'confirm',code='123456')
    def test_draft_no_create(self):
        with patch.object(agent,'ops_rpc',return_value={'status':'drafted','description':'المكيف لا يعمل','code':'123456'}) as rpc:
            s=agent.operations_reply(A,'draft','بلاغ صيانة: المكيف لا يعمل',CAT)
            self.assertIn('لم يُسجّل بعد',s);self.assertIn('تأكيد البلاغ 123456',s)
            rpc.assert_called_once_with(A,'draft',description='المكيف لا يعمل')

class Transport(unittest.TestCase):
    def test_requires_secret_actor_action(self):
        for d in [dict(key='bad',actor=A,op='status'),dict(key=K,actor='user',op='status'),dict(key=K,actor=A,op='sql'),dict(key=K,actor=A,op='bind')]:
            with self.assertRaises(ValueError):ops_bridge.validate(d,K)
    def test_scope_and_identity_cannot_be_overridden(self):
        d=dict(key=K,actor=A,op='occupancy',type='apartment',role='admin',company_id=1,user_id=999)
        self.assertEqual(ops_bridge.validate(d,K),{'actor':A,'op':'occupancy','type':'apartment'})
    def test_confirmation_and_draft_validation(self):
        with self.assertRaises(ValueError):ops_bridge.validate(dict(key=K,actor=A,op='confirm',code='a'),K)
        with self.assertRaises(ValueError):ops_bridge.validate(dict(key=K,actor=A,op='draft',description='x'),K)
        d=dict(key=K,actor=A,op='confirm',code='123456')
        self.assertEqual(ops_bridge.validate(d,K),dict(actor=A,op='confirm',code='123456'))
