<?php

namespace Tests\Feature;

use App\Http\Controllers\WorkerController;
use App\Models\{ActivityLog, Company, Contact, FinancialAccount, Lease, MaintenanceTicket, Property, PropertyAccessGrant, Unit, User, Voucher, Worker, WorkerTask};
use App\Services\Assistant\{V23StaffParser, V23WebBridge, WebAssistantService};
use App\Services\VoucherPoster;
use App\Support\PropertyAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Local stand-in mirroring V23 AgentStaffActions contracts (draft/confirm/idempotency/RBAC/grants). */
final class FakeV23BridgeForTest extends V23WebBridge
{
    public int $companyId = 0;
    private array $drafts = [];
    private array $receipts = [];

    public function available(User $user): bool
    {
        return $user->is_active && (int) $user->company_id === $this->companyId && $this->companyId > 0;
    }

    public function canPropose(User $user): bool
    {
        return $this->available($user) && in_array($user->role, ['company_admin', 'manager'], true) && !PropertyAccess::restricted($user);
    }

    public function pendingDraftCode(User $user): ?string
    {
        return $this->drafts[$user->id]['code'] ?? null;
    }

    private function propIds(User $u): ?array
    {
        return PropertyAccess::restricted($u) ? PropertyAccess::grantedPropertyIds($u) : null;
    }

