<?php

namespace Tests\Feature;

use App\Models\{Contact, FinancialAccount, Invoice, Lease, LeaseInstallment, LedgerEntry, Payment, Property, QuickReceipt, SecurityDeposit, Unit, User, Voucher};
use App\Services\HandoverService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class V24QuickReceiptAndTerminologyTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $c = \App\Models\Company::create(['name' => 'شركة V24 للاختبار', 'slug' => 'v24-'.uniqid(), 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $admin = User::create(['company_id' => $c->id, 'name' => 'مدير V24', 'email' => 'a'.uniqid().'@t.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]);
        $acc = User::create(['company_id' => $c->id, 'name' => 'محاسب V24', 'email' => 'ac'.uniqid().'@t.test', 'password' => 'OnlyForTests.99', 'role' => 'accountant', 'is_active' => true]);
        $p = Property::create(['company_id' => $c->id, 'name' => 'عمارة الاختبار V24', 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => '101', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 3000]);
        $tenant = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر الدفع V24', 'phone' => '0551112233', 'type' => 'tenant']);
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $tenant->id, 'contract_number' => 'C-V24-101',
            'starts_on' => today()->subMonths(2)->toDateString(), 'ends_on' => today()->addMonths(10)->toDateString(), 'rent_amount' => 3000, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $inv = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $tenant->id, 'number' => 'DUE-V24-1',
            'issued_on' => today()->subDays(10)->toDateString(), 'due_on' => today()->addDays(20)->toDateString(), 'amount' => 3000, 'status' => 'unpaid',
            'period_start' => today()->subDays(10)->toDateString(), 'period_end' => today()->addDays(20)->toDateString()]);
        LeaseInstallment::create(['company_id' => $c->id, 'lease_id' => $l->id, 'invoice_id' => $inv->id, 'sequence' => 1,
            'due_on' => (string) $inv->due_on, 'period_start' => $inv->period_start, 'period_end' => $inv->period_end, 'amount' => 3000, 'status' => 'invoiced']);
        $cash = FinancialAccount::create(['company_id' => $c->id, 'name' => 'الصندوق الرئيسي', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        return [$c, $admin, $acc, $p, $u, $tenant, $l, $inv, $cash];
    }

    public function test_unified_form_opens_directly_with_all_fields_and_no_invoice_wording(): void
    {
        [$c, $admin] = $this->fixture();
        $this->actingAs($admin)->get('/quick-receipt')->assertOk()
            ->assertSee('action="'.route('quick-receipt.store').'"', false)
            ->assertSee('name="contact_id"', false)->assertSee('name="party_name"', false)
            ->assertSee('name="property_id"', false)->assertSee('name="unit_id"', false)
            ->assertSee('name="lease_id"', false)->assertSee('name="amount"', false)
            ->assertSee('name="paid_on"', false)->assertSee('name="coverage_from"', false)->assertSee('name="coverage_to"', false)
            ->assertSee('name="method"', false)->assertSee('name="financial_account_id"', false)
            ->assertSee('name="notes"', false)->assertSee('name="external_ref"', false)->assertSee('name="kind"', false)
            ->assertSee('value="save"', false)->assertSee('value="save_print"', false)
            ->assertSee('name="idempotency_key"', false)
            ->assertDontSee('فاتورة')->assertDontSee('الفواتير');
    }

    public function test_rent_save_save_print_idempotency_and_pdf(): void
    {
        [$c, $admin, $acc, $p, $u, $tenant, $l, $inv, $cash] = $this->fixture();
        $this->actingAs($acc);

        $payload = [
            'receipt_mode' => 'rent', 'form_action' => 'save', 'idempotency_key' => 'v24-rent-1',
            'contact_id' => $tenant->id, 'lease_id' => $l->id, 'invoice_ids' => [$inv->id],
            'amount' => 1000, 'paid_on' => today()->toDateString(), 'coverage_from' => today()->subDay()->toDateString(), 'coverage_to' => today()->addDays(29)->toDateString(),
            'method' => 'cash', 'financial_account_id' => $cash->id, 'external_ref' => 'EXT-V24-1', 'notes' => 'قبض جزء من إيجار ديسمبر',
        ];
        $r1 = $this->post('/quick-receipt', $payload)->assertSessionHasNoErrors();
        $qr = QuickReceipt::where('company_id', $c->id)->firstOrFail();
        $r1->assertRedirect('/quick-receipt/'.$qr->id);
        $this->assertSame(today()->subDay()->toDateString(), $qr->coverage_from?->format('Y-m-d'));

        $paymentsBefore = Payment::count(); $ledgerBefore = LedgerEntry::count();
        $this->post('/quick-receipt', $payload)->assertRedirect('/quick-receipt/'.$qr->id);
        $this->assertSame(1, QuickReceipt::count());
        $this->assertSame($paymentsBefore, Payment::count());
        $this->assertSame($ledgerBefore, LedgerEntry::count());

        $this->get('/quick-receipt/'.$qr->id)->assertOk()->assertSee('سند قبض')->assertSee('فترة تغطية الإيجار (اختياري)')->assertDontSee('window.print();');
        $this->get('/quick-receipt/'.$qr->id.'?print=1')->assertOk()->assertSee('window.print();');
        $pdf = $this->get('/quick-receipt/'.$qr->id.'?pdf=1')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $beforeSavePrint = [Payment::count(), LedgerEntry::count(), QuickReceipt::count()];
        $this->post('/quick-receipt', array_merge($payload, ['idempotency_key' => 'v24-rent-print-2', 'form_action' => 'save_print', 'amount' => 500]))
            ->assertSessionHasNoErrors()->assertRedirect('/quick-receipt/'.QuickReceipt::latest('id')->firstOrFail()->id.'?print=1');
        $this->assertSame($beforeSavePrint[0] + 1, Payment::count(), 'Second receipt posts its payment once');
        $this->get('/quick-receipt/'.QuickReceipt::latest('id')->firstOrFail()->id.'?print=1')->assertSee('window.print();');
    }

    public function test_independent_receipt_posts_voucher_once_and_respects_handover_and_unallocated(): void
    {
        [$c, $admin, $acc, $p, $u, $tenant, $l, $inv, $cash] = $this->fixture();
        $this->actingAs($acc);

        $payload = [
            'receipt_mode' => 'independent', 'form_action' => 'save_print', 'idempotency_key' => 'v24-ind-1',
            'kind' => 'service_fee', 'contact_id' => $tenant->id, 'party_name' => '', 'property_id' => $p->id, 'unit_id' => $u->id,
            'amount' => 250, 'paid_on' => today()->toDateString(), 'coverage_from' => '2026-12-01', 'coverage_to' => '2026-12-31',
            'method' => 'cash', 'financial_account_id' => $cash->id, 'notes' => 'رسوم خدمة اختبارية مستقلة', 'external_ref' => 'IND-REF-9',
        ];
        $lc = LedgerEntry::count();
        $res = $this->post('/quick-receipt', $payload)->assertSessionHasNoErrors();
        $v = Voucher::where('company_id', $c->id)->where('voucher_type', 'receipt')->firstOrFail();
        $res->assertRedirect('/vouchers/'.$v->id.'?print=1');
        $this->assertSame(1, LedgerEntry::where('company_id', $c->id)->count(), 'Only one ledger entry added for this voucher');

        $this->post('/quick-receipt', $payload)->assertSessionHasNoErrors();
        $this->assertSame(1, Voucher::where('company_id', $c->id)->count());
        $this->get('/vouchers/'.$v->id)->assertOk()->assertSee('سند قبض')->assertSee('IND-REF-9')->assertSee('2026-12-01')->assertDontSee('فاتورة');
        $this->get('/vouchers/'.$v->id.'?print=1')->assertOk()->assertSee('window.print();');

        // Independent receipt appears separately in unit statement, never mixed into allocated rent paid totals.
        $this->get('/units-workspace/'.$u->id.'?tab=statement')->assertOk()
            ->assertSee($v->number)->assertDontSee('فاتورة')->assertDontSee('الفاتورة');
        $csv = $this->get('/units-workspace/'.$u->id.'?tab=statement&export=csv')->assertOk();
        $this->assertStringNotContainsString('فاتورة', $csv->streamedContent());

        // Handover: printed PDF does not confirm handover, and voucher never enters two batches.
        $b1 = HandoverService::createBatch($c->id, [$v->id], today()->toDateString(), 'دفعة أولى', $acc);
        $batchCount = \App\Models\FinancialHandoverBatch::count();
        try { HandoverService::createBatch($c->id, [$v->id], today()->toDateString(), null, $acc); } catch (\Throwable) {}
        $this->assertSame($batchCount, \App\Models\FinancialHandoverBatch::count());
        $this->assertSame('prepared', $b1->fresh()->status);

        // Deposit kind through the same unified endpoint opens exactly one deposit record idempotently.
        $depPayload = array_merge($payload, ['kind' => 'security_deposit', 'idempotency_key' => 'v24-dep-1', 'amount' => 1000]);
        $this->post('/quick-receipt', $depPayload)->assertSessionHasNoErrors();
        $this->post('/quick-receipt', $depPayload)->assertSessionHasNoErrors();
        $this->assertSame(1, SecurityDeposit::where('company_id', $c->id)->count());
    }

    public function test_security_dates_terminology_and_roles_matrix(): void
    {
        [$c, $admin, $acc, $p, $u, $tenant, $l, $inv, $cash] = $this->fixture();
        $agent = User::create(['company_id' => $c->id, 'name' => 'مساعد', 'email' => 'ag'.uniqid().'@t.test', 'password' => 'OnlyForTests.99', 'role' => 'agent', 'is_active' => true]);
        $this->actingAs($agent)->get('/quick-receipt')->assertForbidden();

        $otherCompany = \App\Models\Company::create(['name' => 'أخرى', 'slug' => 'x-'.uniqid(), 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $foreignContact = Contact::create(['company_id' => $otherCompany->id, 'name' => 'خارجي', 'type' => 'tenant']);

        $this->actingAs($admin)->get('/quick-receipt?contact='.$foreignContact->id)->assertNotFound();
        $this->post('/quick-receipt', [
            'receipt_mode' => 'rent', 'idempotency_key' => 'bad-x', 'contact_id' => $foreignContact->id,
            'amount' => 10, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $cash->id,
        ])->assertSessionHasErrors('contact_id');

        // Reversed coverage period rejected and nothing posts.
        $this->post('/quick-receipt', [
            'receipt_mode' => 'rent', 'idempotency_key' => 'bad-dates', 'contact_id' => $tenant->id,
            'amount' => 10, 'paid_on' => today()->toDateString(), 'coverage_from' => '2026-12-20', 'coverage_to' => '2026-12-01',
            'method' => 'cash', 'financial_account_id' => $cash->id,
        ])->assertSessionHasErrors('coverage_to');
        $this->assertSame(0, QuickReceipt::count());

        $this->actingAs($admin)->get('/invoices')->assertOk()->assertDontSee('فاتورة')->assertSee('المستحقات الإيجارية');
        $this->actingAs($admin)->get('/invoices/'.$inv->id)->assertOk()->assertDontSee('فاتورة')->assertSee('استحقاق');
        $this->actingAs($admin)->get('/invoices/create')->assertOk()->assertDontSee('فاتورة')->assertSee('مطالبة مالية');
        $this->get('/documents/invoices/'.$inv->id)->assertOk()->assertSee('مطالبة مالية')->assertDontSee('فاتورة');
        $this->actingAs($admin)->get('/dashboard')->assertOk()->assertSee('المستحقات الإيجارية')->assertSee('سند قبض سريع');
    }
}
