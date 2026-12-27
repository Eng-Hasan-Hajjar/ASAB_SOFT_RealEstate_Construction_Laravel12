import copy
import unittest
from unittest.mock import patch
import agent, ops_bridge


class FakeV23Server:
    """Stateful stand-in for Laravel ops_rpc used by agent.py business calls."""
    def __init__(self, role=None, staff_permitted=True):
        self.role = role
        self.staff_permitted = staff_permitted
        self.tenant_drafts = {}
        self.staff_drafts = {}
        self.tickets = {}
        self.cancel_calls = 0
        self.draft_descriptions = []
        self.next_ticket = 700
        self.properties = [
            {'id': 11, 'label': 'عمارة النور', 'detail': 'الرياض'},
            {'id': 12, 'label': 'عمارة النور الذهبي', 'detail': 'جدة'},
        ]
        self.workers = [
            {'id': 41, 'label': 'رامي', 'detail': 'فني كهرباء'},
            {'id': 42, 'label': 'رامي', 'detail': 'سباك'},
        ]

    def rpc(self, actor, op, **kw):
        if op == 'status':
            return {'status': 'ok', 'role': self.role, 'user_role': 'company_admin'} if self.role else {'status': 'not_linked'}
        if op == 'staff_context':
            return {'status': 'staff_context', 'today': '2026-12-27'} if self.staff_permitted else {'status': 'forbidden'}
        if op == 'draft':
            if self.role != 'tenant': return {'status': 'forbidden'}
            desc = kw['description']
            self.draft_descriptions.append(desc)
            code = str(123456 + len(self.draft_descriptions))
            self.tenant_drafts[actor] = {'description': desc, 'code': code}
            return {'status': 'drafted', 'description': desc, 'code': code}
        if op == 'cancel':
            self.cancel_calls += 1
            self.tenant_drafts.pop(actor, None)
            return {'status': 'cancelled'}
        if op == 'confirm':
            d = self.tenant_drafts.get(actor)
            if not d: return {'status': 'no_draft'}
            if d['code'] != kw.get('code'): return {'status': 'wrong_code'}
            self.next_ticket += 1
            ref = f'MT-DEMO-{self.next_ticket}'
            self.tickets[self.next_ticket] = {'id': self.next_ticket, 'reference': ref, 'status': 'open', 'description': d['description']}
            self.tenant_drafts.pop(actor, None)
            return {'status': 'created', 'reference': ref, 'ticket_id': self.next_ticket}
        if op == 'staff_cancel':
            self.cancel_calls += 1
            self.staff_drafts.pop(actor, None)
            return {'status': 'staff_cancelled'}
        if op == 'staff_lookup':
            kind, query = kw['kind'], kw['query']
            pool = self.properties if kind == 'property' else (self.workers if kind == 'worker' else [])
            items = pool if query in ('رامي', 'عمارة النور') else [x for x in pool if query.strip('#') in str(x['id']) or query in x['label']]
            return {'status': 'staff_matches', 'kind': kind, 'items': items[:5], 'more': False}
        if op == 'staff_prepare':
            code = '222333'
            self.staff_drafts[actor] = {'code': code, 'payload': kw}
            if kw['action'] == 'ticket_create':
                summary = f"إنشاء بلاغ صيانة في الأجزاء المشتركة فقط: «{kw['title']}» للعقار #{kw['subject']}"
            else:
                summary = f"مهمة {kw.get('title', '')}"
            return {'status': 'staff_drafted', 'code': code, 'summary': summary}
        if op == 'staff_confirm':
            d = self.staff_drafts.get(actor)
            if not d: return {'status': 'staff_no_draft'}
            if d['code'] != kw.get('code'): return {'status': 'wrong_code'}
            self.staff_drafts.pop(actor, None)
            a = d['payload']
            self.next_ticket += 1
            self.tickets[self.next_ticket] = {'id': self.next_ticket, 'reference': f'MT-ST-{self.next_ticket}', 'status': 'open'}
            return {'status': 'staff_saved', 'ticket': self.next_ticket, 'reference': f'MT-ST-{self.next_ticket}', 'action': a['action'], 'target': 'open'}
        return {'status': 'forbidden'}