    public function execute(User $user, string $op, array $params = []): array
    {
        if (!$this->canPropose($user)) return ['status' => 'forbidden'];
        $cid = $this->companyId;

        if ($op === 'staff_cancel') { unset($this->drafts[$user->id]); return ['status' => 'staff_cancelled']; }

        if ($op === 'staff_report') {
            $openT = MaintenanceTicket::where('company_id', $cid)->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->count();
            $openW = WorkerTask::where('company_id', $cid)->whereIn('status', ['pending', 'in_progress'])->count();
            return ['status' => 'staff_report', 'date' => now('Asia/Riyadh')->toDateString(),
                'tasks' => ['open' => $openW, 'today' => 0, 'overdue' => 0, 'overdue_ids' => []],
                'tickets' => ['open' => $openT, 'today' => 0, 'overdue' => 0, 'overdue_ids' => []],
                'unassigned' => 0, 'workers' => Worker::where('company_id', $cid)->where('status', 'active')->count()];
        }

        if ($op === 'staff_list') {
            $list = $params['list'] ?? '';
            $items = match ($list) {
                'properties' => Property::where('company_id', $cid)->limit(10)->get(['id', 'name'])->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->all(),
                'workers' => Worker::where('company_id', $cid)->limit(10)->get(['id', 'name'])->map(fn ($x) => ['id' => $x->id, 'name' => $x->name])->all(),
                'tasks' => WorkerTask::where('company_id', $cid)->limit(10)->get(['id', 'title'])->map(fn ($x) => ['id' => $x->id, 'title' => $x->title])->all(),
                default => MaintenanceTicket::where('company_id', $cid)->limit(10)->get(['id', 'reference'])->map(fn ($x) => ['id' => $x->id, 'reference' => $x->reference])->all(),
            };
            return ['status' => 'staff_list', 'list' => $list, 'page' => 1, 'more' => false, 'items' => $items];
        }

        if ($op === 'staff_lookup') {
            $kind = $params['kind'] ?? ''; $query = (string) ($params['query'] ?? '');
            $ids = $this->propIds($user);
            $byId = str_starts_with($query, '#');
            $num = (int) ltrim($query, '#');
            $items = [];
            if ($kind === 'property') {
                $q = Property::where('company_id', $cid);
                if ($ids !== null) $q->whereIn('id', $ids);
                if ($byId) $q->whereKey($num); else $q->where('name', 'like', '%'.ltrim($query, '#').'%');
                $items = $q->limit(6)->get(['id', 'name'])->map(fn ($r) => ['id' => $r->id, 'label' => $r->name])->all();
            } elseif ($kind === 'worker') {
                $q = Worker::where('company_id', $cid)->where('status', 'active');
                if ($byId) $q->whereKey($num); else $q->where('name', 'like', '%'.ltrim($query, '#').'%');
                $items = $q->limit(6)->get(['id', 'name'])->map(fn ($r) => ['id' => $r->id, 'label' => $r->name])->all();
            } elseif ($kind === 'ticket') {
                $q = MaintenanceTicket::where('company_id', $cid)->whereIn('status', MaintenanceTicket::OPEN_STATUSES);
                if ($ids !== null) $q->whereIn('property_id', $ids);
                if ($byId) $q->whereKey($num); else $q->where('title', 'like', '%'.ltrim($query, '#').'%');
                $items = $q->limit(6)->get(['id', 'title', 'reference'])->map(fn ($r) => ['id' => $r->id, 'label' => $r->title, 'detail' => $r->reference])->all();
            } else {
                $q = WorkerTask::where('company_id', $cid)->whereIn('status', ['pending', 'in_progress']);
                if ($ids !== null) $q->whereIn('property_id', $ids);
                if ($byId) $q->whereKey($num); else $q->where('title', 'like', '%'.ltrim($query, '#').'%');
                $items = $q->limit(6)->get(['id', 'title'])->map(fn ($r) => ['id' => $r->id, 'label' => $r->title])->all();
            }
            return ['status' => 'staff_matches', 'kind' => $kind, 'items' => array_slice($items, 0, 5), 'more' => count($items) > 5];
        }

        if ($op === 'staff_prepare') {
            $act = $params['action'] ?? '';
            $title = '';
            if ($act === 'ticket_create') {
                $p = Property::where('company_id', $cid)->whereKey((int) $params['subject'])->first();
                if (!$p || ($ids = $this->propIds($user)) !== null && !in_array((int) $p->id, array_map('intval', $ids), true)) return ['status' => 'staff_target_invalid'];
                $title = (string) ($params['title'] ?? '');
                if (mb_strlen($title) < 3 || mb_strlen($title) > 190) return ['status' => 'invalid_action'];
                $titleClean = mb_substr($title, 0, 190);
                $info = $titleClean.' @ '.$p->name;
            } else {
                return ['status' => 'invalid_action'];
            }
            $code = (string) random_int(100000, 999999);
            $this->drafts[$user->id] = ['code' => $code, 'payload' => $params, 'principal' => (int) $user->id, 'title' => $titleClean, 'pid' => (int) $params['subject']];
            return ['status' => 'staff_drafted', 'code' => $code, 'summary' => 'إنشاء بلاغ صيانة مشترك «'.$titleClean.'» للعقار #'.$params['subject'].' «'.$info.'»'];
        }

        if ($op === 'staff_confirm') {
            $code = (string) ($params['code'] ?? '');
            $rk = $user->id.'|'.$code;
            if (isset($this->receipts[$rk])) return $this->receipts[$rk]; // idempotent receipt: no second write
            $d = $this->drafts[$user->id] ?? null;
            if (!$d) return ['status' => 'staff_no_draft'];
            if (!hash_equals($d['code'], $code)) return ['status' => 'wrong_code'];
            $result = DB::transaction(function () use ($d, $cid, $user) {
                $t = MaintenanceTicket::create([
                    'company_id' => $cid, 'property_id' => $d['pid'], 'unit_id' => null, 'contact_id' => null, 'lease_id' => null,
                    'title' => $d['title'], 'description' => $d['title'], 'priority' => 'medium', 'status' => 'open',
                    'source' => 'staff', 'is_billable' => false,
                ]);
                ActivityLog::create(['company_id' => $cid, 'user_id' => $user->id, 'action' => 'created', 'entity_type' => 'tickets', 'entity_id' => $t->id, 'summary' => 'web-test-create']);
                return ['status' => 'staff_saved', 'ticket' => (int) $t->id, 'reference' => (string) $t->reference, 'action' => 'ticket_create', 'target' => 'open'];
            });
            $this->receipts[$rk] = $result;
            unset($this->drafts[$user->id]);
            return $result;
        }
        return ['status' => 'forbidden'];
    }
}

final class V23WebAssistantTest extends TestCase
{
    use RefreshDatabase;

