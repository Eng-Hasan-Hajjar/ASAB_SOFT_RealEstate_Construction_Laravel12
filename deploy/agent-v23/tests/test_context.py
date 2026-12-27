import unittest,time
from unittest.mock import patch
import agent
from test_agent import CAT,v
class ContextTests(unittest.TestCase):
 def setUp(self):
    agent.SESSION.clear();agent.PENDING.clear()
    self.h={'previous_intent':'search','previous_question':'أبحث عن شقة للإيجار بالرياض','filters':{'city':'الرياض','type':'apartment','transaction':'rent'}}
 def test_structural_rooms_multiple_languages(self):
    cases=[('تكون غرفتين وصالون',2,True),('يفضل ثلاث غرف وصالة',3,True),('أبي أربع غرف',4,None),('بدي ٣ غرف نوم',3,None),('عايز 2 غرفة نوم وصالة',2,True),('I want two bedrooms and a living room',2,True),('preferably 4 rooms',4,None),('تكون تلات غرف',3,None),('اريد غرفة واحدة وصالون',1,True)]
    for q,n,l in cases:
        with self.subTest(q=q),patch('agent.model_post',side_effect=AssertionError('clear structured refinement should not call model')):
            r=agent.call_ollama(q,self.h,[],CAT,agent.MODEL,'split_label')
            self.assertEqual((r['intent'],r['rooms'],r['living_room'],r['followup']),('search',n,l,True))
            d=agent.filters(r,self.h['filters']);self.assertEqual(d['city'],'الرياض');self.assertEqual(d['transaction'],'rent')
 def test_no_override_on_ambiguous_or_unrelated(self):
    for q in ('كم اشتراك المنصة','المكيف خرب بغرفة','غرفتين في جدة','أريد شقة غرفتين','لا أريد غرفتين','أكثر من غرفتين','غرفتين أو ثلاث','كم الإيجار شهريا','rent','شراء','سعر الصيانة','أريد اسم المستأجر','هل أنت موظف؟','كم غرفة عندكم'):
        with self.subTest(q=q):self.assertIsNone(agent.contextual_delta(q,self.h))
    self.assertIsNone(agent.contextual_delta('غرفتين وصالون',{}))
 def test_price_followup_and_layout_preserved(self):
    for q in ('طيب شقد أسعارها تقريباً','كم السعر','بكم سعرها','how much is it','what is the rent'):
        with self.subTest(q=q):
            r=agent.call_ollama(q,self.h,[],CAT,agent.MODEL,'split_label')
            self.assertEqual((r['intent'],r['detail'],r['followup']),('search','price',True))
            d=agent.filters(r,dict(self.h['filters'],rooms=2,living_room=True))
            self.assertEqual(d['rooms'],2);self.assertTrue(d['living_room'])
 def test_zero_inventory_is_clear(self):
    c={'filters':self.h['filters']}
    r=agent.call_ollama('تكون غرفتين وصالون',self.h,[],CAT,agent.MODEL,'split_label')
    reply=agent.render(r,[],{'units':[]},c)
    for x in ('الرياض','غرفتين','صالون','لم أجد'):self.assertIn(x,reply)
    price=agent.call_ollama('طيب شقد أسعارها تقريباً',dict(self.h,filters=c['filters']),[],CAT,agent.MODEL,'split_label')
    reply=agent.render(price,[],{'units':[]},c)
    self.assertIn('لم أجد سعراً منشوراً',reply);self.assertIn('الرياض',reply);self.assertIn('غرفتين',reply)
 def test_available_listing_never_claims_verified_living_room(self):
    c={'filters':self.h['filters']}
    r=agent.call_ollama('تكون غرفتين وصالون',self.h,[],CAT,agent.MODEL,'split_label')
    reply=agent.render(r,[],CAT,c)
    self.assertIn('3,000.00 SAR',reply);self.assertIn('غير موثق',reply)
    self.assertNotIn('جدة',reply)
 def test_context_prompt_includes_refinement_and_contrast(self):
    p=agent.payload_for('بس تكون قريبة من العمل',self.h,[],CAT,agent.MODEL,'label')
    self.assertIn('Previous search exists even if zero results',p['messages'][0]['content'])
    self.assertIn('capabilities',p['messages'][0]['content'])
    e=agent.payload_for('تكون صالة',self.h,[],CAT,agent.MODEL,'extract','search')
    self.assertIn('l:true',e['messages'][0]['content'])
    base=agent.payload_for('hello',{},[],CAT,agent.MODEL,'label')
    self.assertEqual(base['messages'][0]['content'],agent.LABEL_SYSTEM)
 def test_maintenance_reply_requests_detail_no_ticket(self):
    reply=agent.render(v('maintenance'),[],CAT,{})
    self.assertIn('متى بدأ',reply);self.assertIn('لم أسجل',reply);self.assertNotIn('ما نوع المشكلة',reply)
 def test_actual_process_context_after_greeting(self):
    with patch('agent.read_sources',return_value=([],{'units':[]})):
        def model(q,h,*a):
            if q=='initial':return v('search',city='الرياض',type='apartment',transaction='rent')
            if q=='thanks':return v('greeting')
            return agent.call_ollama(q,h,[],CAT,agent.MODEL,'split_label')
        cid='demo-test-tg-42'
        agent.process(cid,'tg-42-1','initial',model)
        agent.process(cid,'tg-42-2','thanks',model)
        r=agent.process(cid,'tg-42-3','تكون غرفتين وصالون',model)
        self.assertIn('غرفتين',r['reply']);self.assertIn('الرياض',r['reply'])
 def test_maintenance_clears_active_search(self):
    with patch('agent.read_sources',return_value=([],CAT)):
        def model(q,h,*a):
            if q=='initial':return v('search',city='الرياض')
            if q=='fault':return v('maintenance')
            self.assertFalse(agent.context_active(h));return v('clarify')
        cid='demo-test-tg-99'
        for i,q in enumerate(('initial','fault','two'),1):agent.process(cid,'tg-99-'+str(i),q,model)
 def test_provider_is_accurately_reported(self):
    with patch('agent.read_sources',return_value=([],{'units':[]})):
        agent.process('demo-test-tg-45','tg-45-1','start',lambda *a:v('search',city='الرياض'))
        r=agent.process('demo-test-tg-45','tg-45-2','تكون غرفتين وصالون')
        self.assertEqual(r['provider'],'context_policy')
 def test_room_layout_price_not_invented(self):
    no_price={'units':[dict(CAT['units'][0],rent=None)]}
    ctx={'filters':self.h['filters']}
    r=agent.call_ollama('كم سعرها',self.h,[],CAT,agent.MODEL,'split_label')
    reply=agent.render(r,[],no_price,ctx)
    self.assertIn('لا يوجد سعر منشور مؤكد',reply)
if __name__=='__main__':unittest.main()
