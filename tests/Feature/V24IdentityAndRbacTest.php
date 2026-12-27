<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Invoice, Lease, Property, PropertyAccessGrant, Unit, User, Worker};
use App\Support\AgentOperations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class V24IdentityAndRbacTest extends TestCase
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

    private function makeUser(int $cid, string $role, string $name = 'رامي'): User
    {
        return User::create(['company_id' => $cid, 'name' => $name, 'email' => 'u'.uniqid().'@t.test', 'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    private function linkActor(string $actor, string $role, int $principalId): void
    {
        $ch = AgentOperations::challenge($actor);
        $this->assertSame('challenge', $ch['status']);
        $this->assertTrue(AgentOperations::bind($ch['code'], $role, $principalId, 1, 3600));
    }

    public function test_challenge_expiry_invalid_reuse_and_cross_company_principal_rejection(): void
    {
        Company::unguarded(fn () => Company::create(['id' => 2, 'name' => 'أسوار', 'slug' => 'omar-realestate', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]));
        $c3 = Company::create(['name' => 'أخرى', 'slug' => 'c3', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $staff2 = $this->makeUser(2, 'accountant', 'رامي');
        $staff3 = $this->makeUser($c3->id, 'company_admin', 'رامي');

        $actor = hash('sha256', 'demo-test-tg-700001');
        // Invalid code never binds.
        $this->assertFalse(AgentOperations::bind('0123456789AB', 'staff', $staff2->id, 1));

        // Expired code never binds even for a valid principal.
        $exp = AgentOperations::challenge($actor);
        AgentOperations::state(function (&$s) use ($exp) { $k = hash('sha256', strtoupper($exp['code'])); $s['challenges'][$k]['expires'] = time() - 5; });
        $this->assertFalse(AgentOperations::bind($exp['code'], 'staff', $staff2->id, 1));
        $this->assertSame('not_linked', AgentOperations::execute(['actor' => $actor, 'op' => 'status'])['status']);

        // Cross-company staff id is rejected by principal() despite identical display name.
        $ch2 = AgentOperations::challenge($actor);
        $this->assertFalse(AgentOperations::bind($ch2['code'], 'staff', $staff3->id, 1));

        // Valid bind works once, then replay of the same code fails; revoke removes authorization immediately.
        $ch3 = AgentOperations::challenge($actor);
        $this->assertTrue(AgentOperations::bind($ch3['code'], 'staff', $staff2->id, 1, 3600));
        $this->assertFalse(AgentOperations::bind($ch3['code'], 'staff', $staff2->id, 1, 3600));
        $this->assertSame('ok', AgentOperations::execute(['actor' => $actor, 'op' => 'status'])['status']);
        AgentOperations::revoke($actor);
        $this->assertSame('not_linked', AgentOperations::execute(['actor' => $actor, 'op' => 'status'])['status']);
    }

    public function test_identical_names_role_boundaries_and_financial_isolation_with_real_db(): void
    {
        Company::unguarded(fn () => Company::create(['id' => 2, 'name' => 'أسوار', 'slug' => 'omar-realestate', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]));
        $c3 = Company::create(['name' => 'أخرى', 'slug' => 'c3', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);

        $manager = $this->makeUser(2, 'company_admin', 'مدير الشركة');
        $assistant = $this->makeUser(2, 'agent', 'رامي'); // administrative assistant
        $accountant = $this->makeUser(2, 'accountant', 'رامي');
        $otherWorkerUser = $this->makeUser($c3->id, 'field_worker', 'رامي');

        $pa = Property::create(['company_id' => 2, 'name' => 'عمارة أ', 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $pb = Property::create(['company_id' => 2, 'name' => 'عمارة ب', 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $pc3 = Property::create(['company_id' => $c3->id, 'name' => 'عمارة خارجية', 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $uA = Unit::create(['company_id' => 2, 'property_id' => $pa->id, 'code' => '101', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 2000]);
        $uB = Unit::create(['company_id' => 2, 'property_id' => $pb->id, 'code' => '102', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 2500]);

        $w1 = Worker::create(['company_id' => 2, 'name' => 'رامي', 'job_role' => 'electrician', 'status' => 'active']);
        $w2 = Worker::create(['company_id' => 2, 'name' => 'رامي', 'job_role' => 'plumber', 'status' => 'active']);
        $foreignWorker = Worker::create(['company_id' => $c3->id, 'name' => 'رامي', 'job_role' => 'plumber', 'status' => 'active']);

        $tenantC = Contact::create(['company_id' => 2, 'name' => 'رامي', 'type' => 'tenant']);
        $lease = Lease::create(['company_id' => 2, 'unit_id' => $uA->id, 'contact_id' => $tenantC->id, 'contract_number' => 'L-T1', 'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addMonths(6)->toDateString(), 'rent_amount' => 2000, 'billing_cycle' => 'monthly', 'status' => 'active']);
        Invoice::create(['company_id' => 2, 'lease_id' => $lease->id, 'contact_id' => $tenantC->id, 'number' => 'INV-T1', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 2000, 'status' => 'unpaid']);
        $otherTenant = Contact::create(['company_id' => 2, 'name' => 'مستأجر آخر', 'type' => 'tenant']);
        Invoice::create(['company_id' => 2, 'lease_id' => $lease->id, 'contact_id' => $otherTenant->id, 'number' => 'INV-OTHER', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 5000, 'status' => 'unpaid']);
        $c3Contact = Contact::create(['company_id' => $c3->id, 'name' => 'عميل الشركة الثالثة', 'type' => 'tenant']);
        Invoice::create(['company_id' => $c3->id, 'lease_id' => null, 'contact_id' => $c3Contact->id, 'number' => 'INV-C3', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 9999, 'status' => 'unpaid']);

        // Manager link: two workers named "رامي" return 2 distinct candidates, cross-company worker/property never returned.
        $mgrActor = hash('sha256', 'mgr-actor-v24');
        $this->linkActor($mgrActor, 'staff', (int) $manager->id);
        $lk = AgentOperations::execute(['actor' => $mgrActor, 'op' => 'staff_lookup', 'kind' => 'worker', 'query' => 'رامي', 'property' => 0]);
        $this->assertSame('staff_matches', $lk['status']);
        $this->assertCount(2, $lk['items']);
        $ids = array_column($lk['items'], 'id');
        sort($ids);
        $this->assertSame([$w1->id, $w2->id], $ids);
        $this->assertNotContains($foreignWorker->id, $ids);

        $lp = AgentOperations::execute(['actor' => $mgrActor, 'op' => 'staff_lookup', 'kind' => 'property', 'query' => 'عمارة خارجية', 'property' => 0]);
        $this->assertSame([], $lp['items']);

        // Administrative assistant link: same display name "رامي", explicit ID bound to agent role — financial queries denied.
        $asActor = hash('sha256', 'as-actor-v24');
        $this->linkActor($asActor, 'staff', (int) $assistant->id);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $asActor, 'op' => 'invoices'])['status']);
        $this->assertSame('ok', AgentOperations::execute(['actor' => $asActor, 'op' => 'tasks'])['status']);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $asActor, 'op' => 'staff_context'])['status']);
        $this->assertSame('ok', AgentOperations::execute(['actor' => $asActor, 'op' => 'occupancy'])['status']);

        // Accountant link: sees company-2 open invoice counts (2), not company-3 or other-company amounts; no task/staff writes.
        $acActor = hash('sha256', 'ac-actor-v24');
        $this->linkActor($acActor, 'staff', (int) $accountant->id);
        $inv = AgentOperations::execute(['actor' => $acActor, 'op' => 'invoices']);
        $this->assertSame('ok', $inv['status']);
        $this->assertSame(2, $inv['open'], 'Only company-2 open invoices counted');
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $acActor, 'op' => 'tasks'])['status']);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $acActor, 'op' => 'staff_list', 'list' => 'workers', 'page' => 1])['status']);

        // Tenant link: only own lease/invoices, occupancy forbidden, and never V23 staff ops.
        $tActor = hash('sha256', 't-actor-v24');
        $this->linkActor($tActor, 'tenant', (int) $tenantC->id);
        $tInv = AgentOperations::execute(['actor' => $tActor, 'op' => 'invoices']);
        $this->assertSame('ok', $tInv['status']);
        $this->assertSame(1, $tInv['open']);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $tActor, 'op' => 'occupancy'])['status']);
        $this->assertSame('forbidden', AgentOperations::execute(['actor' => $tActor, 'op' => 'staff_lookup', 'kind' => 'worker', 'query' => 'رامي', 'property' => 0])['status']);
        $this->assertNull(AgentOperations::principal('staff', (int) $otherWorkerUser->id));

        // Property-grant isolation for a scoped assistant: occupancy counts only granted property A.
        $scoped = $this->makeUser(2, 'agent', 'رامي');
        $scoped->update(['scope_properties' => true]);
        PropertyAccessGrant::create(['company_id' => 2, 'user_id' => $scoped->id, 'property_id' => $pa->id, 'can_view_property' => true, 'can_view_rent_price' => true]);
        $scActor = hash('sha256', 'sc-actor-v24');
        $this->linkActor($scActor, 'staff', (int) $scoped->id);
        $occ = AgentOperations::execute(['actor' => $scActor, 'op' => 'occupancy']);
        $this->assertSame('ok', $occ['status']);
        $this->assertSame(1, $occ['total'], 'Scoped assistant only counts granted property units');
    }
}
