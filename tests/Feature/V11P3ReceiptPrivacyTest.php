<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, Lease, Payment, Property, PropertyAccessGrant, QuickReceipt, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V11 Phase 3 — §2B: a property-scoped employee cannot read a receipt (or invoice/lease/statement/PDF/
 * pre-printed copy) that touches another property, even when the same tenant also rents on a granted one.
 */
final class V11P3ReceiptPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private Company $c; private Property $pa; private Property $pb; private Contact $t; private Invoice $ia; private Invoice $ib; private Lease $lb; private FinancialAccount $cash;
    private User $admin; private User $scoped;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'شركة', 'slug' => 'priv-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->admin = User::create(['company_id' => $this->c->id, 'name' => 'admin', 'email' => 'admin@example.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]);
        $this->scoped = User::create(['company_id' => $this->c->id, 'name' => 'scoped', 'email' => 'scoped@example.test', 'password' => 'OnlyForTests.99', 'role' => 'accountant', 'is_active' => true, 'scope_properties' => true]);
        $this->t = Contact::create(['company_id' => $this->c->id, 'name' => 'مستأجر مشترك', 'type' => 'tenant', 'phone' => '0551231231']);
        [$this->pa, , , $this->ia] = $this->rent('عقار مسموح', 'A1', 'LA', 'IA');
        [$this->pb, , $this->lb, $this->ib] = $this->rent('عقار محجوب', 'B1', 'LB', 'IB');
        PropertyAccessGrant::create(['company_id' => $this->c->id, 'user_id' => $this->scoped->id, 'property_id' => $this->pa->id, 'can_view_property' => true]);
        $this->cash = FinancialAccount::create(['company_id' => $this->c->id, 'name' => 'ص', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
    }

    private function rent(string $prop, string $code, string $contract, string $inv): array
    {
        $p = Property::create(['company_id' => $this->c->id, 'name' => $prop, 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $this->c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $l = Lease::create(['company_id' => $this->c->id, 'unit_id' => $u->id, 'contact_id' => $this->t->id, 'contract_number' => $contract,
            'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 1000, 'status' => 'active']);
        $i = Invoice::create(['company_id' => $this->c->id, 'lease_id' => $l->id, 'contact_id' => $this->t->id, 'number' => $inv,
            'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 1000, 'status' => 'unpaid']);
        return [$p, $u, $l, $i];
    }

    private function receiptBy(User $u, array $invoiceIds): QuickReceipt
    {
        $this->actingAs($u)->post('/quick-receipt', ['idempotency_key' => 'k'.uniqid(), 'contact_id' => $this->t->id, 'amount' => 1000 * count($invoiceIds),
            'invoice_ids' => $invoiceIds, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        return QuickReceipt::latest('id')->firstOrFail();
    }

    public function test_receipt_touching_a_hidden_property_is_404_on_every_route(): void
    {
        $mixed = $this->receiptBy($this->admin, [$this->ia->id, $this->ib->id]); // admin collects both
        $onlyB = QuickReceipt::latest('id')->first();
        $this->actingAs($this->scoped);
        foreach (['', '?pdf=1', '/preprinted'] as $suffix) $this->get('/quick-receipt/'.$mixed->id.$suffix)->assertNotFound();
        $this->post('/quick-receipt/'.$mixed->id.'/void', ['reason' => 'محاولة إلغاء'])->assertForbidden(); // accountant cannot void at all
        $payB = Payment::where('invoice_id', $this->ib->id)->firstOrFail();
        $this->get('/documents/receipts/'.$payB->id)->assertNotFound();
        $this->get('/documents/receipts/'.$payB->id.'/preprinted')->assertNotFound();
        $this->get('/documents/invoices/'.$this->ib->id)->assertNotFound();
        $this->get('/documents/leases/'.$this->lb->id)->assertNotFound();
        $this->get('/invoices/'.$this->ib->id)->assertNotFound();
        $this->post('/invoices/'.$this->ib->id.'/payments', ['amount' => 1, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $this->cash->id])->assertNotFound();
        $this->get('/leases/'.$this->lb->id)->assertNotFound();
        $this->get('/invoices')->assertOk()->assertSee('IA')->assertDontSee('>IB<', false);
        $this->get('/leases')->assertOk()->assertSee('LA')->assertDontSee('LB');
        // Today's log does not reveal the hidden property's payment.
        $this->get('/quick-receipt')->assertOk()->assertDontSee('IB');
        // Statement shows only granted lines.
        $this->get('/documents/statements/'.$this->t->id)->assertOk()->assertSee('IA')->assertDontSee('IB');
    }

    public function test_receipt_limited_to_granted_property_stays_visible(): void
    {
        $r = $this->receiptBy($this->scoped, [$this->ia->id]);
        $this->actingAs($this->scoped);
        $this->get('/quick-receipt/'.$r->id)->assertOk()->assertSee($r->number)->assertSee('IA');
        $this->get('/quick-receipt/'.$r->id.'/preprinted')->assertOk();
        $this->get('/documents/receipts/'.Payment::firstOrFail()->id)->assertOk();
        // The admin (unrestricted) still sees everything.
        $this->actingAs($this->admin)->get('/quick-receipt/'.$r->id)->assertOk();
        $this->get('/documents/invoices/'.$this->ib->id)->assertOk();
    }

    public function test_scoped_user_cannot_pay_hidden_invoices_through_quick_receipt(): void
    {
        $this->actingAs($this->scoped)->post('/quick-receipt', ['idempotency_key' => 'kx', 'contact_id' => $this->t->id, 'amount' => 1000,
            'invoice_ids' => [$this->ib->id], 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $this->cash->id])
            ->assertSessionHasErrors('invoice_ids');
        $this->assertSame(0, Payment::count());
    }
}
