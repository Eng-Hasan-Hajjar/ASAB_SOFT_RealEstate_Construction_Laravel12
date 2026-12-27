import hashlib
import time
import unittest
from unittest.mock import patch

import agent as a
import ops_bridge

A = 'a' * 64
K = 'k' * 64
P = {'id': 7, 'label': 'عمارة القرينية', 'detail': 'الرياض'}
W = {'id': 5, 'label': 'سامر', 'detail': 'فني'}
T = {'id': 3, 'label': 'تسريب المدخل', 'detail': 'MT-1، عقار #7'}
CAT = {'version': 1, 'company_id': 2, 'generated_at': time.time(), 'units': []}


class ArabicAndContextRegression(unittest.TestCase):
    def test_ticket_assign_colloquial_prepositions(self):
        cases = [
            ('أسند بلاغ #3 لمحمد الحارس', 'محمد الحارس'),
            ('اسند بلاغ #3 ل محمد الحارس', 'محمد الحارس'),
            ('أسند بلاغ #3 لليلى', 'ليلى'),
            ('أسند بلاغ #3 إلى سامر', 'سامر'),
        ]
        for q, worker in cases:
            with self.subTest(q=q):
                self.assertEqual(a.ticket_dialog_extract(q), {'action': 'ticket_assign', 'ticket': '#3', 'worker': worker})
                self.assertTrue(a.natural_staff_route(q))

    def test_ticket_create_with_ba_preposition(self):
        d = a.ticket_dialog_extract('سجل بلاغ صيانة للأجزاء المشتركة بعمارة القرينية: فحص الإنارة')
        self.assertEqual(d, {'action': 'ticket_create', 'property': 'عمارة القرينية', 'title': 'فحص الإنارة'})

    def test_ticket_target_synonyms(self):
        self.assertEqual(a.ticket_target('تم التنفيذ'), 'resolved')
        self.assertEqual(a.ticket_target('تم الإنجاز'), 'resolved')
        self.assertEqual(a.ticket_target('بانتظار'), 'waiting')
        self.assertEqual(a.ticket_dialog_extract('تحديث بلاغ #3 إلى تم التنفيذ')['target'], 'resolved')

    def test_norm_tatweel_and_arabic_digits(self):
        self.assertEqual(a.norm('عِمـارة القُرينيّة ١٠١'), 'عماره القرينيه 101')

    def test_country_change_clears_incompatible_location_and_budget(self):
        old = {'city': 'الرياض', 'district': 'النرجس', 'max_price': 4000, 'transaction': 'rent'}
        d = a.filters(a.clean({'intent': 'search', 'followup': True, 'country': 'BH'}), old)
        self.assertEqual(d.get('country'), 'BH')
        for k in ('city', 'district', 'max_price'):
            self.assertIsNone(d.get(k))
        self.assertEqual(d.get('transaction'), 'rent')
        d2 = a.filters(a.clean({'intent': 'search', 'followup': True, 'country': 'BH', 'city': 'المنامة'}), old)
        self.assertEqual(d2.get('city'), 'المنامة')

    def test_room_refinement_clears_stale_living_room(self):
        old = {'city': 'الرياض', 'type': 'apartment', 'transaction': 'rent', 'rooms': 2, 'living_room': True}
        v = a.compact_decode(a.contextual_delta('أبي 3 غرف', {'previous_intent': 'search', 'filters': old}), 'أبي 3 غرف',
                             {'previous_intent': 'search', 'filters': old})
        d = a.filters(v, old)
        self.assertEqual(d['rooms'], 3)
        self.assertIsNone(d.get('living_room'))

    def test_location_match_uses_token_boundaries(self):
        self.assertFalse(a.location_match('النرجس', 'النرجسية'))
        self.assertTrue(a.location_match('النرجس', 'حي النرجس'))
        self.assertTrue(a.location_match('الرياض', 'الرياض'))


