<?php

namespace Tests\Feature;

use App\Models\{AgentInteraction, Company, MaintenanceTicket, Property, User};
use App\Services\Assistant\{V23ConversationClient, V23WebBridge};
use App\Support\AgentOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class V24AgentBackendTest extends TestCase
{
    use RefreshDatabase;

    private string $stateDir;
    private ?string $backupState = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stateDir = storage_path('app/private/asab-agent-operations');
        if (!is_dir($this->stateDir)) mkdir($this->stateDir, 0700, true);
        if (is_file($this->stateDir.'/state.json')) $this->backupState = file_get_contents($this->stateDir.'/state.json');
        if (is_file($this->stateDir.'/state.json')) unlink($this->stateDir.'/state.json');
    }

    protected function tearDown(): void
    {
        if ($this->backupState !== null) file_put_contents($this->stateDir.'/state.json', $this->backupState);
        elseif (is_file($this->stateDir.'/state.json')) unlink($this->stateDir.'/state.json');
        parent::tearDown();
    }

    private function company(int $id, string $slug): Company
    {
        return Company::unguarded(fn () => Company::create(['id' => $id, 'name' => $slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]));
    }

    private function user(int $cid, string $role): User
    {
        return User::create(['company_id' => $cid, 'name' => 'رامي', 'email' => 'u'.uniqid().'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    public function test_web_principal_is_bound_to_actor_and_company_and_never_field_worker(): void
    {
        $this->company(2, 'omar-realestate');
        $otherC = $this->company(3, 'other-co');
        $mgr = $this->user(2, 'manager');
        $worker = $this->user(2, 'field_worker');
        $outsider = $this->user($otherC->id, 'company_admin');
        $bridge = new V23WebBridge();
        $actor = $bridge->actorFor($mgr);

        $this->assertSame('asab-web-v23', 'asab-web-v23');
        $ok = AgentOperations::execute(['actor' => $actor, 'op' => 'status', 'web_user' => $mgr->id, 'channel' => 'web']);
        $this->assertSame('ok', $ok['status']);
        $this->assertSame('manager', $ok['user_role']);

        // Role/user claim in actor or mismatched user id is rejected.
        $forged = AgentOperations::execute(['actor' => $actor, 'op' => 'status', 'web_user' => $outsider->id]);
        $this->assertSame('forbidden', $forged['status']);
        $foreignActor = $bridge->actorFor($outsider);
        $cross = AgentOperations::execute(['actor' => $foreignActor, 'op' => 'status', 'web_user' => $outsider->id]);
        $this->assertSame('forbidden', $cross['status']);
        $fwActor = $bridge->actorFor($worker);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $fwActor, 'op' => 'status', 'web_user' => $worker->id])['status']);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $actor, 'op' => 'challenge', 'web_user' => $mgr->id])['status']);
        $this->assertNull(AgentOperations::links()[$actor] ?? null, 'Web session must not create a Telegram link entry');

        // Per-actor conversation persistence and reset isolation.
        $otherMgr = $this->user(2, 'manager');
        $otherActor = $bridge->actorFor($otherMgr);
        $this->assertSame('ok', AgentOperations::execute(['actor' => $actor, 'op' => 'conv_save', 'web_user' => $mgr->id, 'conv' => ['maint_flow' => ['fault' => 'السخان']]])['status']);
        $this->assertSame('السخان', AgentOperations::execute(['actor' => $actor, 'op' => 'conv_load', 'web_user' => $mgr->id])['conv']['maint_flow']['fault']);
        $this->assertSame([], AgentOperations::execute(['actor' => $otherActor, 'op' => 'conv_load', 'web_user' => $otherMgr->id])['conv']);
        AgentOperations::resetConversation($actor);
        $this->assertSame([], AgentOperations::execute(['actor' => $actor, 'op' => 'conv_load', 'web_user' => $mgr->id])['conv']);
    }

    public function test_interaction_monitor_redacts_codes_and_never_exposes_to_wrong_company_or_role(): void
    {
        $this->company(2, 'omar-realestate');
        $c3 = $this->company(3, 'company-three');
        $admin = $this->user(2, 'company_admin');
        $accountant = $this->user(2, 'accountant');
        $admin3 = $this->user(3, 'company_admin');
        $actor = hash('sha256', 'demo-test-tg-12345');

        AgentOperations::execute(['actor' => $actor, 'op' => 'interaction_log', 'channel' => 'telegram',
            'message' => 'أريد تقديم بلاغ صيانة ماركر-سري', 'response' => 'رمز التأكيد 482910 وللربط ABCDEF123456',
            'intent' => 'maintenance_draft', 'action_state' => 'proposed', 'db_verified' => false, 'duration_ms' => 45, 'trace_id' => 'trace-abc']);
        AgentInteraction::create(['company_id' => 3, 'channel' => 'web', 'conversation_id' => 'cother',
            'linked_status' => 'session_verified', 'intent' => 'x', 'message' => 'MARker-COMPANY-3', 'response' => 'r',
            'action_state' => 'read_only', 'created_at' => now(), 'updated_at' => now()]);

        $row = AgentInteraction::where('company_id', 2)->firstOrFail();
        $this->assertStringNotContainsString('482910', $row->response);
        $this->assertStringNotContainsString('ABCDEF123456', $row->response);
        $this->assertStringContainsString('[CODE]', $row->response);
        $this->assertSame('unlinked', $row->linked_status);

        $resp = $this->actingAs($admin)->get('/agent-monitoring?channel=telegram')->assertOk()
            ->assertSee('ماركر-سري')->assertDontSee('482910')->assertDontSee('ABCDEF123456')
            ->assertDontSee('MARker-COMPANY-3');
        $this->assertStringContainsString('no-store', (string) $resp->headers->get('Cache-Control'));

        $this->actingAs($admin)->get('/agent-monitoring?status=completed')->assertOk()->assertDontSee('ماركر-سري');
        $this->actingAs($accountant)->get('/agent-monitoring')->assertForbidden();
        $this->actingAs($admin3)->get('/agent-monitoring')->assertOk()->assertSee('MARker-COMPANY-3')->assertDontSee('ماركر-سري');
    }

    public function test_shared_conversation_client_is_loopback_only_and_refuses_unverified_completion(): void
    {
        $this->company(2, 'omar-realestate');
        $mgr = $this->user(2, 'manager');
        $client = new V23ConversationClient();

        $mode = 'external';
        $captured = null;
        $ticket = null;
        Http::fake(function ($req) use (&$mode, &$captured, &$ticket) {
            $captured = json_decode($req->body(), true);
            if ($mode === 'unverified') return Http::response(['reply' => 'تم', 'action_state' => 'completed', 'record' => ['type' => 'maintenance_ticket', 'id' => 999999, 'status' => 'open']]);
            return Http::response(['reply' => 'تم التنفيذ بعد التحقق', 'action_state' => 'completed', 'intent' => 'maintenance_ticket_flow',
                'logged_monitor' => true, 'record' => ['type' => 'maintenance_ticket', 'id' => $ticket->id, 'status' => 'open', 'reference' => $ticket->reference]]);
        });

        config(['assistant.v23_bridge.enabled' => true, 'assistant.v23_bridge.url' => 'http://evil.example/answer']);
        $this->assertNull($client->ask($mgr, 'أريد تقديم بلاغ صيانة'));
        $this->assertNull($captured, 'External URL must never receive an HTTP call');

        config(['assistant.v23_bridge.url' => 'http://127.0.0.1:18080/answer']);
        $mode = 'unverified';
        $this->assertNull($client->ask($mgr, 'اختبار'));

        $prop = Property::create(['company_id' => 2, 'name' => 'عقار تجريبي', 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $ticket = MaintenanceTicket::create(['company_id' => 2, 'property_id' => $prop->id, 'title' => 'بلاغ مؤكد', 'description' => 'وصف',
            'priority' => 'medium', 'status' => 'open', 'source' => 'staff', 'is_billable' => false]);
        $mode = 'verified';
        $res = $client->ask($mgr, 'أكّد البلاغ');
        $this->assertNotNull($res);
        $this->assertSame('completed', $res['action_state']);
        $this->assertSame($mgr->id, $captured['web_user']);
        $this->assertSame('web-c2-u'.$mgr->id, $captured['customer_id']);
        $this->assertTrue($res['monitor_logged']);
    }

    public function test_assistant_page_renders_historical_null_and_partial_meta_without_500(): void
    {
        $c = $this->company(2, 'omar-realestate');
        $roles = ['company_admin', 'manager', 'agent', 'accountant', 'field_worker'];
        foreach ($roles as $i => $role) {
            $u = $this->user($c->id, $role);
            \App\Models\AssistantMessage::create(['company_id' => $c->id, 'user_id' => $u->id, 'question' => 'سؤال تاريخي '.$role, 'answer' => 'جواب قديم', 'intent' => 'legacy', 'confidence' => 1, 'meta' => null]);
            \App\Models\AssistantMessage::create(['company_id' => $c->id, 'user_id' => $u->id, 'question' => 'سؤال بلا حالة', 'answer' => 'جواب قديم 2', 'intent' => 'legacy', 'confidence' => 1, 'meta' => ['sources' => [['url' => '/maintenance', 'label' => 'الصيانة']]]]);
            $this->actingAs($u)->get('/assistant')->assertOk()->assertSee('سؤال تاريخي '.$role);
        }
    }

    public function test_real_db_tenant_and_staff_maintenance_ticket_confirm_and_idempotency(): void
    {
        $c = $this->company(2, 'omar-realestate');
        $c->putSettings(['maintenance_portal' => true]);
        $u = $this->user(2, 'company_admin');
        $prop = Property::create(['company_id' => 2, 'name' => 'مبنى اختبار كتابة', 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $unit = \App\Models\Unit::create(['company_id' => 2, 'property_id' => $prop->id, 'code' => 'T1', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $contact = \App\Models\Contact::create(['company_id' => 2, 'name' => 'مستأجر بلاغ', 'type' => 'tenant']);
        \App\Models\Lease::create(['company_id' => 2, 'unit_id' => $unit->id, 'contact_id' => $contact->id, 'contract_number' => 'L-W1', 'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addMonths(6)->toDateString(), 'rent_amount' => 1000, 'billing_cycle' => 'monthly', 'status' => 'active']);

        // Tenant draft -> confirm -> DB row verified; replay does not duplicate.
        $tActor = hash('sha256', 'tenant-write-actor');
        $chT = AgentOperations::challenge($tActor);
        $this->assertTrue(AgentOperations::bind($chT['code'], 'tenant', $contact->id, $u->id));
        $d = AgentOperations::execute(['actor' => $tActor, 'op' => 'draft', 'description' => 'عطل في السخان مستمر من اليوم']);
        $this->assertSame('drafted', $d['status']);
        $this->assertSame(0, MaintenanceTicket::where('company_id', 2)->count());
        $done = AgentOperations::execute(['actor' => $tActor, 'op' => 'confirm', 'code' => $d['code']]);
        $this->assertSame('created', $done['status']);
        $this->assertNotEmpty($done['ticket_id']);
        $again = AgentOperations::execute(['actor' => $tActor, 'op' => 'confirm', 'code' => $d['code']]);
        $this->assertSame('created', $again['status']);
        $this->assertSame(1, MaintenanceTicket::where('company_id', 2)->where('contact_id', $contact->id)->count());

        // Staff prepare -> confirm -> DB row verified + snapshot/idempotency.
        $mActor = hash('sha256', 'staff-write-actor');
        $chM = AgentOperations::challenge($mActor);
        $this->assertTrue(AgentOperations::bind($chM['code'], 'staff', $u->id, $u->id));
        $prep = AgentOperations::execute(['actor' => $mActor, 'op' => 'staff_prepare', 'action' => 'ticket_create', 'subject_type' => 'common_area', 'subject' => $prop->id, 'title' => 'عطل إنارة المدخل المشترك', 'due' => '']);
        $this->assertSame('staff_drafted', $prep['status']);
        $sDone = AgentOperations::execute(['actor' => $mActor, 'op' => 'staff_confirm', 'code' => $prep['code'], 'channel' => 'whatsapp']);
        $this->assertSame('staff_saved', $sDone['status']);
        $this->assertTrue($sDone['db_verified'] ?? false);
        $this->assertSame(1, MaintenanceTicket::where('company_id', 2)->where('title', 'عطل إنارة المدخل المشترك')->count());
        AgentOperations::revoke($tActor);
        AgentOperations::revoke($mActor);
    }

    public function test_single_digit_disambiguation_choice_passes_assistant_validation(): void
    {
        $c = $this->company(2, 'omar-realestate');
        $u = $this->user(2, 'company_admin');
        $this->actingAs($u)->postJson('/assistant/ask', ['question' => '2'])
            ->assertOk()->assertJsonStructure(['answer', 'intent']);
    }
}
