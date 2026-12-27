import unittest,time
from unittest.mock import patch
import agent as a
P={'id':1,'label':'عمارة القرينية','detail':'الدمام'}
P2={'id':11,'label':'شقق الجوهرة 1','detail':'الدمام'}
W={'id':1,'label':'محمد الحارس الأول','detail':'حارس'}
C='demo-test-tg-999001123456789'
class Recovery(unittest.TestCase):
    def setUp(self):
        a.SESSION.clear();self.calls=[];self.i=0
    def rpc(self,actor,op,**d):
        self.calls.append((op,d))
        if op=='staff_context':return {'status':'staff_context','today':'2026-12-24'}
        if op=='staff_cancel':return {'status':'staff_cancelled'}
        if op=='staff_lookup':
            if d['kind']=='property':
                ref=d['query']
                rows=[P2] if ref in ('1','شقق الجوهرة 1','#11') else [P] if ref in ('عمارة القرينية','#1') else []
            elif d['kind']=='worker':rows=[W]
            else:rows=[]
            return {'status':'staff_matches','items':rows,'more':False}
        if op=='staff_prepare':
            summary=('إنشاء بلاغ صيانة في الأجزاء المشتركة فقط' if d['action']=='ticket_create' else 'إنشاء مهمة')+': '+d.get('title','')
            return {'status':'staff_drafted','summary':summary,'code':'123456'}
        if op=='staff_report':return {'status':'staff_report','date':'2026-12-24','tasks':{'open':3,'today':1,'overdue':1,'overdue_ids':[7]},'tickets':{'open':2,'today':0,'overdue':0,'overdue_ids':[]},'unassigned':1,'workers':1}
        raise AssertionError(op)
    def send(self,q):
        self.i+=1
        with patch.object(a,'read_sources',return_value=([],{'units':[]})),patch.object(a,'ops_rpc',side_effect=self.rpc):
            r=a.process(C,'tg-999001123456789-'+str(self.i),q,lambda *args:self.fail('public model called'))
            self.assertEqual(r['kind'],'operations')
            return r['reply']
    def test_exact_candidate_name_accepts_selection_not_write(self):
        self.assertIn(P['label'],self.send('خلي محمد الحارس يتفقد مدخل عمارة القرينية بكرا'))
        self.assertIn(W['label'],self.send(P['label']))
        self.assertIn('تأكيد الإجراء',self.send(W['label']))
        self.assertEqual(self.calls[-1][0],'staff_prepare')
        self.assertNotIn('staff_confirm',[x[0] for x in self.calls])
    def test_new_ticket_replaces_pending_bad_property(self):
        self.assertIn('لم أجد',self.send('خلي محمد الحارس يتفقد مدخل عمارة خطا بكرا'))
        self.assertIn(P['label'],self.send('- سجل بلاغ صيانة للأجزاء المشتركة في عمارة القرينية: فحص الإنارة'))
        self.assertIn('موعد',self.send('نعم'))
        self.assertIn('تأكيد الإجراء',self.send('دون موعد'))
        self.assertEqual(self.calls[-1],('staff_prepare',dict(action='ticket_create',subject_type='common_area',subject=1,title='فحص الإنارة',due='')))
        self.assertIn('دون كتابة',self.send('إلغاء الإجراء'))
        self.assertIn('التقرير التشغيلي',self.send('- التقرير التشغيلي.'))
    def test_retarget_title_cannot_keep_old_wrong_property(self):
        self.assertIn('لم أجد',self.send('خلي محمد الحارس يتفقد مدخل عمارة خطا بكرا'))
        self.assertIn(P2['label'],self.send('1'))
        self.assertIn(W['label'],self.send(P2['label']))
        self.assertIn('تأكيد الإجراء',self.send(W['label']))
        self.assertEqual(self.calls[-1][1]['subject'],11)
        self.assertIn(P2['label'],self.calls[-1][1]['title'])
        self.assertNotIn('عمارة خطا',self.calls[-1][1]['title'])
    def test_report_escape_old_context(self):
        self.send('خلي محمد الحارس يتفقد مدخل عمارة خطا بكرا')
        self.assertIn('التقرير التشغيلي',self.send('التقرير التشغيلي'))
        self.assertEqual(self.calls[-1][0],'staff_report')
    def test_second_task_replaces_prior_task(self):
        self.send('خلي محمد الحارس يتفقد مدخل عمارة خطا بكرا')
        self.assertIn(P['label'],self.send('خلي محمد الحارس يتفقد مدخل عمارة القرينية بكرا'))
        self.send('نعم'); self.assertIn('تأكيد الإجراء', self.send('نعم'))
        self.assertEqual(self.calls[-1][1]['subject'],1)
    def test_explicit_id_and_numeric_candidate_distinct(self):
        self.send('خلي محمد الحارس يتفقد مدخل عمارة خطا بكرا')
        self.assertIn('#1',self.send('#1'))
        self.assertIn(W['label'],self.send('#1'))
        self.assertIn('تأكيد الإجراء',self.send('نعم'))
        self.assertEqual(self.calls[-1][1]['subject'],1)
    def test_authorized_probe_like_sequential_conversations(self):
        self.send('إنشاء مهمة عقار عمارة القرينية فني محمد الحارس الأول: اختبار مسودة فقط')
        self.send('نعم');self.send('نعم');self.send('دون موعد');self.send('نعم')
        self.assertIn('دون كتابة',self.send('إلغاء الإجراء'))
        self.assertIn(P['label'],self.send('سجل بلاغ صيانة للأجزاء المشتركة في عمارة القرينية: اختبار مسودة فقط'))
        self.send('نعم')
        s=self.send('دون موعد')
        self.assertIn('الأجزاء المشتركة',s);self.assertIn('تأكيد الإجراء',s)
        self.assertIn('دون كتابة',self.send('إلغاء الإجراء'))
        self.assertIn('التقرير التشغيلي',self.send('التقرير التشغيلي'))
        self.assertNotIn('staff_confirm',[op for op,_ in self.calls])