class DialogueAndAuthorizationRegression(unittest.TestCase):
    def setUp(self):
        a.SESSION.clear()
        a.PENDING.clear()
        self.ctx = {}
        self.calls = []

    def rpc(self, actor, op, **kw):
        self.calls.append((op, kw))
        if op == 'staff_context':
            return {'status': 'staff_context', 'today': '2026-12-24'}
        if op == 'staff_cancel':
            return {'status': 'staff_cancelled'}
        if op == 'staff_lookup':
            items = {'property': [P], 'worker': [W], 'ticket': [T]}[kw['kind']]
            return {'status': 'staff_matches', 'items': items, 'more': False}
        if op == 'staff_prepare':
            return {'status': 'staff_drafted', 'summary': 'مسودة اختبار', 'code': '123456'}
        if op == 'staff_confirm':
            if kw.get('code') == '123456':
                return {'status': 'staff_saved', 'action': 'ticket_assign', 'ticket': 3, 'target': 'assigned', 'reference': 'MT-1'}
            return {'status': 'wrong_code'}
        raise AssertionError(op)

    def test_assign_lam_reaches_draft_without_model(self):
        with patch.object(a, 'ops_rpc', side_effect=self.rpc), \
             patch.object(a, 'dialog_extract', side_effect=AssertionError('must not need LLM')):
            r1 = a.staff_dialog(A, 'أسند بلاغ #3 لسامر', self.ctx, time.monotonic() + 30)
            self.assertIn(T['label'], r1)
            r2 = a.staff_dialog(A, 'نعم', self.ctx, time.monotonic() + 30)
            self.assertIn(W['label'], r2)
            r3 = a.staff_dialog(A, 'نعم', self.ctx, time.monotonic() + 30)
            self.assertIn('تأكيد الإجراء 123456', r3)
        prepares = [kw for op, kw in self.calls if op == 'staff_prepare']
        self.assertEqual(prepares[-1], {'action': 'ticket_assign', 'ticket': 3, 'worker': 5})

    def test_wrong_code_keeps_flow_and_valid_code_clears_it(self):
        cid = 'demo-test-tg-881'
        actor = hashlib.sha256(cid.encode()).hexdigest()
        base = {'staff_flow': {'action': 'ticket_assign', 'stage': 'draft', 'need': '', 'ticket_choice': T, 'worker_choice': W,
                               'expires': time.monotonic() + 600},
                'at': time.monotonic(), 'busy': False, 'filters': {}, 'last_question': '', 'last_intent': '', 'seen': {}, 'pending': {}}
        a.SESSION[actor] = base
        with patch.object(a, 'ops_rpc', side_effect=self.rpc), patch.object(a, 'read_sources', return_value=([], CAT)):
            r1 = a.process(cid, 'tg-881-1', 'تأكيد الإجراء 111111', lambda *x: self.fail('model must not be called'))
            self.assertEqual(r1['kind'], 'operations')
            self.assertIn('staff_flow', a.SESSION[actor])
            r2 = a.process(cid, 'tg-881-2', 'تأكيد الإجراء 123456', lambda *x: self.fail('model must not be called'))
            self.assertIn('بلاغ الصيانة #3', r2['reply'])
            self.assertNotIn('staff_flow', a.SESSION[actor])
        confirms = [kw for op, kw in self.calls if op == 'staff_confirm']
        self.assertEqual(confirms, [{'code': '111111'}, {'code': '123456'}])

    def test_public_search_escapes_active_staff_flow(self):
        cid = 'demo-test-tg-882'
        actor = hashlib.sha256(cid.encode()).hexdigest()
        a.SESSION[actor] = {'staff_flow': {'action': 'create', 'stage': 'collect', 'need': 'property', 'expires': time.monotonic() + 600},
                            'at': time.monotonic(), 'busy': False, 'filters': {}, 'last_question': '', 'last_intent': '', 'seen': {}, 'pending': {}}
        def model(q, h, *args, **kwargs):
            return a.clean({'intent': 'search', 'city': 'الرياض', 'type': 'apartment', 'transaction': 'rent'})
        with patch.object(a, 'ops_rpc', side_effect=self.rpc), patch.object(a, 'read_sources', return_value=([], CAT)):
            r = a.process(cid, 'tg-882-1', 'أريد شقة للإيجار في الرياض', model)
        self.assertEqual(r['kind'], 'search')
        self.assertNotIn('staff_flow', a.SESSION[actor])
        self.assertFalse([kw for op, kw in self.calls if op == 'staff_lookup'])

    def test_property_answer_does_not_escape_flow(self):
        self.assertFalse(a.public_search_escape('أريد عقار عمارة القرينية', {'need': 'property'}))
        self.assertTrue(a.public_search_escape('أريد عقار للإيجار في الرياض', {'need': 'property'}))

    def test_mid_flow_revocation_stops_all_actions(self):
        ctx = {'staff_flow': {'action': 'create', 'stage': 'draft', 'expires': time.monotonic() + 600}}
        with patch.object(a, 'ops_rpc', return_value={'status': 'forbidden'}) as rpc:
            reply = a.staff_dialog(A, 'نعم', ctx, time.monotonic() + 30)
        self.assertIn('مسؤول الشركة أو المدير', reply)
        self.assertNotIn('staff_flow', ctx)
        self.assertEqual(rpc.call_args_list[0].args[1], 'staff_context')
        self.assertEqual(rpc.call_count, 1)


class BridgeValidationRegression(unittest.TestCase):
    def base(self, **kw):
        d = dict(key=K, actor=A, op='staff_prepare', action='ticket_create', subject_type='common_area',
                 subject=1, title='فحص المدخل', due='')
        d.update(kw)
        return d

    def test_line_and_format_separators_rejected_in_titles(self):
        for bad in ('فحص\u2028المدخل', 'فحص\u2029المدخل', 'فحص\u200bالمدخل', 'فحص\u202eالمدخل', 'فحص\nالمدخل'):
            with self.subTest(bad=repr(bad)):
                with self.assertRaises(ValueError):
                    ops_bridge.validate(self.base(title=bad), K)
        with self.assertRaises(ValueError):
            ops_bridge.validate(dict(key=K, actor=A, op='draft', description='عطل\u2028مخفي'), K)
        ok = ops_bridge.validate(self.base(title='  فحص المدخل  '), K)
        self.assertEqual(ok['title'], 'فحص المدخل')

    def test_bridge_strips_privilege_override_fields(self):
        out = ops_bridge.validate(self.base(role='company_admin', company_id=99, user_id=1, actor=A), K)
        self.assertEqual(out, dict(actor=A, op='staff_prepare', action='ticket_create', subject_type='common_area',
                                  subject=1, title='فحص المدخل', due=''))
        with self.assertRaises(ValueError):
            ops_bridge.validate(dict(key=K, actor='bad', op='staff_prepare', action='ticket_create', subject_type='common_area',
                                     subject=1, title='فحص المدخل', due=''), K)


if __name__ == '__main__':
    unittest.main()
