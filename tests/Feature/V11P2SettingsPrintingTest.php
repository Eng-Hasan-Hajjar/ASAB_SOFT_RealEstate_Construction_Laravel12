<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, Contact, FinancialAccount, Invoice, LedgerEntry, Lease, Payment, PaymentMethod, PrintTemplate, Property, QuickReceipt, ReferenceValue, Unit, User};
use App\Support\ArabicAmount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** V11 Phase 2 — F31–F37 settings & definitions, F38–F43 printing, F15 voiding, Audit regression. */
final class V11P2SettingsPrintingTest extends TestCase
{
    use RefreshDatabase;

    private Company $c; private Contact $t; private Invoice $i; private FinancialAccount $cash; private FinancialAccount $bank; private Property $p;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'شركة الإعدادات', 'slug' => 'set-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->p = Property::create(['company_id' => $this->c->id, 'name' => 'برج', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $this->c->id, 'property_id' => $this->p->id, 'code' => 'P-1', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $this->t = Contact::create(['company_id' => $this->c->id, 'name' => 'عبدالله', 'type' => 'tenant', 'phone' => '0559998888']);
        $l = Lease::create(['company_id' => $this->c->id, 'unit_id' => $u->id, 'contact_id' => $this->t->id, 'contract_number' => 'K-1',
            'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 1250, 'status' => 'active']);
        $this->i = Invoice::create(['company_id' => $this->c->id, 'lease_id' => $l->id, 'contact_id' => $this->t->id, 'number' => 'INV-S1',
            'issued_on' => today()->toDateString(), 'due_on' => today()->toDateString(), 'amount' => 1250, 'status' => 'unpaid']);
        $this->cash = FinancialAccount::create(['company_id' => $this->c->id, 'name' => 'صندوق', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        $this->bank = FinancialAccount::create(['company_id' => $this->c->id, 'name' => 'بنك', 'type' => 'bank', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/company-logos/'.$this->c->id.'-*')) ?: [] as $f) @unlink($f);
        parent::tearDown();
    }

    private function as(string $role, ?Company $c = null): User
    {
        $u = User::create(['company_id' => ($c ?? $this->c)->id, 'name' => $role, 'email' => $role.uniqid().'@example.test', 'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
        $this->actingAs($u);
        return $u;
    }

    private function receipt(array $over = []): QuickReceipt
    {
        $this->post('/quick-receipt', array_merge(['idempotency_key' => 'k'.uniqid(), 'contact_id' => $this->t->id, 'amount' => 1250,
            'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $this->cash->id], $over))->assertSessionHasNoErrors();
        return QuickReceipt::latest('id')->firstOrFail();
    }

    public function test_company_identity_is_admin_only_and_shows_on_documents(): void
    {
        $this->as('manager');
        $this->get('/settings')->assertOk()->assertSee('للعرض فقط');
        $this->put('/settings/company', ['name' => 'محاولة'])->assertForbidden();
        $this->as('agent');
        $this->get('/settings')->assertForbidden();
        $this->as('company_admin');
        $this->put('/settings/company', ['name' => 'عصب للعقارات', 'tax_number' => '300123456700003', 'address' => 'الدمام، حي الشاطئ', 'document_footer' => 'شكراً لتعاملكم'])->assertRedirect();
        $this->assertSame('عصب للعقارات', $this->c->fresh()->name);
        $this->put('/settings/company', ['name' => 'x', 'logo' => UploadedFile::fake()->create('logo.svg', 2, 'image/svg+xml')])->assertSessionHasErrors('logo');
        $this->put('/settings/company', ['name' => 'عصب للعقارات', 'logo' => UploadedFile::fake()->image('logo.png', 200, 80)])->assertSessionHasNoErrors();
        $this->get('/settings/logo')->assertOk();
        $r = $this->receipt();
        $this->get('/quick-receipt/'.$r->id)->assertOk()->assertSee('300123456700003')->assertSee('شكراً لتعاملكم')->assertSee(route('settings.logo'), false);
    }

    public function test_custom_payment_method_flows_through_the_shared_poster(): void
    {
        $this->as('manager');
        $this->post('/settings/payment-methods', ['name' => 'شيك', 'account_type' => 'bank'])->assertRedirect();
        $m = PaymentMethod::where('company_id', $this->c->id)->where('name', 'شيك')->firstOrFail();
        $this->get('/quick-receipt?contact='.$this->t->id)->assertOk()->assertSee('شيك');
        // Account type enforced for the new method.
        $this->post('/quick-receipt', ['idempotency_key' => 'k1', 'contact_id' => $this->t->id, 'amount' => 100, 'paid_on' => today()->toDateString(),
            'method' => $m->code, 'financial_account_id' => $this->cash->id])->assertSessionHasErrors('financial_account_id');
        $this->post('/invoices/'.$this->i->id.'/payments', ['amount' => 100, 'paid_on' => today()->toDateString(), 'method' => $m->code, 'financial_account_id' => $this->bank->id])->assertSessionHasNoErrors();
        $this->assertSame($m->code, Payment::first()->method);
        $this->get('/invoices/'.$this->i->id)->assertSee('شيك');
        // Used method cannot be deleted; disabling it blocks new use.
        $this->delete('/settings/payment-methods/'.$m->id)->assertSessionHasErrors('method');
        $this->put('/settings/payment-methods/'.$m->id, ['name' => 'شيك', 'account_type' => 'bank'])->assertRedirect();
        $this->assertFalse($m->fresh()->is_active);
        $this->post('/invoices/'.$this->i->id.'/payments', ['amount' => 100, 'paid_on' => today()->toDateString(), 'method' => $m->code, 'financial_account_id' => $this->bank->id])->assertSessionHasErrors('method');
        // Unknown codes are refused too.
        $this->post('/invoices/'.$this->i->id.'/payments', ['amount' => 100, 'paid_on' => today()->toDateString(), 'method' => 'bitcoin', 'financial_account_id' => $this->bank->id])->assertSessionHasErrors('method');
        $this->assertSame(1, Payment::count());
        // An "any account" method works with cash or bank; unused custom methods can be deleted.
        $this->post('/settings/payment-methods', ['name' => 'محفظة', 'account_type' => 'any']);
        $w = PaymentMethod::where('name', 'محفظة')->first();
        $this->post('/invoices/'.$this->i->id.'/payments', ['amount' => 50, 'paid_on' => today()->toDateString(), 'method' => $w->code, 'financial_account_id' => $this->cash->id])->assertSessionHasNoErrors();
        $this->post('/settings/payment-methods', ['name' => 'غير مستخدمة', 'account_type' => 'any']);
        $this->delete('/settings/payment-methods/'.PaymentMethod::where('name', 'غير مستخدمة')->first()->id)->assertRedirect();
        $this->assertNull(PaymentMethod::where('name', 'غير مستخدمة')->first());
    }

    public function test_methods_and_values_of_another_company_are_unreachable(): void
    {
        $this->as('manager');
        $this->post('/settings/payment-methods', ['name' => 'خاص', 'account_type' => 'any']);
        $this->post('/settings/reference-values', ['list_key' => 'units.type', 'label' => 'دوبلكس']);
        $m = PaymentMethod::where('name', 'خاص')->first(); $v = ReferenceValue::first();
        $other = Company::create(['name' => 'o', 'slug' => 'o-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->as('company_admin', $other);
        $this->put('/settings/payment-methods/'.$m->id, ['name' => 'x', 'account_type' => 'any'])->assertNotFound();
        $this->delete('/settings/reference-values/'.$v->id)->assertNotFound();
        $this->get('/manage/units/create')->assertOk()->assertDontSee('دوبلكس');
    }

    public function test_reference_values_extend_dropdowns_and_server_validation(): void
    {
        $this->as('manager');
        $this->post('/settings/reference-values', ['list_key' => 'units.type', 'label' => 'دوبلكس'])->assertRedirect();
        $this->post('/settings/reference-values', ['list_key' => 'units.type', 'label' => 'شقة'])->assertSessionHasErrors('label');
        $this->post('/settings/reference-values', ['list_key' => 'contacts.type', 'label' => 'x'])->assertSessionHasErrors('list_key');
        $v = ReferenceValue::firstOrFail();
        $this->get('/manage/units/create')->assertOk()->assertSee('دوبلكس');
        $this->post('/manage/units', ['property_id' => $this->p->id, 'code' => 'DX-1', 'type' => $v->code, 'monthly_rent' => 5000, 'status' => 'available'])->assertSessionHasNoErrors();
        $unit = Unit::where('code', 'DX-1')->firstOrFail();
        $this->assertSame($v->code, $unit->type);
        $this->delete('/settings/reference-values/'.$v->id)->assertSessionHasErrors('value');
        $this->put('/settings/reference-values/'.$v->id, ['label' => 'دوبلكس'])->assertRedirect(); // deactivate
        $this->post('/manage/units', ['property_id' => $this->p->id, 'code' => 'DX-2', 'type' => $v->code, 'monthly_rent' => 5000, 'status' => 'available'])->assertSessionHasErrors('type');
        $this->get('/manage/units/'.$unit->id)->assertOk()->assertSee('دوبلكس'); // old record still readable
    }

    public function test_currency_tab_keeps_multi_currency_disabled(): void
    {
        $this->as('company_admin');
        $this->get('/settings?tab=currency')->assertOk()->assertSee('غير مفعّل')->assertSee('لا يمكن تغيير العملة الأساسية بعد وجود فواتير');
    }

    public function test_preprinted_template_prints_only_variable_data_and_is_read_only(): void
    {
        $this->as('manager');
        $fields = [];
        foreach (PrintTemplate::defaultFields() as $k => $f) $fields[$k] = $f;
        $fields['reference']['on'] = false;
        $fields['amount']['x'] = 151.5;
        $this->post('/settings/print-templates', ['name' => 'نموذج المكتب', 'paper_width_mm' => 210, 'paper_height_mm' => 148, 'offset_x_mm' => 2, 'offset_y_mm' => -1.5,
            'font_size_pt' => 12, 'fields' => $fields])->assertRedirect();
        $tpl = PrintTemplate::firstOrFail();
        $this->assertTrue($tpl->is_default);
        $this->get('/settings/print-templates/'.$tpl->id.'/calibrate')->assertOk()->assertSee('size:210mm 148mm', false)->assertSee('المبلغ كتابةً');
        $r = $this->receipt(['reference' => 'SECRET-REF']);
        $before = [Payment::count(), LedgerEntry::count(), QuickReceipt::count()];
        $html = $this->get('/quick-receipt/'.$r->id.'/preprinted')->assertOk()->getContent();
        $this->assertStringContainsString('right:153.5mm;top:58.5mm', $html); // x + offset_x, y + offset_y
        $this->assertStringContainsString('فقط ألف ومائتان وخمسون ريال سعودي لا غير', $html);
        $this->assertStringContainsString($r->number, $html);
        $this->assertStringNotContainsString('SECRET-REF', $html);     // field switched off
        $this->assertStringNotContainsString('doc-sheet', $html);      // no background design
        $this->get('/documents/receipts/'.Payment::first()->id.'/preprinted')->assertOk()->assertSee('INV-S1');
        $this->assertSame($before, [Payment::count(), LedgerEntry::count(), QuickReceipt::count()]);
        $this->as('agent');
        $this->get('/quick-receipt/'.$r->id.'/preprinted')->assertForbidden();
        $this->get('/settings/print-templates/'.$tpl->id)->assertForbidden();
    }

    public function test_void_reverses_receipt_without_deleting_and_balances_net_out(): void
    {
        $this->as('accountant');
        $r = $this->receipt(['amount' => 1000]);
        $this->assertSame('partially_paid', $this->i->fresh()->status);
        $this->post('/quick-receipt/'.$r->id.'/void', ['reason' => 'خطأ في المبلغ'])->assertForbidden();
        $this->as('manager');
        $this->post('/quick-receipt/'.$r->id.'/void', ['reason' => 'x'])->assertSessionHasErrors('reason');
        $this->post('/quick-receipt/'.$r->id.'/void', ['reason' => 'خطأ في المبلغ'])->assertRedirect('/quick-receipt/'.$r->id);
        $r->refresh();
        $this->assertNotNull($r->voided_at);
        $this->assertSame(2, Payment::count());                         // original kept + reversal
        $this->assertEqualsWithDelta(0, (float) Payment::sum('amount'), 0.0001);
        $this->assertSame('unpaid', $this->i->fresh()->status);
        $this->assertEqualsWithDelta(1250, $this->i->fresh()->balance, 0.0001);
        $this->assertSame(1, LedgerEntry::where('direction', 'out')->where('category', 'reversal')->where('financial_account_id', $this->cash->id)->count());
        $this->post('/quick-receipt/'.$r->id.'/void', ['reason' => 'مرة ثانية'])->assertSessionHasErrors('reason');
        $this->assertSame(2, Payment::count());
        $this->get('/quick-receipt/'.$r->id)->assertOk()->assertSee('سند ملغى')->assertSee('خطأ في المبلغ');
        $this->get('/quick-receipt/'.$r->id.'/preprinted')->assertOk()->assertSee('ملغى');
        // The tenant can now be receipted again for the full amount.
        $this->receipt(['amount' => 1250]);
        $this->assertSame('paid', $this->i->fresh()->status);
        $this->assertDatabaseHas('activity_logs', ['action' => 'voided', 'entity_type' => 'quick_receipts', 'entity_id' => $r->id]);
    }

    public function test_finance_entry_no_longer_crashes_after_commit(): void
    {
        $this->as('accountant');
        $this->post('/finance/entries', ['financial_account_id' => $this->cash->id, 'direction' => 'out', 'category' => 'maintenance',
            'amount' => 75, 'posted_on' => today()->toDateString(), 'description' => 'قطع غيار'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, LedgerEntry::count());
        $this->assertSame(1, ActivityLog::where('entity_type', 'ledger_entries')->whereNull('entity_id')->count());
    }

    public function test_arabic_amount_in_words(): void
    {
        $this->assertSame('فقط ألف ومائتان وخمسون ريال سعودي لا غير', ArabicAmount::money(1250));
        $this->assertSame('فقط ثلاثة آلاف وخمسمائة ريال سعودي لا غير', ArabicAmount::money(3500));
        $this->assertSame('فقط أحد عشر ألف ريال سعودي لا غير', ArabicAmount::money(11000));
        $this->assertSame('فقط مائة وخمسون ألفاً ومائتان وخمسون ريال سعودي لا غير', ArabicAmount::money(150250));
        $this->assertSame('فقط واحد دينار بحريني وخمسمائة فلس لا غير', ArabicAmount::money(1.5, 'BHD'));
        $this->assertSame('فقط اثنا عشر ألفاً وثلاثمائة وخمسة وأربعون ريال سعودي وسبعة وستون هللة لا غير', ArabicAmount::money(12345.67));
    }
}
