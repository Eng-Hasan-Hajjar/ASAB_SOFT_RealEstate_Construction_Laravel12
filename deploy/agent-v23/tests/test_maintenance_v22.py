import unittest,time
from unittest.mock import patch
import agent as a,ops_bridge
A='a'*64; K='k'*64
P={'id':1,'label':'عمارة القرينية','detail':'الرياض'}
W={'id':1,'label':'محمد الحارس الأول','detail':'حارس'}
T={'id':3,'label':'فحص التسريب','detail':'MT-261224-A12345، عقار #1'}
class Maintenance(unittest.TestCase):
    def setUp(self):self.ctx={};self.calls=[];a.SESSION.clear()
    def rpc(self,actor,op,**d):
        self.calls.append((op,d))
        if op=='staff_context':return {'status':'staff_context','today':'2026-12-24'}
        if op=='staff_cancel':return {'status':'staff_cancelled'}
        if op=='staff_lookup':return {'status':'staff_matches','items':{'property':[P],'worker':[W],'ticket':[T]}[d['kind']],'more':False}
        if op=='staff_prepare':return {'status':'staff_drafted','summary':'مسودة اختبار','code':'123456'}
        if op=='staff_report':return {'status':'staff_report','date':'2026-12-24','tasks':{'open':3,'today':1,'overdue':1,'overdue_ids':[7]},'tickets':{'open':2,'today':0,'overdue':0,'overdue_ids':[]},'unassigned':1,'workers':1}
        raise AssertionError(op)
    def turn(self,q):
        with patch.object(a,'ops_rpc',side_effect=self.rpc):
            return a.staff_dialog(A,q,self.ctx,time.monotonic()+50)
    def test_create_common_area(self):
        self.assertIn(P['label'],self.turn('سجل بلاغ صيانة للأجزاء المشتركة في عمارة القرينية: تسريب المدخل'))
        self.assertIn('موعد',self.turn('نعم'))
        self.assertIn('تأكيد الإجراء 123456',self.turn('بكرا'))
        self.assertEqual(self.calls[-1],('staff_prepare',dict(action='ticket_create',subject_type='common_area',subject=1,title='تسريب المدخل',due='2026-12-25')))
        self.assertIn('الرمز',self.turn('نعم'))
        self.assertNotIn('staff_confirm',[x[0] for x in self.calls])
    def test_assign(self):
        self.assertIn(T['label'],self.turn('أسند بلاغ MT-261224-A12345 إلى محمد الحارس'))
        self.assertEqual(self.calls[-1],('staff_lookup',dict(kind='ticket',query='MT-261224-A12345',property=0)))
        self.assertIn(W['label'],self.turn('نعم'))
        self.assertIn('تأكيد الإجراء',self.turn('نعم'))
        self.assertEqual(self.calls[-1],('staff_prepare',dict(action='ticket_assign',ticket=3,worker=1)))
    def test_update(self):
        self.assertIn(T['label'],self.turn('تحديث بلاغ #3 إلى قيد التنفيذ'))
        self.assertIn('تأكيد الإجراء',self.turn('نعم'))
        self.assertEqual(self.calls[-1],('staff_prepare',dict(action='ticket_update',ticket=3,target='in_progress')))
    def test_tenant_complaint_not_staff(self):
        for q in ['عندي مشكلة في المكيف','بلاغ صيانة: المكيف لا يعمل','سجل البلاغ','أنا مستأجر وعندي تسريب']:
            self.assertFalse(a.ticket_dialog_extract(q),q)
    def test_report_and_ticket_receipt(self):
        with patch.object(a,'ops_rpc',side_effect=self.rpc):
            self.assertIn('1 متأخرة',a.operations_reply(A,'staff_report','التقرير التشغيلي',None))
        with patch.object(a,'ops_rpc',return_value={'status':'staff_saved','action':'ticket_create','ticket':3,'target':'open','reference':'MT-1'}):
            reply=a.staff_reply(A,'staff_confirm','تأكيد الإجراء 123456')
            self.assertIn('بلاغ الصيانة #3',reply);self.assertIn('لم تُرسل',reply)
    def test_report_denied_unlinked(self):
        with patch.object(a,'ops_rpc',return_value={'status':'not_linked'}):
            self.assertIn('مدير',a.staff_reply(A,'staff_report','التقرير التشغيلي'))
    def test_unlinked_create(self):
        with patch.object(a,'read_sources',return_value=([],{'units':[]})),patch.object(a,'ops_rpc',return_value={'status':'not_linked'}):
            d=a.process('demo-test-tg-9','tg-9-1','سجل بلاغ صيانة للأجزاء المشتركة في عمارة النور: فحص الإنارة',lambda *x:self.fail('public model called'))
            self.assertEqual(d['kind'],'operations');self.assertIn('مدير معتمداً',d['reply'])
    def test_http_authorized_flow(self):
        with patch.object(a,'read_sources',return_value=([],{'units':[]})),patch.object(a,'ops_rpc',side_effect=self.rpc):
            for i,q in enumerate(['سجل بلاغ صيانة للأجزاء المشتركة في عمارة القرينية: اختبار مسودة فقط','نعم','دون موعد','إلغاء الإجراء','التقرير التشغيلي'],1):
                d=a.process('demo-test-tg-9','tg-9-'+str(i),q,lambda *x:self.fail('public model called'))
                self.assertEqual(d['kind'],'operations')
                if i==3:self.assertIn('تأكيد الإجراء',d['reply'])
                if i==5:self.assertIn('التقرير التشغيلي',d['reply'])
    def test_bridge_strict(self):
        base=dict(key=K,actor=A,op='staff_prepare')
        good=dict(action='ticket_create',subject_type='common_area',subject=1,title='فحص المدخل',due='')
        self.assertEqual(ops_bridge.validate(base|good,K),dict(actor=A,op='staff_prepare')|good)
        for bad in [dict(subject_type='unit'),dict(subject=True),dict(title='x'),dict(due='غداً')]:
            with self.assertRaises(ValueError):ops_bridge.validate(base|good|bad,K)
        for target in ['open','assigned','done','delete']:
            with self.assertRaises(ValueError):ops_bridge.validate(base|dict(action='ticket_update',ticket=1,target=target),K)
        with self.assertRaises(ValueError):ops_bridge.validate(dict(key=K,actor=A,op='digest_refresh'),K)