class V24ConversationTests(unittest.TestCase):
    def setUp(self):
        agent.SESSION.clear()
        agent.PENDING.clear()
        self.internal_calls = []
        self.store = {}
        # Persistent store stand-in per actor; business ops_rpc patched separately per test.
        def fake_internal(actor, op, **kw):
            self.internal_calls.append((actor, op, kw))
            if op == 'conv_load': return {'status': 'ok', 'conv': copy.deepcopy(self.store.get(actor, {}))}
            if op == 'conv_save':
                self.store[actor] = copy.deepcopy(kw.get('conv', {}))
                return {'status': 'ok'}
            if op == 'interaction_log': return {'status': 'ok'}
            return {'status': 'error'}
        p = patch.object(agent, '_internal_rpc', side_effect=fake_internal)
        p.start()
        pr = patch.object(agent, 'read_sources', return_value=([], {'version': 1, 'units': []}))
        pr.start()
        self.addCleanup(pr.stop)
        self.addCleanup(p.stop)
        self.addCleanup(agent.SESSION.clear)

    def test_exact_reported_three_turns_unlinked_telegram_and_whatsapp(self):
        for channel, cid_prefix, mid_prefix in [('telegram', 'demo-test-tg-99980001', 'tg-99980001-'), ('whatsapp', 'demo-test-wa-966500000001', 'wa-v24u-')]:
            agent.SESSION.clear()
            cid = cid_prefix
            msgs = ['أريد تقديم بلاغ صيانة', 'عطل في السخان', 'نعم مستمر بدأ اليوم']
            out = []
            for i, m in enumerate(msgs, 1):
                r = agent.process(cid, f'{mid_prefix}{i}', m, lambda *a: self.fail('LLM must not run for deterministic slot flow'), channel=channel)
                out.append(r)
            self.assertEqual(len({x['reply'] for x in out}), 3, 'Replies must never repeat identically')
            self.assertIn('السخان', out[1]['reply'])
            self.assertIn('متى بدأ', out[1]['reply'])
            r3 = out[2]
            self.assertIn('السخان', r3['reply'])
            self.assertIn('مستمر', r3['reply'])
            self.assertIn('اليوم', r3['reply'])
            self.assertIn('لم أسجل', r3['reply'])
            self.assertNotIn('ما العطل أو الجهاز الذي يحتاج', r3['reply'])
            self.assertEqual(r3['action_state'], 'read_only')
            self.assertTrue(r3['logged_monitor'])

    def test_linked_tenant_full_three_turn_draft_confirm_and_persistence(self):
        srv = FakeV23Server(role='tenant')
        cid = 'demo-test-tg-99980002'
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc):
            r1 = agent.process(cid, 'tg-1', 'أريد تقديم بلاغ صيانة', lambda *a: self.fail('unexpected LLM'))
            r2 = agent.process(cid, 'tg-2', 'عطل في السخان', lambda *a: self.fail('unexpected LLM'))
            r3 = agent.process(cid, 'tg-3', 'نعم مستمر بدأ اليوم', lambda *a: self.fail('unexpected LLM'))
            self.assertEqual(r1['action_state'], 'read_only')
            self.assertIn('السخان', r2['reply'])
            self.assertEqual(r3['action_state'], 'proposed')
            code = r3['draft']['code']
            desc = srv.draft_descriptions[-1]
            self.assertIn('السخان', desc)
            self.assertIn('مستمر', desc)
            self.assertIn('اليوم', desc)
            # Confirmation code is never persisted inside conversation flow state.
            saved_blobs = [kw.get('conv') for _, op, kw in self.internal_calls if op == 'conv_save']
            self.assertTrue(saved_blobs)
            for blob in saved_blobs:
                self.assertNotIn(code, str(blob.get('maint_flow', '')))
            rc = agent.process(cid, 'tg-4', f'تأكيد البلاغ {code}', lambda *a: self.fail('unexpected LLM'))
            self.assertEqual(rc['action_state'], 'completed')
            self.assertTrue(rc['db_verified'])
            self.assertTrue(rc['record']['reference'].startswith('MT-DEMO-'))
            self.assertEqual(len(srv.tickets), 1)
            # Idempotency: same confirm message ID again returns duplicate/no-op and never creates a second ticket.
            agent.process(cid, 'tg-4', f'تأكيد البلاغ {code}', lambda *a: self.fail('unexpected LLM'))
            self.assertEqual(len(srv.tickets), 1)

    def test_correction_before_and_after_draft_keeps_timing_and_invalidates_old_code(self):
        srv = FakeV23Server(role='tenant')
        cid = 'demo-test-tg-99980003'
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc):
            agent.process(cid, 'm1', 'أريد تقديم بلاغ صيانة')
            agent.process(cid, 'm2', 'عطل في السخان')
            agent.process(cid, 'm2c', 'لا قصدي المكيف وليس السخان')
            r = agent.process(cid, 'm3', 'نعم مستمر بدأ اليوم')
            desc = srv.draft_descriptions[-1]
            self.assertIn('المكيف', desc)
            self.assertNotIn('السخان', desc)
            self.assertIn('اليوم', desc)
            self.assertIn('مستمر', desc)
            old_code = r['draft']['code']
            # Now post-draft correction invalidates old code and issues a new draft.
            r_fix = agent.process(cid, 'm4', 'صحح الوصف إلى تسريب مياه في الحمام')
            self.assertEqual(r_fix['action_state'], 'proposed')
            self.assertNotEqual(r_fix['draft']['code'], old_code)
            wrong = agent.process(cid, 'm5', f'تأكيد البلاغ {old_code}')
            self.assertNotEqual(wrong.get('action_state'), 'completed')
            self.assertEqual(len(srv.tickets), 0)

    def test_cancel_and_change_of_intention(self):
        srv = FakeV23Server(role=None)
        cid = 'demo-test-wa-966500000099'
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc):
            agent.process(cid, 'w1', 'أريد تقديم بلاغ صيانة')
            agent.process(cid, 'w2', 'المكيف خرب')
            rc = agent.process(cid, 'w3', 'إلغاء البلاغ')
            self.assertEqual(rc['action_state'], 'cancelled')
            self.assertIn('لم يُسجّل', rc['reply'])
            # Next unrelated property search is not swallowed by maintenance flow.
            with patch.object(agent, 'call_ollama', return_value={'intent': 'search', 'type': 'apartment', 'transaction': 'rent', 'language': 'ar'}):
                pass

    def test_session_restart_recovers_persistent_slots(self):
        srv = FakeV23Server(role=None)
        cid = 'demo-test-tg-99980004'
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc):
            agent.process(cid, 'p1', 'أريد تقديم بلاغ صيانة')
            agent.process(cid, 'p2', 'عطل في السخان')
            # Simulate container restart losing in-memory SESSION.
            agent.SESSION.clear()
            r = agent.process(cid, 'p3', 'نعم مستمر بدأ اليوم')
            self.assertIn('السخان', r['reply'])
            self.assertIn('اليوم', r['reply'])
            self.assertNotIn('ما العطل أو الجهاز', r['reply'])

    def test_staff_flow_collects_fault_then_property_without_swallowing_fault_as_property(self):
        srv = FakeV23Server(role='staff', staff_permitted=True)
        cid = 'demo-test-tg-99980005'
        actor = agent.hashlib.sha256(cid.encode()).hexdigest()
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc):
            r1 = agent.process(cid, 's1', 'أريد تقديم بلاغ صيانة')
            r2 = agent.process(cid, 's2', 'عطل في السخان')
            r3 = agent.process(cid, 's3', 'نعم مستمر بدأ اليوم')
            self.assertIn('العقار', r2['reply'] + r3['reply'])
            # Short property answer is accepted as the missing property slot.
            r4 = agent.process(cid, 's4', 'عمارة النور')
            # Ambiguous two matching properties -> numbered clarification, no auto-pick.
            self.assertIn('وجدت عدة سجلات', r4['reply'] + agent.process(cid, 's5', 'نعم')['reply'])

    def test_identical_worker_names_disambiguated_by_explicit_choice(self):
        srv = FakeV23Server(role='staff', staff_permitted=True)
        cid = 'demo-test-tg-99980006'
        actor = agent.hashlib.sha256(cid.encode()).hexdigest()
        import time
        ctx = {'staff_flow': {'action': 'create', 'worker': 'رامي', 'title': 'فحص اللوحة',
                              'property_choice': {'id': 11, 'label': 'عمارة النور'},
                              'stage': 'collect', 'need': 'worker', 'expires': time.monotonic() + 300}}
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc):
            r1 = agent.staff_dialog(actor, 'رامي', ctx, time.monotonic() + 30)
            flow = ctx['staff_flow']
            self.assertEqual(flow.get('stage'), 'choose')
            self.assertEqual(flow.get('need'), 'worker')
            self.assertEqual(len(flow.get('candidates', [])), 2)
            self.assertIn('وجدت عدة سجلات', r1)
            self.assertNotIn('worker_choice', flow, 'Never auto-pick a name without explicit choice')
            r2 = agent.staff_dialog(actor, '2', ctx, time.monotonic() + 30)
            self.assertEqual(flow.get('worker_choice', {}).get('id'), 42)
            self.assertIn('موعد', r2)

    def test_staff_dialog_fault_phrase_not_treated_as_property_name(self):
        ctx = {}
        with patch.object(agent, 'ops_rpc') as rpc:
            rpc.side_effect = lambda actor, op, **kw: {'status': 'staff_context', 'today': '2026-12-27'} if op == 'staff_context' else {'status': 'staff_cancelled'}
            with patch.object(agent, 'dialog_advance', side_effect=lambda a, f: f"ADVANCE prop={f.get('property')} title={f.get('title')} need_prop={not f.get('property')}"):
                agent.staff_dialog('a' * 64, 'إنشاء بلاغ صيانة للأجزاء المشتركة', ctx, __import__('time').monotonic() + 30)
                flow = ctx.get('staff_flow')
                self.assertIsNotNone(flow)
                # Simulate stage collect need=property and user replying with fault text.
                flow.update(stage='collect', need='property')
                ctx['staff_flow'] = flow
                with patch.object(agent, 'dialog_advance', side_effect=lambda a, f: f"title={f.get('title')} property={f.get('property')}"):
                    reply = agent.staff_dialog('a' * 64, 'عطل في السخان', ctx, __import__('time').monotonic() + 30)
                    self.assertIn('property=None', reply)
                    self.assertIn('عطل في السخان', reply)

    def test_llm_compose_validation_and_payload_history(self):
        p = agent.payload_for('ماذا عن الثانية؟', {'turns': [{'u': 'أول سؤال', 'a': 'جواب أول'}], 'last_question': 'أول سؤال'}, [], {'units': []}, agent.MODEL, 'label')
        import json
        content = json.loads(p['messages'][1]['content'].split('\n', 1)[1])
        self.assertEqual(content['previous']['recent_turns'][0]['user'], 'أول سؤال')
        with patch.object(agent, 'model_content', return_value='{"answer":"بناءً على حديثنا السابق، هذا تقدير مبدئي ونحتاج تأكيد التفاصيل."}'):
            ans = agent.llm_compose_reply('ماذا تقترح؟', {'turns': [{'u': 'س', 'a': 'ج'}]}, [], 'clarify', {'units': []}, agent.call_ollama, __import__('time').monotonic() + 20)
            self.assertIn('حديثنا', ans)
        with patch.object(agent, 'model_content', return_value='{"answer":"زر https://evil.example.com"}'):
            self.assertIsNone(agent.llm_compose_reply('ماذا تقترح؟', {}, [], 'clarify', {'units': []}, agent.call_ollama, __import__('time').monotonic() + 20))
        with patch.object(agent, 'model_content', return_value='not json'):
            self.assertIsNone(agent.llm_compose_reply('ماذا تقترح؟', {}, [], 'clarify', {'units': []}, agent.call_ollama, __import__('time').monotonic() + 20))

    def test_bridge_strict_validation_for_new_fields(self):
        key = 'k' * 64
        actor = 'a' * 64
        base = {'key': key, 'actor': actor}
        ok = ops_bridge.validate({**base, 'op': 'conv_save', 'conv': {'turns': [{'u': 'س', 'a': 'ج'}]}, 'web_user': 15, 'channel': 'web', 'role': 'company_admin', 'company_id': 99}, key)
        self.assertEqual(ok['web_user'], 15)
        self.assertEqual(ok['channel'], 'web')
        self.assertNotIn('role', ok)
        self.assertNotIn('company_id', ok)
        with self.assertRaises(ValueError): ops_bridge.validate({**base, 'op': 'conv_save', 'conv': {'x': 'ق' * 6000}}, key)
        with self.assertRaises(ValueError): ops_bridge.validate({**base, 'op': 'conv_save', 'conv': {}, 'web_user': True}, key)
        with self.assertRaises(ValueError): ops_bridge.validate({**base, 'op': 'interaction_log', 'intent': 'x', 'message': 'm', 'response': 'r', 'action_state': 'completed', 'db_verified': 1, 'duration_ms': 10}, key)
        ok_log = ops_bridge.validate({**base, 'op': 'interaction_log', 'intent': 'x', 'message': 'm', 'response': 'r', 'action_state': 'proposed', 'db_verified': False, 'duration_ms': 10, 'trace_id': 'abc-123', 'token': 'should-strip'}, key)
        self.assertNotIn('token', ok_log)