    private Company $ca;
    private Company $cb;
    private FakeV23BridgeForTest $bridge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ca = Company::create(['name' => 'أسوار الخليج للاختبار', 'slug' => 'ca-v23', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->cb = Company::create(['name' => 'شركة أخرى', 'slug' => 'cb-v23', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->bridge = new FakeV23BridgeForTest();
        $this->bridge->companyId = (int) $this->ca->id;
        $this->app->instance(V23WebBridge::class, $this->bridge);
    }

    private function user(Company $c, string $role = 'manager', string $suffix = ''): User
    {
        return User::create(['company_id' => $c->id, 'name' => 'موظف '.$role.$suffix, 'email' => $role.$suffix.'.'.$c->id.'.'.uniqid().'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    private function property(Company $c, string $name): Property
    {
        return Property::create(['company_id' => $c->id, 'name' => $name, 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
    }

    private function unit(Property $p, string $code, int $companyId): Unit
    {
        return Unit::create(['company_id' => $companyId, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 3000]);
    }

    public function test_manager_identity_ignores_client_supplied_user_company_and_role(): void
    {
        $p = $this->property($this->ca, 'عمارة النور'); $this->unit($p, '101', $this->ca->id);
        $mgr = $this->user($this->ca, 'manager', 'mgr');
        $this->actingAs($mgr);

        $r = $this->postJson('/assistant/ask', ['question' => 'ما اسمي وما دوري؟', 'company_id' => $this->cb->id, 'user_id' => 99999, 'role' => 'company_admin']);
        $r->assertOk();
        $this->assertSame('read_only', $r->json('action_state'));
        $this->assertStringContainsString($mgr->name, $r->json('answer'));

        $this->get('/assistant')->assertOk()
            ->assertSee($mgr->name)->assertSee('أسوار الخليج للاختبار')->assertSee('V23')
            ->assertDontSee('Excel')
            ->assertSee('themeToggle', false);
    }

    public function test_anonymous_and_portal_and_platform_roles_cannot_access_assistant(): void
    {
        $this->get('/assistant')->assertRedirect('/login');
        $this->postJson('/assistant/ask', ['question' => 'كم عقار؟'])->assertStatus(401);
        $this->postJson('/assistant/actions/confirm', ['code' => '123456'])->assertStatus(401);

        foreach (['tenant', 'owner', 'super_admin'] as $role) {
            $u = $this->user($this->ca, $role);
            $this->actingAs($u)->get('/assistant')->assertForbidden();
            $this->actingAs($u)->postJson('/assistant/ask', ['question' => 'كم شقة فاضية؟'])->assertForbidden();
            $this->actingAs($u)->postJson('/assistant/actions/confirm', ['code' => '123456'])->assertForbidden();
        }
        $this->assertSame(0, \App\Models\AssistantMessage::count());
    }

    public function test_administrative_assistant_cannot_do_financial_or_v23_write_actions(): void
    {
        $p = $this->property($this->ca, 'عمارة الأنوار'); $this->unit($p, 'A1', $this->ca->id);
        $agent = $this->user($this->ca, 'agent', 'asst');
        $this->actingAs($agent);

        $this->postJson('/assistant/ask', ['question' => 'مين ما دفع إيجاره؟'])->assertOk()->assertJsonPath('intent', 'finance_access');
        $r = $this->postJson('/assistant/ask', ['question' => 'أنشئ بلاغ صيانة في عقار عمارة الأنوار بعنوان تسريب مياه']);
        $r->assertOk()->assertJsonPath('intent', 'v23_permission')->assertJsonPath('action_state', 'read_only');
        $this->postJson('/assistant/actions/confirm', ['code' => '123456'])->assertOk()->assertJsonPath('action_state', 'read_only');
        $this->assertSame(0, MaintenanceTicket::count(), 'agent never creates tickets through assistant write path');

        $this->postJson('/assistant/ask', ['question' => 'كم شقة عندي فاضية؟'])->assertOk()->assertJsonPath('intent', 'available_units');
    }

    public function test_accountant_financial_handover_allowed_and_agent_denied(): void
    {
        $mgr = $this->user($this->ca, 'company_admin');
        $p = $this->property($this->ca, 'عمارة الرصيف'); $u = $this->unit($p, '7', $this->ca->id);
        $cash = FinancialAccount::create(['company_id' => $this->ca->id, 'name' => 'صندوق رئيسي', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        VoucherPoster::create($this->ca->id, 'receipt', [
            'kind' => 'service_fee', 'amount' => 1234, 'idempotency_key' => 'rec-v23-test-1', 'party_name' => 'مستأجر تجريبي', 'financial_account_id' => $cash->id,
            'method' => 'cash', 'voucher_date' => now('Asia/Riyadh')->toDateString(), 'description' => 'إيجار تجريبي', 'property_id' => $p->id, 'unit_id' => $u->id,
        ], $mgr, 'company_admin');

        $acc = $this->user($this->ca, 'accountant', 'fin');
        $this->actingAs($acc);
        $r = $this->postJson('/assistant/ask', ['question' => 'ما حالة التسليم المالي للمحاسب؟']);
        $r->assertOk()->assertJsonPath('intent', 'financial_handover_info')->assertJsonPath('action_state', 'read_only');
        $this->assertStringContainsString('1234', str_replace(',', '', $r->json('answer')));
        $this->postJson('/assistant/ask', ['question' => 'التقرير التشغيلي'])->assertOk()->assertJsonPath('intent', 'v23_permission');

        $this->actingAs($this->user($this->ca, 'agent', 'nonfin'));
        $this->postJson('/assistant/ask', ['question' => 'ما حالة التسليم المالي للمحاسب؟'])->assertOk()->assertJsonPath('intent', 'finance_access')
            ->assertJsonMissingPath('details_url');
    }

    public function test_field_worker_sees_only_own_tasks_and_updates_with_confirmation_only(): void
    {
        $p = $this->property($this->ca, 'برج الروضة');
        $fwUser = $this->user($this->ca, 'field_worker', 'w1');
        $w1 = Worker::create(['company_id' => $this->ca->id, 'user_id' => $fwUser->id, 'name' => 'نبيل الصيانة', 'job_role' => 'maintenance', 'status' => 'active']);
        $w2 = Worker::create(['company_id' => $this->ca->id, 'name' => 'ذياب النجارة', 'job_role' => 'carpentry', 'status' => 'active']);
        $t1 = WorkerTask::create(['company_id' => $this->ca->id, 'property_id' => $p->id, 'worker_id' => $w1->id, 'title' => 'إصلاح شطاف الدور الأول', 'task_type' => 'maintenance', 'status' => 'pending', 'priority' => 'medium']);
        $t2 = WorkerTask::create(['company_id' => $this->ca->id, 'property_id' => $p->id, 'worker_id' => $w2->id, 'title' => 'سر صنعة آخر عامل سري', 'task_type' => 'general', 'status' => 'pending', 'priority' => 'medium']);

        $this->actingAs($fwUser);
        $this->get('/assistant')->assertOk()->assertSee('مهامك وبلاغاتك المسندة إليك فقط');
        $r = $this->postJson('/assistant/ask', ['question' => 'مهامي']);
        $r->assertOk()->assertJsonPath('intent', 'field_my_tasks');
        $this->assertStringContainsString($t1->title, $r->json('answer'));
        $this->assertStringNotContainsString('سر صنعة آخر عامل سري', $r->json('answer'));

        // Cannot touch another worker's task, even knowing its real ID.
        $deny = $this->postJson('/assistant/ask', ['question' => 'حدّث المهمة #'.$t2->id.' إلى منجزة']);
        $deny->assertOk()->assertJsonPath('intent', 'field_task_denied')->assertJsonPath('action_state', 'read_only');
        $this->assertSame('pending', $t2->fresh()->status);

        // Own task: proposal writes nothing, confirm writes once, repeat confirm does not duplicate.
        $prop = $this->postJson('/assistant/ask', ['question' => 'حدّث المهمة #'.$t1->id.' إلى منجزة']);
        $prop->assertOk()->assertJsonPath('action_state', 'proposed');
        $code = $prop->json('draft.code');
        $this->assertSame('pending', $t1->fresh()->status);

        $conf1 = $this->postJson('/assistant/actions/confirm', ['code' => $code]);
        $conf1->assertOk()->assertJsonPath('action_state', 'completed', json_encode($conf1->json(), JSON_UNESCAPED_UNICODE));
        $this->assertSame('done', $t1->fresh()->status);
        $this->assertSame($fwUser->id, (int) $t1->fresh()->completed_by);

        $logsAfterFirst = ActivityLog::where('entity_type', 'worker_tasks')->where('entity_id', $t1->id)->count();
        $conf2 = $this->postJson('/assistant/actions/confirm', ['code' => $code]);
        $conf2->assertOk()->assertJsonPath('action_state', 'completed');
        $this->assertSame($logsAfterFirst, ActivityLog::where('entity_type', 'worker_tasks')->where('entity_id', $t1->id)->count(), 'repeat confirm creates no second audit/business write');

        // Unlinked field_worker has no worker directory profile -> zero data.
        $lonely = $this->user($this->ca, 'field_worker', 'lonely');
        $this->actingAs($lonely)->postJson('/assistant/ask', ['question' => 'مهامي'])->assertOk()->assertJsonPath('intent', 'worker_profile_missing');
    }

    public function test_full_v23_maintenance_round_trip_idempotency_and_cross_user_draft_isolation(): void
    {
        $p = $this->property($this->ca, 'مجمع الياسمين');
        $mgr = $this->user($this->ca, 'manager', 'lead');
        $other = $this->user($this->ca, 'manager', 'peer');
        $this->actingAs($mgr);

        // Safe read-only question writes zero business records.
        $ro = $this->postJson('/assistant/ask', ['question' => 'كم شقة عندي فاضية؟']);
        $ro->assertOk()->assertJsonPath('action_state', 'read_only');
        $this->assertSame(0, MaintenanceTicket::count());

        // Context-aware slot filling over follow-up turns (never trusting frontend IDs).
        $s1 = $this->postJson('/assistant/ask', ['question' => 'أنشئ بلاغ صيانة']);
        $s1->assertOk()->assertJsonPath('intent', 'v23_need_input')->assertJsonPath('action_state', 'read_only');
        $s2 = $this->postJson('/assistant/ask', ['question' => 'مجمع الياسمين']);
        $s2->assertOk()->assertJsonPath('intent', 'v23_need_input');
        $s3 = $this->postJson('/assistant/ask', ['question' => 'تسريب مياه في السطح']);
        $s3->assertOk()->assertJsonPath('intent', 'v23_action_proposed')->assertJsonPath('action_state', 'proposed');
        $code = $s3->json('draft.code');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);
        $this->assertSame(0, MaintenanceTicket::count(), 'proposal is a draft only — zero business writes before confirmation');

        // Another user in the same company cannot consume manager's draft with its code.
        $this->actingAs($other)->postJson('/assistant/actions/confirm', ['code' => $code])
            ->assertOk()->assertJsonPath('action_state', 'read_only')->assertJsonPath('intent', 'action_no_draft');
        $this->assertSame(0, MaintenanceTicket::count());

        // Wrong code rejected without write.
        $this->actingAs($mgr)->postJson('/assistant/actions/confirm', ['code' => $code === '000000' ? '000001' : '000000'])
            ->assertOk()->assertJsonPath('intent', 'action_wrong_code');
        $this->assertSame(0, MaintenanceTicket::count());

        // Correct confirmation -> verified real DB row + record link.
        $done = $this->postJson('/assistant/actions/confirm', ['code' => $code]);
        $done->assertOk()->assertJsonPath('action_state', 'completed');
        $this->assertSame(1, MaintenanceTicket::count());
        $ticket = MaintenanceTicket::first();
        $this->assertSame((int) $this->ca->id, (int) $ticket->company_id);
        $this->assertStringContainsString('تسريب مياه في السطح', $ticket->title);
        $this->assertSame($ticket->id, (int) $done->json('record.id'));
        $this->assertSame('/maintenance/'.$ticket->id, $done->json('details_url'));

        // Repeating the exact confirmation returns completed without duplicate insert.
        $this->postJson('/assistant/actions/confirm', ['code' => $code])->assertOk()->assertJsonPath('action_state', 'completed');
        $this->assertSame(1, MaintenanceTicket::count());

        // Cancel flow prevents later confirmation.
        $this->postJson('/assistant/ask', ['question' => 'أنشئ بلاغ صيانة: شطاف مكسور في عقار مجمع الياسمين'])->assertOk()->assertJsonPath('action_state', 'proposed');
        $prop2 = $this->postJson('/assistant/ask', ['question' => 'أنشئ بلاغ صيانة في عقار مجمع الياسمين بعنوان كسر مصباح المدخل']);
        $prop2->assertOk()->assertJsonPath('action_state', 'proposed');
        $code2 = $prop2->json('draft.code');
        $this->postJson('/assistant/actions/cancel')->assertOk()->assertJsonPath('action_state', 'cancelled');
        $this->postJson('/assistant/actions/confirm', ['code' => $code2])->assertOk()->assertJsonPath('intent', 'action_no_draft');
        $this->assertSame(1, MaintenanceTicket::count());

        // History isolated per user and company.
        $this->actingAs($other)->get('/assistant')->assertOk()->assertDontSee('شطاف مكسور في عقار');
        $this->actingAs($mgr)->get('/assistant')->assertOk()->assertSee('تسريب مياه في السطح');
        $this->assertGreaterThan(0, \App\Models\AssistantMessage::where('company_id', $this->ca->id)->where('user_id', $mgr->id)->count());
        $this->assertSame(0, \App\Models\AssistantMessage::where('company_id', $this->cb->id)->count());
    }

    public function test_property_restricted_manager_and_cross_company_cannot_reach_ungranted_v23_records(): void
    {
        $p1 = $this->property($this->ca, 'عقار ألف السري');
        $p2 = $this->property($this->ca, 'عقار باء المصرح');
        $uA = $this->user($this->ca, 'agent', 'restricted');
        $uA->forceFill(['scope_properties' => true])->save();
        PropertyAccessGrant::create(['company_id' => $this->ca->id, 'user_id' => $uA->id, 'property_id' => $p2->id, 'can_view_property' => true]);
        PropertyAccess::forgetCache($uA->id);

        $this->actingAs($uA);
        // Restricted managers are forbidden from V23 write ops (V23 contract) and never see ungranted property.
        $r = $this->postJson('/assistant/ask', ['question' => 'أنشئ بلاغ صيانة في عقار '.$p1->name.' بعنوان تسريب']);
        $r->assertOk()->assertJsonPath('intent', 'v23_permission');
        $this->assertStringNotContainsString('عقار ألف السري', $r->json('answer'));

        // Cross-company user (company B) asking V23 commands cannot touch company A.
        $this->actingAs($this->user($this->cb, 'manager', 'otherco'));
        $rc = $this->postJson('/assistant/ask', ['question' => 'أنشئ بلاغ صيانة في عقار '.$p1->name.' بعنوان اختراق']);
        $rc->assertOk()->assertJsonPath('intent', 'v23_permission');
        $this->assertSame(0, MaintenanceTicket::count());
    }

    public function test_malformed_confirmation_rejected_and_urls_sanitized_and_parser_bilingual(): void
    {
        $this->actingAs($this->user($this->ca, 'manager'));
        $this->postJson('/assistant/actions/confirm', ['code' => '12'])->assertStatus(422);
        $this->postJson('/assistant/actions/confirm', ['code' => 'abc123'])->assertStatus(422);
        $this->assertSame(0, MaintenanceTicket::count());

        $svc = app(WebAssistantService::class);
        $this->assertNull($svc->cleanUrl('https://evil.example.com/steal'));
        $this->assertNull($svc->cleanUrl('//evil.example.com/x'));
        $this->assertSame('/maintenance/5', $svc->cleanUrl('/maintenance/5'));

        $t = V23StaffParser::detect('أنشئ بلاغ صيانة في عقار النور بعنوان إصلاح الإنارة');
        $this->assertSame('ticket_create', $t['type']);
        $this->assertSame('النور', $t['property']);
        $this->assertSame('إصلاح الإنارة', $t['title']);
        $t2 = V23StaffParser::detect('أسند البلاغ #14 إلى أحمد');
        $this->assertSame('ticket_assign', $t2['type']);
        $this->assertSame('#14', $t2['ticket']);
        $this->assertSame('أحمد', $t2['worker']);
        $t3 = V23StaffParser::detect('update task #7 to done');
        $this->assertSame('task_update', $t3['type']);
        $this->assertSame('done', $t3['target']);
        $this->assertNull(V23StaffParser::detect('أنشئ سند صرف 300 كهرباء'));
        $this->assertNull(V23StaffParser::detect('سجل دفعة 500 للمستأجر سامر'));
    }
}
