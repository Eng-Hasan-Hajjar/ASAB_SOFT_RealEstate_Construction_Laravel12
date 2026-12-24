<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, LedgerEntry, Lease, Payment, Property, PropertyAccessGrant, QuickReceipt, Unit, User, Voucher};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class FinalDeliveryVouchersTest extends TestCase
{
    use RefreshDatabase;

    private array $uploadedLogoPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->uploadedLogoPaths as $path) {
            if (is_file($path) && str_contains($path, 'company-logos')) @unlink($path);
        }
        parent::tearDown();
    }

    private function company(string $name, string $slug): Company
    {
        return Company::create(['name' => $name, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function user(Company $c, string $role, array $over = []): User
    {
        return User::create(array_merge(['company_id' => $c->id, 'name' => $role.' '.$c->slug, 'email' => $role.'.'.$c->slug.uniqid().'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true], $over));
    }

    private function fixtures(Company $c, string $tag): array
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار '.$tag, 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => 'U-'.$tag, 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 2000]);
        $t = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر '.$tag, 'type' => 'tenant', 'phone' => '+966551234567']);
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => 'C-'.$tag,
            'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 2000, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $inv = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'INV-'.$tag,
            'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 2000, 'status' => 'unpaid']);
        $cash = FinancialAccount::create(['company_id' => $c->id, 'name' => 'صندوق '.$tag, 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        return compact('p', 'u', 't', 'l', 'inv', 'cash');
    }

    private function directVoucher(User $u, array $over = []): Voucher
    {
        $this->actingAs($u)->post('/vouchers/receipt', array_merge([
            'idempotency_key' => 'k-'.uniqid(), 'kind' => 'commission', 'party_name' => 'طرف السعي',
            'financial_account_id' => FinancialAccount::where('company_id', $u->company_id)->where('type', 'cash')->firstOrFail()->id,
            'method' => 'cash', 'amount' => 500, 'voucher_date' => today()->toDateString(), 'description' => 'قبض سعي تجربة',
        ], $over))->assertSessionHasNoErrors();
        return Voucher::latest('id')->firstOrFail();
    }

    public function test_company_logo_on_vouchers_and_reports_and_private_delivery(): void
    {
        $c = $this->company('شركة الأفق للعقارات', 'logo-a');
        $d = $this->fixtures($c, 'logo');
        $admin = $this->user($c, 'company_admin');
        $accountant = $this->user($c, 'accountant');

        $this->actingAs($admin)->put('/settings/company', [
            'name' => 'شركة الأفق للعقارات',
            'logo' => UploadedFile::fake()->image('logo.png', 220, 80),
        ])->assertSessionHasNoErrors();

        $fresh = $c->fresh();
        $this->assertNotNull($fresh->documentLogoPath());
        $this->uploadedLogoPaths[] = $fresh->documentLogoPath();
        $this->assertStringNotContainsString(public_path(), $fresh->documentLogoPath());
        $this->assertStringStartsWith('data:image/png;base64,', (string) $fresh->documentLogoDataUri());

        $this->actingAs($accountant)->get('/settings/logo')->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $v = $this->directVoucher($accountant);
        $html = $this->get('/vouchers/'.$v->id)->assertOk()->getContent();
        $this->assertStringContainsString(route('settings.logo'), $html);
        $this->assertStringContainsString('https://wa.me/?text=', $html);
        $this->assertStringContainsString('mailto:?subject=', $html);
        $this->assertStringContainsString('data-doc-share', $html);
        $this->assertStringContainsString('هذا المستند صادر إلكترونياً عن شركة الأفق للعقارات', $html);
        $this->assertStringNotContainsString('storage/company-logos', $html);
        $this->assertStringContainsString('no-store', $this->get('/vouchers/'.$v->id)->headers->get('Cache-Control'));

        $pdf = $this->get('/vouchers/'.$v->id.'?pdf=1')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('attachment', $pdf->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', $pdf->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $pdf->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('wa.me', $pdf->getContent());

        $this->get('/reports')->assertOk()->assertSee('طباعة التقرير')->assertSee(route('settings.logo'), false);
    }

    public function test_quick_receipt_tenant_selection_lease_filter_and_external_ref(): void
    {
        $c = $this->company('شركة القبض السريع', 'qr');
        $d = $this->fixtures($c, 'qr1');
        // Second lease on another unit for the same tenant.
        $u2 = Unit::create(['company_id' => $c->id, 'property_id' => $d['p']->id, 'code' => 'U-SECOND', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1500]);
        $l2 = Lease::create(['company_id' => $c->id, 'unit_id' => $u2->id, 'contact_id' => $d['t']->id, 'contract_number' => 'C-SECOND',
            'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 1500, 'billing_cycle' => 'monthly', 'status' => 'active']);
        Invoice::create(['company_id' => $c->id, 'lease_id' => $l2->id, 'contact_id' => $d['t']->id, 'number' => 'INV-SECOND-LEASE',
            'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 1500, 'status' => 'unpaid']);

        $acc = $this->user($c, 'accountant');
        $this->actingAs($acc);

        // Phone matching across formats (05... vs +9665..., Arabic-Indic digits too) and initial dropdown list.
        $found = $this->getJson('/quick-receipt/search?q='.urlencode('0551234567'))->assertOk()->json('results');
        $this->assertContains($d['t']->id, array_column($found, 'id'));
        $foundAr = $this->getJson('/quick-receipt/search?q='.urlencode('٠٥٥١٢٣٤٥٦٧'))->assertOk()->json('results');
        $this->assertContains($d['t']->id, array_column($foundAr, 'id'));
        $initial = $this->getJson('/quick-receipt/search?q=')->assertOk()->json('results');
        $this->assertContains($d['t']->id, array_column($initial, 'id'));

        // Lease filter narrows open invoices to the chosen lease and rejects unrelated lease ids.
        $this->get('/quick-receipt?contact='.$d['t']->id.'&lease_id='.$d['l']->id)->assertOk()
            ->assertSee('INV-qr1')->assertDontSee('INV-SECOND-LEASE');
        $otherT = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر آخر', 'type' => 'tenant']);
        $this->get('/quick-receipt?contact='.$otherT->id.'&lease_id='.$d['l']->id)->assertNotFound();

        // Store quick receipt with external reference; automatic QR number preserved and accounting posted once.
        $this->post('/quick-receipt', [
            'idempotency_key' => 'qr-ext-1', 'contact_id' => $d['t']->id, 'lease_id' => $d['l']->id,
            'invoice_ids' => [$d['inv']->id], 'amount' => 1200, 'paid_on' => today()->toDateString(),
            'method' => 'cash', 'financial_account_id' => $d['cash']->id, 'external_ref' => 'TEN-EXT-88',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $r = QuickReceipt::where('company_id', $c->id)->firstOrFail();
        $this->assertSame('TEN-EXT-88', $r->external_ref);
        $this->assertStringStartsWith('QR-', $r->number);
        $this->assertEquals(1200, (float) $r->fresh()->payments()->sum('amount'));
        $this->get('/quick-receipt/'.$r->id)->assertOk()
            ->assertSee($r->number)->assertSee('TEN-EXT-88')->assertSee('الرقم المرجعي الخارجي')
            ->assertSee('https://wa.me/?text=', false)->assertSee('mailto:?subject=', false);
        $this->get('/quick-receipt/'.$r->id.'?pdf=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_prefill_null_keys_and_automatic_voucher_numbering(): void
    {
        $c = $this->company('شركة الترقيم', 'num');
        $d = $this->fixtures($c, 'num');
        $acc = $this->user($c, 'accountant');
        $this->actingAs($acc);

        // Empty query keys (converted to null) must not block lease prefill.
        $this->get('/vouchers/receipt/create?lease_id='.$d['l']->id.'&unit_id=&party_name=')
            ->assertOk()->assertSee('value="'.$d['t']->name.'"', false);

        $v1 = $this->directVoucher($acc, ['external_ref' => 'EXT-100']);
        $v2 = $this->directVoucher($acc, ['external_ref' => null]);
        $this->assertSame('RV-000001', $v1->number);
        $this->assertSame('RV-000002', $v2->number);
        $this->assertSame('EXT-100', $v1->external_ref);
        $this->assertNull($v1->fresh()->ledgerEntry->bank_reference);

        $this->get('/vouchers?q=EXT-100')->assertOk()->assertSee($v1->number)->assertSee('EXT-100');

        // Manual payment voucher keeps automatic PV number and displays the paper number as external ref.
        $this->post('/finance/entries', [
            'direction' => 'out', 'category' => 'maintenance', 'amount' => 125, 'posted_on' => today()->toDateString(),
            'financial_account_id' => $d['cash']->id, 'voucher_number' => 'PAPER-77', 'description' => 'إصلاح باب',
        ])->assertSessionHasNoErrors();
        $entry = LedgerEntry::where('company_id', $c->id)->where('voucher_number', 'PAPER-77')->firstOrFail();
        $expectedPv = 'PV-'.$c->id.'-'.str_pad((string) $entry->id, 6, '0', STR_PAD_LEFT);
        $this->get('/documents/vouchers/'.$entry->id)->assertOk()->assertSee($expectedPv)->assertSee('PAPER-77')->assertSee('المبلغ المصروف');
        $this->get('/documents/vouchers/'.$entry->id.'?pdf=1')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_payment_receipt_layout_footer_and_privacy_guards(): void
    {
        $cA = $this->company('شركة أولى', 'pa');
        $d = $this->fixtures($cA, 'pa');
        $adminA = $this->user($cA, 'company_admin');
        $this->actingAs($adminA)->post('/quick-receipt', [
            'idempotency_key' => 'pr-1', 'contact_id' => $d['t']->id, 'amount' => 800, 'paid_on' => today()->toDateString(),
            'method' => 'cash', 'financial_account_id' => $d['cash']->id, 'allocate_oldest' => 1,
        ])->assertSessionHasNoErrors();
        $payment = Payment::where('company_id', $cA->id)->firstOrFail();

        $this->get('/documents/receipts/'.$payment->id)->assertOk()
            ->assertSee('RC-')->assertSee('فقط')->assertSee('لا غير')->assertSee('شركة أولى')
            ->assertSee('https://wa.me/?text=', false)->assertSee('mailto:?subject=', false);

        // Guests cannot fetch vouchers or PDFs.
        $this->post('/logout');
        $v = Voucher::create([
            'company_id' => $cA->id, 'voucher_type' => 'disbursement', 'number' => 'SV-009999', 'idempotency_key' => 'man-1',
            'kind' => 'office', 'treatment' => 'expense', 'status' => 'posted', 'party_name' => 'مورد', 'amount' => 50,
            'voucher_date' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $d['cash']->id, 'description' => 'قرطاسية',
        ]);
        $this->get('/vouchers/'.$v->id.'?pdf=1')->assertRedirect('/login');

        // Another company's admin gets 404 for both HTML and PDF.
        $cB = $this->company('شركة ثانية', 'pb');
        $this->actingAs($this->user($cB, 'company_admin'))->get('/vouchers/'.$v->id)->assertNotFound();
        $this->get('/vouchers/'.$v->id.'?pdf=1')->assertNotFound();
        $this->get('/documents/receipts/'.$payment->id.'?pdf=1')->assertNotFound();

        // Property-scoped accountant cannot read voucher of a non-granted property, even in PDF.
        $p2 = Property::create(['company_id' => $cA->id, 'name' => 'عقار محجوب', 'city' => 'جدة', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $vScoped = Voucher::create([
            'company_id' => $cA->id, 'voucher_type' => 'disbursement', 'number' => 'SV-008888', 'idempotency_key' => 'man-2',
            'kind' => 'maintenance', 'treatment' => 'expense', 'status' => 'posted', 'party_name' => 'فني', 'amount' => 70,
            'property_id' => $p2->id, 'voucher_date' => today()->toDateString(), 'method' => 'cash',
            'financial_account_id' => $d['cash']->id, 'description' => 'صيانة مضخة',
        ]);
        $scoped = $this->user($cA, 'accountant', ['scope_properties' => true]);
        PropertyAccessGrant::create(['company_id' => $cA->id, 'user_id' => $scoped->id, 'property_id' => $d['p']->id, 'can_view_property' => true]);
        $this->actingAs($scoped)->get('/vouchers/'.$vScoped->id.'?pdf=1')->assertNotFound();

        // Viewer/agent role is forbidden from financial vouchers and PDFs.
        $this->actingAs($this->user($cA, 'agent'))->get('/vouchers/'.$v->id)->assertForbidden();
        $this->get('/vouchers/'.$v->id.'?pdf=1')->assertForbidden();
    }

    public function test_login_ux_simplified_without_weakening_authentication(): void
    {
        $this->get('/login')->assertOk()
            ->assertSee('id="pwToggle"', false)->assertSee('name="password"', false)
            ->assertSee('autocomplete="current-password"', false)->assertSee('تسجيل الدخول');

        $u = User::create(['company_id' => null, 'name' => 'مالك المنصة', 'email' => 'owner-login@example.test',
            'password' => 'OnlyForTests.99', 'role' => 'super_admin', 'is_active' => true]);
        $this->post('/login', ['email' => $u->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => $u->email, 'password' => 'OnlyForTests.99'])->assertRedirect('/platform');
        $this->assertAuthenticatedAs($u);
    }
}