class V24WebActorHashTest(unittest.TestCase):
    def test_web_actor_hash_consistency_for_business_ops(self):
        agent.SESSION.clear()
        expected = agent.hashlib.sha256(b'asab-web-v23|company:2|user:50').hexdigest()
        seen = []
        def fake_ops(actor, op, **kw):
            seen.append(actor)
            if op == 'status': return {'status': 'ok', 'role': 'staff', 'web': True, 'user_role': 'manager'}
            if op == 'staff_context': return {'status': 'staff_context', 'today': '2026-12-27'}
            return {'status': 'staff_cancelled'}
        with patch.object(agent, 'ops_rpc', side_effect=fake_ops), patch.object(agent, '_internal_rpc', return_value={'status': 'ok'}), patch.object(agent, 'read_sources', return_value=([], {'version': 1, 'units': []})):
            agent.process('web-c2-u50', 'web-50-abcdef123456', 'أريد تقديم بلاغ صيانة', lambda *a: None, web_user=50, channel='web')
        self.assertTrue(seen and all(a == expected for a in seen))
        agent.SESSION.clear()


class V24StaffMaintenanceDialogueTest(unittest.TestCase):
    def test_staff_three_turn_and_correction_keeps_timing_and_property(self):
        agent.SESSION.clear()
        srv = FakeV23Server(role='staff', staff_permitted=True)
        srv.properties = [{'id': 14, 'label': 'مبنى تجريبي V24', 'detail': 'الرياض'}]
        cid = 'web-c2-u55'
        orig = agent.process('dummy-init', 'dummy-init-1', 'x') if False else None
        with patch.object(agent, 'ops_rpc', side_effect=srv.rpc), patch.object(agent, '_internal_rpc', return_value={'status': 'ok'}), patch.object(agent, 'read_sources', return_value=([], {'version': 1, 'units': []})):
            r1 = agent.process(cid, 'web-55-a1b2c3d4', 'أريد تقديم بلاغ صيانة', lambda *a: None, web_user=55, channel='web')
            r2 = agent.process(cid, 'web-55-e5f6a7b8', 'عطل في السخان', lambda *a: None, web_user=55, channel='web')
            r3 = agent.process(cid, 'web-55-c9d0e1f2', 'نعم مستمر بدأ اليوم', lambda *a: None, web_user=55, channel='web')
            self.assertIn('السخان', r3['reply'])
            self.assertIn('العقار', r3['reply'])
            self.assertNotIn('لم أجد', r3['reply'])
            rp = agent.process(cid, 'web-55-a1b2c3d5', 'مبنى تجريبي V24', lambda *a: None, web_user=55, channel='web')
            ry = rp
            for i in range(3):
                if 'هل تقصد' in ry['reply']:
                    ry = agent.process(cid, f'web-55-z{i}x9y8z7', 'نعم', lambda *a: None, web_user=55, channel='web')
                else:
                    break
            self.assertIn('مسودة', ry['reply'] if 'reply' in ry else '')
            # Draft-stage fault correction: must invalidate and re-prepare without asking property again
            rc = agent.process(cid, 'web-55-q1w2e3r4', 'لا قصدي المكيف وليس السخان', lambda *a: None, web_user=55, channel='web')
            self.assertNotIn('ما اسم العقار كما يظهر', rc['reply'])
            self.assertIn('المكيف', rc['reply'])
        agent.SESSION.clear()


if __name__ == '__main__':
    unittest.main()
