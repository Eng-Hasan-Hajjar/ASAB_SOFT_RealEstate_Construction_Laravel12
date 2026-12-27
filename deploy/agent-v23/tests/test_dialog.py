import unittest,time
from unittest.mock import patch
import agent as a,ops_bridge
A='a'*64;K='k'*64;CAT={'units':[]}
P={'id':7,'label':'عمارة القرينية','detail':'الرياض'}
W={'id':5,'label':'محمد الحارس الأول','detail':'حارس'}
T={'id':8,'label':'تفقد المدخل','detail':'عقار #7','property_id':7}
INITIAL='خلي محمد الحارس يتفقد مدخل عمارة القرينية بكرا'
class Dialogue(unittest.TestCase):
    def setUp(self):
        a.SESSION.clear();self.ctx={};self.calls=[]
    def rpc(self,actor,op,**d):
        self.calls.append((actor,op,d))
        if op=='staff_context':return {'status':'staff_context','today':'2026-12-24'}
        if op=='staff_cancel':return {'status':'staff_cancelled'}
        if op=='staff_lookup':return {'status':'staff_matches','items':{'property':[P],'worker':[W],'task':[T]}[d['kind']],'more':False}
        if op=='staff_prepare':return {'status':'staff_drafted','summary':'مسودة اختبار','code':'123456'}
        if op=='staff_confirm':return {'status':'staff_saved','task':8,'target':'pending','action':'create'}
        raise AssertionError(op)
    def turn(self,q,ctx=None):
        with patch.object(a,'ops_rpc',side_effect=self.rpc):
            return a.staff_dialog(A,q,self.ctx if ctx is None else ctx,time.monotonic()+50)
    def test_create_natural_whole_request(self):
        self.assertIn(P['label'],self.turn(INITIAL))
        self.assertIn(W['label'],self.turn('نعم'))
        reply=self.turn('أي أوكي')
        self.assertIn('تأكيد الإجراء 123456',reply)
        self.assertEqual(self.calls[-1][2],{'action':'create','subject_type':'property','subject':7,'worker':5,'title':'يتفقد مدخل عمارة القرينية','due':'2026-12-25'})
        self.assertIn('الرمز',self.turn('نعم'))
        self.assertNotIn('staff_confirm',[x[1] for x in self.calls])
    def test_ambiguity_requires_choice(self):
        orig=self.rpc
        def rpc(actor,op,**d):
            if op=='staff_lookup' and d['kind']=='property':
                return {'status':'staff_matches','items':[P,{'id':9,'label':'عمارة القرينية 2'}],'more':False}
            return orig(actor,op,**d)
        with patch.object(a,'ops_rpc',side_effect=rpc):
            self.assertIn('عدة',a.staff_dialog(A,INITIAL,self.ctx,time.monotonic()+50))
            self.assertIn('عدة',a.staff_dialog(A,'نعم',self.ctx,time.monotonic()+50))
            self.assertIn(W['label'],a.staff_dialog(A,'2',self.ctx,time.monotonic()+50))
            a.staff_dialog(A,'نعم',self.ctx,time.monotonic()+50)
        self.assertEqual(self.calls[-1][2]['subject'],9)
    def test_missing_slots(self):
        with patch.object(a,'dialog_extract',return_value={'action':'create','title':'تنظيف المدخل'}):
            self.assertIn('اسم العقار',self.turn('سجل مهمة تنظيف المدخل'))
        self.assertIn(P['label'],self.turn('عمارة القرينية'))
        self.assertIn('من العامل',self.turn('نعم'))
        self.assertIn(W['label'],self.turn('محمد الحارس'))
        self.assertIn('موعد',self.turn('نعم'))
        self.assertIn('تأكيد الإجراء',self.turn('دون موعد'))
        self.assertEqual(self.calls[-1][2]['due'],'')
    def test_update_name(self):
        with patch.object(a,'dialog_extract',return_value={'action':'update','property':'عمارة القرينية','task':'تفقد المدخل','target':'done'}):
            self.assertIn(P['label'],self.turn('حدث مهمة تفقد المدخل في عمارة القرينية إلى منجزة'))
        self.assertIn(T['label'],self.turn('نعم'))
        self.assertIn('تأكيد الإجراء',self.turn('نعم'))
        self.assertEqual(self.calls[-1][2],{'action':'update','task':8,'target':'done'})
    def test_correction_after_draft(self):
        self.turn(INITIAL);self.turn('نعم');self.turn('نعم')
        self.assertIn('تأكيد الإجراء',self.turn('أضف تفقد الإنارة كمان'))
        self.assertIn('الإنارة',self.calls[-1][2]['title'])
        self.assertEqual([x[1] for x in self.calls].count('staff_cancel'),2)
    def test_cancel(self):
        self.turn(INITIAL)
        self.assertIn('ألغيت',self.turn('إلغاء'))
        self.assertNotIn('staff_flow',self.ctx)
    def test_denied_no_lookups(self):
        with patch.object(a,'ops_rpc',return_value={'status':'forbidden'}) as rpc:
            self.assertIn('المدير',a.staff_dialog(A,INITIAL,self.ctx,time.monotonic()+50))
            rpc.assert_called_once_with(A,'staff_context')
    def test_wrong_actor_context(self):
        self.turn(INITIAL)
        other={}
        with patch.object(a,'dialog_extract',return_value={}):
            self.assertIn('إنشاء مهمة جديدة',self.turn('نعم',other))
        self.assertNotIn('property_choice',other['staff_flow'])
    def test_bare_number_no_id(self):
        self.assertEqual(a.dialog_ref('العقار رقم ١٠١'),'101')
        self.assertEqual(a.dialog_ref('ID 101'),'#101')
        self.assertEqual(a.dialog_ref('#101'),'#101')
        with patch.object(a,'dialog_extract',return_value={'action':'create','property':'101'}),patch.object(a,'ops_rpc',side_effect=[{'status':'staff_context','today':'2026-12-24'},{'status':'staff_cancelled'},{'status':'staff_matches','items':[],'more':False}]):
            self.assertIn('رقم وحدة',a.staff_dialog(A,'سجل مهمة للعقار 101',self.ctx,time.monotonic()+50))
    def test_model_evidence(self):
        d=a.dialog_clean_extract({'a':'create','p':'عمارة النور','w':'محمد','t':'تنظيف المدخل','d':'بكرا'},'كلف محمد تنظيف المدخل بكرا')
        self.assertNotIn('property',d);self.assertEqual(d['worker'],'محمد')
        d=a.dialog_clean_extract({'a':'update','k':'#101','s':'منجزة'},'حدث مهمة 101')
        self.assertNotIn('task',d);self.assertNotIn('target',d)
        with self.assertRaises(ValueError):a.dialog_clean_extract({'a':'create','sql':'DROP'},'x')
    def test_model_date(self):
        for text,expected in [('غداً','2026-12-25'),('بعد بكرا','2026-12-26'),('٢٥/١٢/٢٠٢٦','2026-12-25'),('دون موعد',''),('الأسبوع القادم',None),('2026-02-31',None),('2026-12-23',None)]:
            self.assertEqual(a.dialog_date(text,'2026-12-24'),expected,text)
    def test_routes(self):
        self.assertTrue(a.natural_staff_route(INITIAL))
        self.assertTrue(a.natural_staff_route('حدث المهمة تفقد المدخل إلى منجزة'))
        self.assertFalse(a.natural_staff_route('خلي الشقة غرفتين'))
        self.assertFalse(a.natural_staff_route('عندي مشكلة في المكيف'))
    def test_process_full_dialogue_and_existing_command(self):
        with patch.object(a,'read_sources',return_value=([],CAT)),patch.object(a,'ops_rpc',side_effect=self.rpc):
            for i,q in enumerate([INITIAL,'نعم','نعم','تأكيد الإجراء 123456'],1):
                d=a.process('demo-test-tg-9','tg-9-'+str(i),q,lambda *x:self.fail('public model called'))
                self.assertEqual(d['kind'],'operations')
            self.assertIn('المهمة #8',d['reply'])
    def test_install_named_dialogue(self):
        with patch.object(a,'read_sources',return_value=([],CAT)),patch.object(a,'ops_rpc',side_effect=self.rpc):
            for i,q in enumerate(['إنشاء مهمة عقار عمارة القرينية فني محمد الحارس الأول: اختبار مسودة فقط','نعم','نعم','دون موعد','نعم','إلغاء الإجراء'],1):
                d=a.process('demo-test-tg-9','tg-9-'+str(i),q,lambda *x:self.fail('public model called'))
                self.assertEqual(d['kind'],'operations')
                if i==4:self.assertIn('تأكيد الإجراء',d['reply'])
                if i==5:self.assertIn('الرمز',d['reply'])
            self.assertIn('دون كتابة',d['reply'])
            self.assertNotIn('staff_confirm',[x[1] for x in self.calls])
    def test_semantic_model_only_gets_user_text(self):
        raw='{"a":"create","p":"عمارة النور","w":"سامر","t":"تنظيف المدخل"}'
        q='أريد إنشاء مهمة تنظيف المدخل وإسنادها إلى سامر في عمارة النور'
        with patch.object(a,'selected_model',return_value='qwen3:4b-instruct'),patch.object(a,'model_content',return_value=raw) as mc:
            d=a.dialog_extract(q,time.monotonic()+50)
            self.assertEqual(d['property'],'عمارة النور')
            self.assertEqual(d['worker'],'سامر')
            self.assertIn(q,mc.call_args.args[0]['messages'][1]['content'])
            self.assertNotIn('company_id',mc.call_args.args[0]['messages'][1]['content'])
    def test_bridge_lookup(self):
        d=dict(key=K,actor=A,op='staff_lookup',kind='property',query='عمارة النور',property=0,company_id=99)
        self.assertEqual(ops_bridge.validate(d,K),{'actor':A,'op':'staff_lookup','kind':'property','query':'عمارة النور','property':0})
        for bad in [dict(kind='users'),dict(query=''),dict(query='x\n'),dict(property=9),dict(property=True)]:
            with self.assertRaises(ValueError):ops_bridge.validate(d|bad,K)
