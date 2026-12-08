<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, LedgerEntry, Lease, MaintenanceTicket, Meter, Payment, PaymentMethod, PrintTemplate, Property, QuickReceipt, Reservation, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V11 Phase 3 — F44, F46, F82, F88, F92: six-role matrix and cross-tenant isolation across controllers, documents, AJAX. */
final class V11P3RoleAndIsolationMatrixTest extends TestCase
{
    use RefreshDatabase;

    private Company $a; private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Company::create(['name' => 'الضحية', 'slug' => 'victim', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $c = $this->a->id;
        $p = Property::create(['company_id' => $c, 'name' => 'عقار الضحية', 'city' => 'جدة', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c, 'property_id' => $p->id, 'code' => 'V-1', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $t = Contact::create(['company_id' => $c, 'name' => 'مستأجر الضحية', 'type' => 'tenant', 'phone' => '0550001111']);
        $l = Lease::create(['company_id' => $c, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => 'VL-1', 'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 1000, 'status' => 'active']);
        $i = Invoice::create(['company_id' => $c, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'VI-1', 'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 1000, 'status' => 'unpaid']);
        $acc = FinancialAccount::create(['company_id' => $c, 'name' => 'صندوق الضحية', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        $pay = Payment::create(['company_id' => $c, 'invoice_id' => $i->id, 'amount' => 100, 'paid_on' => today()->toDateString(), 'method' => 'cash']);
        $out = LedgerEntry::create(['company_id' => $c, 'financial_account_id' => $acc->id, 'posted_on' => today()->toDateString(), 'direction' => 'out', 'category' => 'general', 'amount' => 50, 'property_id' => $p->id]);
        $qr = QuickReceipt::create(['company_id' => $c, 'number' => 'QR-V-1', 'idempotency_key' => 'v1', 'contact_id' => $t->id, 'financial_account_id' => $acc->id, 'amount' => 100, 'paid_on' => today()->toDateString(), 'method' => 'cash']);
        $tk = MaintenanceTicket::create(['company_id' => $c, 'property_id' => $p->id, 'title' => 'بلاغ الضحية', 'priority' => 'low', 'status' => 'open']);
        $rs = Reservation::create(['company_id' => $c, 'unit_id' => $u->id, 'contact_id' => $t->id, 'reference' => 'VR-1', 'check_in' => today()->addMonth()->toDateString(), 'check_out' => today()->addMonth()->addDays(2)->toDateString(), 'total_price' => 1, 'status' => 'pending']);
        $m = Meter::create(['company_id' => $c, 'property_id' => $p->id, 'unit_id' => $u->id, 'utility_type' => 'electricity', 'meter_number' => 'VM-1', 'status' => 'active']);
        $pm = PaymentMethod::create(['company_id' => $c, 'code' => 'v_m', 'name' => 'طريقة الضحية', 'account_type' => 'any', 'is_active' => true]);
        $tpl = PrintTemplate::create(['company_id' => $c, 'name' => 'قالب الضحية', 'fields' => PrintTemplate::defaultFields()]);
        $this->ids = compact('p', 'u', 't', 'l', 'i', 'acc', 'pay', 'out', 'qr', 'tk', 'rs', 'm', 'pm', 'tpl');
    }

    private function user(string $role, ?Company $c = null): User
    {
        $c ??= $this->a;
        return User::create(['company_id' => $role === 'super_admin' ? null : $c->id, 'name' => $role, 'email' => $role.uniqid().'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    public function test_six_role_matrix_on_key_pages(): void
    {
        // route => [company_admin, manager, agent, accountant, viewer, super_admin(no support session)]
        $matrix = [
            '/dashboard' => [200, 200, 200, 200, 200, 403],
            '/platform' => [403, 403, 403, 403, 403, 200],
            '/quick-receipt' => [200, 200, 403, 200, 403, 403],
            '/settings' => [200, 200, 403, 403, 403, 403],
            '/settings/support-access' => [200, 200, 403, 403, 403, 403],
            '/staff' => [200, 200, 403, 403, 403, 403],
            '/activity-log' => [200, 200, 403, 403, 403, 403],
            '/trash' => [200, 200, 403, 403, 403, 403],
            '/maintenance' => [200, 200, 200, 403, 200, 403],
            '/imports' => [200, 200, 403, 200, 403, 403],
            '/leases/create' => [200, 200, 200, 403, 403, 403],
            '/invoices/create' => [200, 200, 403, 200, 403, 403],
            '/settings/print-templates/new' => [200, 200, 403, 403, 403, 403],
            '/documents/receipts/'.$this->ids['pay']->id => [200, 200, 403, 200, 403, 403],
        ];
        $roles = ['company_admin', 'manager', 'agent', 'accountant', 'viewer', 'super_admin'];
        foreach ($roles as $n => $role) {
            $this->actingAs($this->user($role));
            foreach ($matrix as $url => $expect) {
                $this->assertSame($expect[$n], $this->get($url)->getStatusCode(), "$role → $url");
            }
        }
    }

    public function test_writes_follow_roles(): void
    {
        $this->actingAs($this->user('viewer'));
        $this->post('/manage/contacts', ['name' => 'x', 'type' => 'tenant'])->assertForbidden();
        $this->post('/leases', [])->assertForbidden();
        $this->post('/quick-receipt', [])->assertForbidden();
        $this->patch('/maintenance/'.$this->ids['tk']->id, ['status' => 'closed'])->assertForbidden();
        $this->actingAs($this->user('accountant'));
        $this->post('/settings/payment-methods', ['name' => 'x', 'account_type' => 'any'])->assertForbidden();
        $this->post('/quick-receipt/'.$this->ids['qr']->id.'/void', ['reason' => 'محاولة إلغاء'])->assertForbidden();
        $this->actingAs($this->user('manager'));
        $this->put('/settings/company', ['name' => 'x'])->assertForbidden();
        $this->post('/staff', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'LongPassword123', 'password_confirmation' => 'LongPassword123', 'role' => 'company_admin'])->assertSessionHasErrors('role');
    }

    public function test_another_companys_admin_gets_nothing_from_any_route(): void
    {
        $b = Company::create(['name' => 'المهاجم', 'slug' => 'attacker', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs($this->user('company_admin', $b));
        $x = $this->ids;
        $gets = [
            '/leases/'.$x['l']->id, '/invoices/'.$x['i']->id, '/maintenance/'.$x['tk']->id, '/meters/'.$x['m']->id,
            '/quick-receipt/'.$x['qr']->id, '/quick-receipt/'.$x['qr']->id.'?pdf=1', '/quick-receipt/'.$x['qr']->id.'/preprinted', '/quick-receipt?contact='.$x['t']->id,
            '/documents/receipts/'.$x['pay']->id, '/documents/receipts/'.$x['pay']->id.'/preprinted', '/documents/vouchers/'.$x['out']->id,
            '/documents/statements/'.$x['t']->id, '/documents/leases/'.$x['l']->id, '/documents/invoices/'.$x['i']->id,
            '/documents/properties/'.$x['p']->id, '/documents/units/'.$x['u']->id, '/documents/meters/'.$x['m']->id,
            '/manage/properties/'.$x['p']->id, '/manage/units/'.$x['u']->id, '/manage/contacts/'.$x['t']->id, '/manage/tickets/'.$x['tk']->id,
            '/manage/contacts/'.$x['t']->id.'/edit', '/property-explorer/'.$x['p']->id, '/listings/'.$x['p']->id.'/edit',
            '/settings/print-templates/'.$x['tpl']->id, '/settings/print-templates/'.$x['tpl']->id.'/calibrate',
        ];
        foreach ($gets as $url) {
            $s = $this->get($url)->getStatusCode();
            $this->assertContains($s, [403, 404], "GET $url returned $s");
        }
        $writes = [
            ['post', '/invoices/'.$x['i']->id.'/payments', ['amount' => 1, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $x['acc']->id]],
            ['patch', '/leases/'.$x['l']->id.'/close', []], ['post', '/leases/'.$x['l']->id.'/schedule', []],
            ['patch', '/reservations/'.$x['rs']->id.'/status', ['status' => 'cancelled']], ['patch', '/maintenance/'.$x['tk']->id, ['status' => 'closed']],
            ['post', '/quick-receipt/'.$x['qr']->id.'/void', ['reason' => 'محاولة عبور']], ['put', '/settings/payment-methods/'.$x['pm']->id, ['name' => 'x', 'account_type' => 'any']],
            ['delete', '/manage/contacts/'.$x['t']->id, []], ['put', '/manage/contacts/'.$x['t']->id, ['name' => 'x', 'type' => 'tenant']],
            ['delete', '/settings/print-templates/'.$x['tpl']->id, []],
        ];
        foreach ($writes as [$m, $url, $data]) {
            $s = $this->{$m}($url, $data)->getStatusCode();
            $this->assertContains($s, [403, 404, 302], "$m $url returned $s");
            if ($s === 302) $this->assertTrue(session()->has('errors'), "$m $url redirected without error");
        }
        // AJAX lookups never return the victim's records.
        foreach (['properties', 'units', 'contacts', 'leases', 'accounts'] as $type) {
            $json = json_encode($this->getJson('/lookup/'.$type.'?q=')->json());
            foreach (['الضحية', 'V-1', 'VL-1'] as $needle) $this->assertStringNotContainsString($needle, $json, "lookup $type leaked $needle");
        }
        $this->getJson('/quick-receipt/search?q=0550001111')->assertOk()->assertJsonCount(0, 'results');
        $this->postJson('/assistant/ask', ['question' => 'كم عدد العقارات؟'])->assertOk()->assertDontSee('عقار الضحية');
        // Nothing changed in the victim company.
        $this->assertSame(1, Payment::where('company_id', $this->a->id)->count());
        $this->assertSame('active', $x['l']->fresh()->status);
        $this->assertSame('open', $x['tk']->fresh()->status);
        $this->assertNull($x['qr']->fresh()->voided_at);
        $this->assertNotNull(Contact::find($x['t']->id));
    }
}
