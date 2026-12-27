import time, unittest
import agent
from test_agent import v

class PortalTests(unittest.TestCase):
    def cat(self, **kw):
        return dict({'version':1,'company_id':2,'generated_at':time.time(),'maintenance_portal_ready':True,'maintenance_portal':True,'units':[]}, **kw)
    def test_only_verified_company_and_fresh_snapshot(self):
        self.assertTrue(agent.portal_available(self.cat()))
        for cat in [None, {}, self.cat(company_id=1), self.cat(company_id='2'), self.cat(maintenance_portal=False), self.cat(maintenance_portal_ready=False),
                    self.cat(maintenance_portal='true'), self.cat(generated_at=time.time()-601),
                    self.cat(generated_at=time.time()+100), self.cat(generated_at=True), self.cat(version=2)]:
            with self.subTest(cat=cat):
                self.assertFalse(agent.portal_available(cat))
    def test_ar_en_link_no_claim_of_submission(self):
        for lang,no_claim in [('ar','لم أسجل بلاغاً'),('en','No ticket was created')]:
            reply=agent.render(v('maintenance',language=lang),[],self.cat(portal_url='https://evil.invalid'),{})
            self.assertIn(agent.MAINTENANCE_URL,reply)
            self.assertIn(no_claim,reply)
            self.assertNotIn('evil.invalid',reply)
    def test_disabled_no_link_and_no_ticket(self):
        self.assertNotIn(agent.MAINTENANCE_URL,agent.render(v('maintenance'),[],self.cat(maintenance_portal=False),{}))
        self.assertIn('لم أسجل',agent.render(v('maintenance'),[],None,{}))
    def test_privacy_never_advertises_portal(self):
        reply=agent.render(v('outside'),[],self.cat(),{})
        self.assertNotIn(agent.MAINTENANCE_URL,reply)
    def test_wrong_tenant_no_link(self):
        self.assertNotIn(agent.MAINTENANCE_URL,agent.render(v('maintenance'),[],self.cat(company_id=1),{}))
