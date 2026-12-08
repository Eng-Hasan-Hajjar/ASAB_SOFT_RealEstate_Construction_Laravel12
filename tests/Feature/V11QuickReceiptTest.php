<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, LedgerEntry, Lease, Payment, Property, PropertyAccessGrant, QuickReceipt, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V11 Phase 1 — Quick Receipt: search, allocation, idempotency, isolation, permissions, printing. */
final class V11QuickReceiptTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $slug): Company
    {
        return Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function user(Company $c, string $role, array $extra = []): User
    {
        return User::create(['company_id' => $c->id, 'name' => $role.' '.$c->slug, 'email' => $role.'.'.$c->slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true] + $extra);
    }

    /** Tenant with an active lease and two open invoices (1000 due earlier, 1500 due later). */
    private function tenant(Company $c, string $name = 'أحمد السالم', string $code = 'A-101', string $contract = 'L-2026-77'): array
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'برج النخيل '.$c->slug.' '.$code, 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $t = Contact::create(['company_id' => $c->id, 'name' => $name, 'type' => 'tenant', 'phone' => '0551234567']);
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => $contract,
            'starts_on' => today()->subMonths(3)->toDateString(), 'ends_on' => today()->addMonths(9)->toDateString(), 'rent_amount' => 12000, 'status' => 'active']);
        $i1 = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'INV-'.$c->slug.($code === 'A-101' ? '' : '-'.$code).'-1',
            'issued_on' => today()->subDays(40)->toDateString(), 'due_on' => today()->subDays(30)->toDateString(), 'amount' => 1000, 'status' => 'unpaid']);
        $i2 = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'INV-'.$c->slug.($code === 'A-101' ? '' : '-'.$code).'-2',
            'issued_on' => today()->subDays(5)->toDateString(), 'due_on' => today()->addDays(5)->toDateString(), 'amount' => 1500, 'status' => 'unpaid']);
        $cash = FinancialAccount::create(['company_id' => $c->id, 'name' => 'الصندوق '.$c->slug.$code, 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        $bank = FinancialAccount::create(['company_id' => $c->id, 'name' => 'البنك '.$c->slug.$code, 'type' => 'bank', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        return compact('p', 'u', 't', 'l', 'i1', 'i2', 'cash', 'bank');
    }

    private function payload(array $d, array $over = []): array
    {
        return array_merge(['idempotency_key' => 'k-'.uniqid(), 'contact_id' => $d['t']->id, 'amount' => 1200,
            'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $d['cash']->id, 'allocate_oldest' => 1], $over);
    }

    public function test_search_by_name_variant_phone_contract_and_unit_is_company_scoped(): void
    {
        $a = $this->company('qa'); $b = $this->company('qb');
        $d = $this->tenant($a);
        $this->tenant($b, 'أحمد الغريب', 'B-9', 'L-OTHER');
        $this->actingAs($this->user($a, 'accountant'));

        foreach (['احمد', 'أحمد', '0551', 'L-2026', 'A-101'] as $q) {
            $res = $this->getJson('/quick-receipt/search?q='.urlencode($q))->assertOk()->json('results');
            $this->assertSame([$d['t']->id], array_column($res, 'id'), 'query '.$q);
        }
        $this->getJson('/quick-receipt/search?q=L-OTHER')->assertOk()->assertJsonCount(0, 'results');
        // Server-rendered search (no-JS path) jumps straight to the single match.
        $this->get('/quick-receipt?q=A-101')->assertRedirect('/quick-receipt?contact='.$d['t']->id);
    }

    public function test_screen_shows_active_lease_and_open_invoices(): void
    {
        $c = $this->company('qs'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        $this->get('/quick-receipt?contact='.$d['t']->id)->assertOk()
            ->assertSee('L-2026-77')->assertSee('INV-qs-1')->assertSee('INV-qs-2')->assertSee('name="idempotency_key"', false);
    }

    public function test_receipt_allocates_oldest_first_with_partial_and_posts_ledger(): void
    {
        $c = $this->company('qr'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        // V11-F13 (Phase 2): with two open invoices, no selection and no explicit choice → refused.
        $this->post('/quick-receipt', $this->payload($d, ['amount' => 1200, 'allocate_oldest' => 0]))->assertSessionHasErrors('invoice_ids');
        $this->assertSame(0, Payment::count());
        $resp = $this->post('/quick-receipt', $this->payload($d, ['amount' => 1200, 'reference' => 'R-1', 'allocate_oldest' => 1]));
        $receipt = QuickReceipt::firstOrFail();
        $resp->assertRedirect('/quick-receipt/'.$receipt->id);

        $this->assertSame('QR-'.$c->id.'-'.str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT), $receipt->number);
        $this->assertSame('paid', $d['i1']->fresh()->status);
        $this->assertSame('partially_paid', $d['i2']->fresh()->status);
        $this->assertEqualsWithDelta(1000, (float) Payment::where('invoice_id', $d['i1']->id)->sum('amount'), 0.0001);
        $this->assertEqualsWithDelta(200, (float) Payment::where('invoice_id', $d['i2']->id)->sum('amount'), 0.0001);
        $this->assertSame(2, Payment::where('quick_receipt_id', $receipt->id)->count());
        $this->assertSame(2, LedgerEntry::where('financial_account_id', $d['cash']->id)->where('direction', 'in')->count());
        $this->assertEqualsWithDelta(1200, (float) LedgerEntry::sum('amount'), 0.0001);
        $this->assertSame($d['u']->id, LedgerEntry::first()->unit_id);
    }

    public function test_selected_invoice_only(): void
    {
        $c = $this->company('qi'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'manager'));
        $this->post('/quick-receipt', $this->payload($d, ['amount' => 1500, 'invoice_ids' => [$d['i2']->id]]))->assertSessionHasNoErrors();
        $this->assertSame('unpaid', $d['i1']->fresh()->status);
        $this->assertSame('paid', $d['i2']->fresh()->status);
    }

    public function test_repeated_submit_does_not_duplicate_payments_or_postings(): void
    {
        $c = $this->company('qd'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        $data = $this->payload($d, ['amount' => 500, 'idempotency_key' => 'same-key-123']);
        $this->post('/quick-receipt', $data)->assertSessionHasNoErrors();
        $this->post('/quick-receipt', $data)->assertRedirect('/quick-receipt/'.QuickReceipt::first()->id);
        $this->assertSame(1, QuickReceipt::count());
        $this->assertSame(1, Payment::count());
        $this->assertSame(1, LedgerEntry::count());
    }

    public function test_advance_payment_above_outstanding_is_refused_and_nothing_posts(): void
    {
        $c = $this->company('qa2'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        $this->post('/quick-receipt', $this->payload($d, ['amount' => 2500.001]))->assertSessionHasErrors('amount');
        $this->assertSame(0, QuickReceipt::count() + Payment::count() + LedgerEntry::count());
    }

    public function test_method_account_mismatch_and_bad_amounts_are_rejected(): void
    {
        $c = $this->company('qm'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        $this->post('/quick-receipt', $this->payload($d, ['method' => 'transfer']))->assertSessionHasErrors('financial_account_id');
        $this->post('/quick-receipt', $this->payload($d, ['amount' => 0]))->assertSessionHasErrors('amount');
        $this->post('/quick-receipt', $this->payload($d, ['amount' => '10.1234']))->assertSessionHasErrors('amount');
        $this->post('/quick-receipt', $this->payload($d, ['method' => 'transfer', 'financial_account_id' => $d['bank']->id, 'amount' => 100]))->assertSessionHasNoErrors();
        $this->assertSame(1, Payment::count());
    }

    public function test_other_company_records_cannot_be_used_or_printed(): void
    {
        $a = $this->company('qx'); $b = $this->company('qy');
        $da = $this->tenant($a); $db = $this->tenant($b);
        $this->actingAs($this->user($b, 'accountant'));
        $this->post('/quick-receipt', $this->payload($db, ['amount' => 100]))->assertSessionHasNoErrors();
        $foreignReceipt = QuickReceipt::firstOrFail();

        $this->actingAs($this->user($a, 'accountant'));
        $this->post('/quick-receipt', $this->payload($da, ['contact_id' => $db['t']->id]))->assertSessionHasErrors('contact_id');
        $this->post('/quick-receipt', $this->payload($da, ['financial_account_id' => $db['cash']->id]))->assertSessionHasErrors('financial_account_id');
        $this->post('/quick-receipt', $this->payload($da, ['invoice_ids' => [$db['i1']->id]]))->assertSessionHasErrors('invoice_ids.0');
        $this->get('/quick-receipt?contact='.$db['t']->id)->assertNotFound();
        $this->get('/quick-receipt/'.$foreignReceipt->id)->assertNotFound();
        $this->assertSame(1, Payment::count());
    }

    public function test_only_finance_roles_can_use_quick_receipt(): void
    {
        $c = $this->company('qp'); $d = $this->tenant($c);
        foreach (['agent', 'viewer'] as $role) {
            $this->actingAs($this->user($c, $role));
            $this->get('/quick-receipt')->assertForbidden();
            $this->post('/quick-receipt', $this->payload($d))->assertForbidden();
            $this->getJson('/quick-receipt/search?q=a')->assertForbidden();
        }
        $this->assertSame(0, Payment::count());
    }

    public function test_property_scoped_accountant_only_sees_granted_tenants(): void
    {
        $c = $this->company('qg'); $d = $this->tenant($c);
        $other = $this->tenant($c, 'سارة المحمد', 'Z-1', 'L-Z');
        $acc = $this->user($c, 'accountant', ['scope_properties' => true]);
        PropertyAccessGrant::create(['company_id' => $c->id, 'user_id' => $acc->id, 'property_id' => $d['p']->id, 'can_view_property' => true]);
        $this->actingAs($acc);
        $this->getJson('/quick-receipt/search?q=L-Z')->assertOk()->assertJsonCount(0, 'results');
        $this->get('/quick-receipt?contact='.$other['t']->id)->assertNotFound();
        $this->post('/quick-receipt', $this->payload($other, ['amount' => 10]))->assertNotFound();
        $this->get('/quick-receipt?contact='.$d['t']->id)->assertOk();
    }

    public function test_print_and_reprint_are_read_only_and_today_log_lists_payment(): void
    {
        $c = $this->company('qprint'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        $this->post('/quick-receipt', $this->payload($d, ['amount' => 1000]));
        $r = QuickReceipt::firstOrFail();
        $before = [Payment::count(), LedgerEntry::count(), QuickReceipt::count()];
        $this->get('/quick-receipt/'.$r->id)->assertOk()->assertSee('سند قبض')->assertSee($r->number)->assertSee('أحمد السالم')->assertSee('INV-qprint-1');
        $this->get('/quick-receipt/'.$r->id)->assertOk();
        $this->assertSame($before, [Payment::count(), LedgerEntry::count(), QuickReceipt::count()]);
        $this->get('/quick-receipt')->assertOk()->assertSee('تحصيلات اليوم')->assertSee($r->number);
        $pdf = $this->get('/quick-receipt/'.$r->id.'?pdf=1')->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdf->headers->get('content-type'));
        $this->assertSame($before, [Payment::count(), LedgerEntry::count(), QuickReceipt::count()]);
    }

    public function test_invoice_page_payment_still_works_through_shared_poster(): void
    {
        $c = $this->company('qinv'); $d = $this->tenant($c);
        $this->actingAs($this->user($c, 'accountant'));
        $this->post('/invoices/'.$d['i1']->id.'/payments', ['amount' => 400, 'paid_on' => today()->toDateString(), 'method' => 'cash',
            'financial_account_id' => $d['cash']->id])->assertSessionHasNoErrors();
        $this->assertSame('partially_paid', $d['i1']->fresh()->status);
        $this->assertSame(1, LedgerEntry::where('source_payment_id', Payment::first()->id)->count());
        $this->assertNull(Payment::first()->quick_receipt_id);
        $this->post('/invoices/'.$d['i1']->id.'/payments', ['amount' => 601, 'paid_on' => today()->toDateString(), 'method' => 'cash',
            'financial_account_id' => $d['cash']->id])->assertSessionHasErrors('amount');
    }
}
