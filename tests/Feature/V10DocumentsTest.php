<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Invoice, Lease, Payment, Property, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V10-F03 — Documents & professional reporting (receipts, statements, reports, Arabic PDF).
 */
final class V10DocumentsTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $slug, string $role = 'company_admin'): Company
    {
        $c = Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم '.$slug, 'email' => $slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]));
        return $c;
    }

    /** @return array{0:Property,1:Unit,2:Contact,3:Lease,4:Invoice,5:Payment} */
    private function paidInvoice(Company $c): array
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار المستندات', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => '101', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $contact = Contact::create(['company_id' => $c->id, 'name' => 'أبو فهد', 'type' => 'tenant']);
        $lease = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $contact->id,
            'contract_number' => 'L-DOC-1', 'starts_on' => today()->subMonths(2)->toDateString(),
            'ends_on' => today()->addMonths(10)->toDateString(), 'rent_amount' => 12000, 'status' => 'active']);
        $invoice = Invoice::create(['company_id' => $c->id, 'lease_id' => $lease->id, 'contact_id' => $contact->id,
            'number' => 'INV-DOC-1', 'issued_on' => today()->subDays(15)->toDateString(),
            'due_on' => today()->addDays(15)->toDateString(), 'amount' => 1000, 'status' => 'partial']);
        $payment = Payment::create(['company_id' => $c->id, 'invoice_id' => $invoice->id, 'amount' => 400,
            'paid_on' => today()->toDateString(), 'method' => 'transfer', 'reference' => 'TRX-55']);
        return [$p, $u, $contact, $lease, $invoice, $payment];
    }

    public function test_receipt_renders_arabic_html_with_deterministic_number(): void
    {
        $c = $this->workspace('doc-a', 'accountant');
        [$p, $u, $contact, $lease, $invoice, $payment] = $this->paidInvoice($c);

        $expected = 'RC-'.$c->id.'-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT);
        $this->get('/documents/receipts/'.$payment->id)
            ->assertOk()
            ->assertSee('سند قبض')
            ->assertSee($expected)
            ->assertSee('أبو فهد')
            ->assertSee('عقار المستندات');
    }

    public function test_reprinting_never_creates_payments_or_postings(): void
    {
        $c = $this->workspace('doc-b', 'accountant');
        [$p, $u, $contact, $lease, $invoice, $payment] = $this->paidInvoice($c);

        $before = [Payment::count(), \App\Models\LedgerEntry::count(), \App\Models\ActivityLog::count()];
        $this->get('/documents/receipts/'.$payment->id)->assertOk();
        $this->get('/documents/receipts/'.$payment->id.'?pdf=1')->assertOk();
        $this->get('/documents/invoices/'.$invoice->id)->assertOk();
        $this->get('/documents/statements/'.$contact->id)->assertOk();
        $after = [Payment::count(), \App\Models\LedgerEntry::count(), \App\Models\ActivityLog::count()];
        $this->assertSame($before, $after); // idempotent: documents are read-only projections
    }

    public function test_pdf_download_is_a_real_pdf(): void
    {
        $c = $this->workspace('doc-c', 'accountant');
        [$p, $u, $contact, $lease, $invoice, $payment] = $this->paidInvoice($c);

        $response = $this->get('/documents/receipts/'.$payment->id.'?pdf=1');
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));
        $this->assertStringStartsWith('%PDF', $response->getContent()); // mPDF + Amiri shaped Arabic
    }

    public function test_financial_documents_are_role_gated(): void
    {
        $c = $this->workspace('doc-d', 'viewer');
        [$p, $u, $contact, $lease, $invoice, $payment] = $this->paidInvoice($c);

        $this->get('/documents/receipts/'.$payment->id)->assertForbidden();
        $this->get('/documents/statements/'.$contact->id)->assertForbidden();
        $this->get('/documents/invoices/'.$invoice->id)->assertForbidden();
        $this->get('/documents/leases/'.$lease->id)->assertForbidden();
        // …while operational reports stay available to company roles.
        $this->get('/documents/units/'.$u->id)->assertOk()->assertSee('تقرير وحدة عقارية');
        $this->get('/documents/properties/'.$p->id)->assertOk()->assertSee('تقرير عقار');
    }

    public function test_documents_of_other_companies_are_plain_404(): void
    {
        $a = $this->workspace('doc-e', 'accountant');
        [$p, $u, $contact, $lease, $invoice, $payment] = $this->paidInvoice($a);

        $b = Company::create(['name' => 'شركة أخرى', 'slug' => 'doc-f', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        [$pb, $ub, $contactB, $leaseB, $invoiceB, $paymentB] = $this->paidInvoice($b);

        $this->get('/documents/receipts/'.$paymentB->id)->assertNotFound();
        $this->get('/documents/statements/'.$contactB->id)->assertNotFound();
        $this->get('/documents/units/'.$ub->id)->assertNotFound();
        $this->get('/documents/properties/'.$pb->id)->assertNotFound();
    }

    public function test_statement_shows_period_totals(): void
    {
        $c = $this->workspace('doc-g', 'accountant');
        [$p, $u, $contact] = $this->paidInvoice($c);

        $this->get('/documents/statements/'.$contact->id)
            ->assertOk()
            ->assertSee('كشف حساب مستأجر')
            ->assertSee('INV-DOC-1')
            ->assertSee('الرصيد المستحق');
    }

    public function test_unit_report_lists_current_tenant(): void
    {
        $c = $this->workspace('doc-h');
        [$p, $u, $contact, $lease] = $this->paidInvoice($c);

        $this->get('/documents/units/'.$u->id)
            ->assertOk()
            ->assertSee('أبو فهد')
            ->assertSee('L-DOC-1')
            ->assertSee('مؤجرة');
    }
}
