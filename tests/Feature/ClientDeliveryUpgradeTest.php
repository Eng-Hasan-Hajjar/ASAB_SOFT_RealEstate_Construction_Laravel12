<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, Lease, LeaseContractSnapshot, LeaseInstallment, LedgerEntry, MaintenanceCostLine, MaintenanceTicket, Payment, Property, PropertyAccessGrant, QuickReceipt, Unit, User, Voucher, Worker, FinancialHandoverItem, FinancialHandoverBatch};
use App\Services\{HandoverService, InvoicePaymentPoster, UnitRentStatement, VoucherPoster};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

final class ClientDeliveryUpgradeTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $name = 'شركة الاختبار', string $slug = 'c-test'): Company
    {
        return Company::create(['name' => $name, 'slug' => $slug.uniqid(), 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function user(Company $c, string $role, array $over = []): User
    {
        return User::create(array_merge(['company_id' => $c->id, 'name' => $role.' '.$c->slug, 'email' => $role.'.'.uniqid().'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true], $over));
    }

    private function property(Company $c, string $name = 'المبنى الأول'): Property
    {
        return Property::create(['company_id' => $c->id, 'name' => $name, 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
    }

    private function unit(Company $c, Property $p, string $code, string $status = 'available'): Unit
    {
        return Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => $status, 'monthly_rent' => 2000]);
    }

    private function cash(Company $c): FinancialAccount
    {
        return FinancialAccount::firstOrCreate(['company_id' => $c->id, 'name' => 'الصندوق الرئيسي'], ['type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
    }

    public function test_natural_sorting_building_filters_and_property_scope_denial(): void
    {
        $c = $this->company();
        $p1 = $this->property($c, 'برج أ');
        $p2 = $this->property($c, 'برج ب');
        foreach (['10', '2', '1', '11', '3'] as $code) $this->unit($c, $p1, $code, 'available');
        $this->unit($c, $p2, '5', 'occupied');
        $otherCompany = $this->company('شركة أخرى', 'c-other');
        $otherUnit = $this->unit($otherCompany, $this->property($otherCompany, 'مبنى غير مخول'), '99');

        $admin = $this->user($c, 'company_admin');
        $res = $this->actingAs($admin)->get('/property-units?property_id='.$p1->id)->assertOk();
        $codes = collect($res->viewData('paginator')->items())->pluck('code')->all();
        $this->assertSame(['1', '2', '3', '10', '11'], $codes, 'Natural numeric sort must be 1,2,3,10,11');

        $vacant = $this->actingAs($admin)->get('/property-units?property_id='.$p1->id.'&occupancy=vacant')->assertOk();
        $this->assertCount(5, collect($vacant->viewData('paginator')->items()));

        $csv = $this->actingAs($admin)->get('/property-units?property_id='.$p1->id.'&export=csv')->assertOk();
        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));

        // Cross-company unit never visible.
        $this->actingAs($admin)->get('/units-workspace/'.$otherUnit->id)->assertNotFound();

        // Property-restricted assistant sees only granted building, never ungranted one.
        $agent = $this->user($c, 'agent', ['scope_properties' => true]);
        PropertyAccessGrant::create(['company_id' => $c->id, 'user_id' => $agent->id, 'property_id' => $p2->id, 'can_view_property' => true, 'can_view_rent_price' => true]);
        $this->actingAs($agent)->get('/property-units?property_id='.$p1->id)->assertNotFound();
        $u1 = Unit::where('property_id', $p1->id)->firstOrFail();
        $this->actingAs($agent)->get('/units-workspace/'.$u1->id)->assertNotFound();
        $allowed = $this->actingAs($agent)->get('/property-units')->assertOk();
        $this->assertCount(1, collect($allowed->viewData('paginator')->items()));
    }

    public function test_rent_statement_allocations_partials_reversals_unallocated_and_cancelled(): void
    {
        $c = $this->company();
        $p = $this->property($c);
        $u = $this->unit($c, $p, '101', 'occupied');
        $t = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر كشف', 'type' => 'tenant']);
        $today = now('Asia/Riyadh')->toDateString();
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => 'L-100',
            'starts_on' => '2026-11-01', 'ends_on' => '2027-10-31', 'rent_amount' => 2000, 'billing_cycle' => 'monthly', 'status' => 'active']);

        $ps1 = \Illuminate\Support\Carbon::parse($today)->subDays(45)->toDateString(); $pe1 = \Illuminate\Support\Carbon::parse($today)->subDays(16)->toDateString(); $due1 = $ps1;
        $ps2 = \Illuminate\Support\Carbon::parse($today)->subDays(15)->toDateString(); $pe2 = \Illuminate\Support\Carbon::parse($today)->addDays(14)->toDateString();

        $mkInst = function (int $seq, string $from, string $to, float $amt, string $status = 'scheduled', ?string $due = null) use ($c, $l) {
            return LeaseInstallment::create(['company_id' => $c->id, 'lease_id' => $l->id, 'sequence' => $seq, 'due_on' => $due ?: $from,
                'period_start' => $from, 'period_end' => $to, 'amount' => $amt, 'status' => $status]);
        };
        $i1 = $mkInst(1, $ps1, $pe1, 2000, 'invoiced', $today); // due today -> partial (not overdue yet)
        $i2 = $mkInst(2, $ps2, $pe2, 2000); // due $ps2 (past) -> overdue after partial payment
        $mkInst(3, '2027-01-01', '2027-01-31', 999, 'cancelled');
        $i4 = $mkInst(4, $ps2, $pe2, 300, 'scheduled', now('Asia/Riyadh')->addDays(20)->toDateString()); // un-invoiced future -> unpaid

        $inv1 = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'INV-1', 'issued_on' => $ps1, 'due_on' => $today,
            'period_start' => $ps1, 'period_end' => $pe1, 'amount' => 2000, 'status' => 'partially_paid']);
        $inv2 = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'INV-2', 'issued_on' => $ps2, 'due_on' => $ps2,
            'period_start' => $ps2, 'period_end' => $pe2, 'amount' => 2000, 'status' => 'unpaid']);
        $i1->update(['invoice_id' => $inv1->id]); $i2->update(['status' => 'invoiced', 'invoice_id' => $inv2->id]);

        $cash = $this->cash($c);
        $maker = $this->user($c, 'accountant');
        $mkQr = function (string $num, float $amt, string $payDate, ?string $ext = null) use ($c, $l, $t, $cash, $maker) {
            return QuickReceipt::create(['company_id' => $c->id, 'number' => $num, 'idempotency_key' => 'ik-'.uniqid(), 'contact_id' => $t->id, 'lease_id' => $l->id,
                'financial_account_id' => $cash->id, 'amount' => $amt, 'paid_on' => $payDate, 'method' => 'cash', 'external_ref' => $ext, 'created_by' => $maker->id]);
        };
        $payDate = today()->subDays(3)->toDateString(); // deliberately different from coverage period dates

        $qrA = $mkQr('QR-0001', 800, $payDate, 'EXT-800');
        DB::transaction(fn () => InvoicePaymentPoster::post($c->id, $inv1->id, ['amount' => 800, 'paid_on' => $payDate, 'method' => 'cash', 'financial_account_id' => $cash->id], $qrA->id));

        $qrB = $mkQr('QR-0002', 300, today()->subDay()->toDateString(), 'EXT-B1');
        $qrC = $mkQr('QR-0003', 200, today()->toDateString(), 'EXT-C2');
        DB::transaction(fn () => InvoicePaymentPoster::post($c->id, $inv2->id, ['amount' => 300, 'paid_on' => today()->subDay()->toDateString(), 'method' => 'cash', 'financial_account_id' => $cash->id], $qrB->id));
        DB::transaction(fn () => InvoicePaymentPoster::post($c->id, $inv2->id, ['amount' => 200, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $cash->id], $qrC->id));

        // Void QR-0002 through the real controller -> negative reversal row, net paid must drop from 500 to 200 (not double counted).
        $manager = $this->user($c, 'manager');
        $this->actingAs($manager)->post('/quick-receipt/'.$qrB->id.'/void', ['reason' => 'إلغاء تجريبي للاختبار'])->assertSessionHasNoErrors();

        $st = UnitRentStatement::forUnit($c->id, $u->id);
        $r1 = collect($st['rows'])->firstWhere('key', 'inv:'.$inv1->id);
        $r2 = collect($st['rows'])->firstWhere('key', 'inv:'.$inv2->id);

        $this->assertSame($ps1, $r1['from'], 'Coverage FROM must be installment period_start, never payment date');
        $this->assertSame($pe1, $r1['to'], 'Coverage TO must be installment period_end');
        $this->assertNotSame($r1['from'], $payDate);
        $this->assertSame(2000.0, $r1['due']);
        $this->assertEqualsWithDelta(800.0, $r1['paid'], 0.001);
        $this->assertEqualsWithDelta(1200.0, $r1['remaining'], 0.001);
        $this->assertSame('partial', $r1['status']);
        $this->assertSame(['EXT-800'], array_values(array_filter(array_column($r1['receipts'], 'external_ref'))));

        $this->assertEqualsWithDelta(200.0, $r2['paid'], 0.001);
        $this->assertCount(2, $r2['receipts'], 'Both historical receipts stay visible');
        $this->assertCount(1, array_filter($r2['receipts'], fn ($x) => $x['voided']), 'Exactly one receipt marked voided');

        $this->assertSame('overdue', $r2['status']);
        $rUnpaid = collect($st['rows'])->firstWhere('key', 'inst:'.$i4->id);
        $this->assertNotNull($rUnpaid);
        $this->assertSame('unpaid', $rUnpaid['status']);
        $this->assertSame(1, $st['cancelled_count']);

        $i5 = $mkInst(5, $ps1, $pe1, 400, 'invoiced', now('Asia/Riyadh')->addDays(5)->toDateString());
        $inv5 = Invoice::create(['company_id' => $c->id, 'lease_id' => $l->id, 'contact_id' => $t->id, 'number' => 'INV-5', 'issued_on' => $ps1, 'due_on' => now('Asia/Riyadh')->addDays(5)->toDateString(), 'amount' => 400, 'status' => 'unpaid']);
        $i5->update(['invoice_id' => $inv5->id]);
        $qrFull = $mkQr('QR-0005', 400, $today, 'EXT-FULL');
        DB::transaction(fn () => InvoicePaymentPoster::post($c->id, $inv5->id, ['amount' => 400, 'paid_on' => $today, 'method' => 'cash', 'financial_account_id' => $cash->id], $qrFull->id));
        $r5 = collect(UnitRentStatement::forUnit($c->id, $u->id)['rows'])->firstWhere('key', 'inv:'.$inv5->id);
        $this->assertSame('paid', $r5['status']);
        $this->assertEqualsWithDelta(0.0, $r5['remaining'], 0.001);

        // Direct receipt voucher on unit is unallocated and never added into installment paid total.
        VoucherPoster::create($c->id, 'receipt', ['idempotency_key' => 'unalloc-1', 'kind' => 'other_income', 'party_name' => 'مقدمة', 'party_phone' => null,
            'financial_account_id' => $cash->id, 'amount' => 150, 'voucher_date' => $today, 'method' => 'cash', 'reference' => null, 'description' => 'دفعة مقدمة غير مخصصة',
            'unit_id' => $u->id, 'property_id' => $p->id, 'lease_id' => $l->id], $manager, 'manager');

        $st2 = UnitRentStatement::forUnit($c->id, $u->id, ['lease_id' => $l->id]);
        $this->assertEqualsWithDelta(150.0, $st2['unallocated_total'], 0.001);
        $this->assertCount(1, $st2['unallocated']);
        $this->assertEqualsWithDelta(200.0 + 800.0 + 400.0, $st2['totals']['paid'], 0.001, 'Unallocated direct voucher must NOT be mixed into installment paid total');

        // HTTP statement tabs render + CSV & PDF export never write ledger/payments.
        $lcBefore = LedgerEntry::where('company_id', $c->id)->count();
        $pcBefore = Payment::where('company_id', $c->id)->count();
        $accountant = $this->user($c, 'accountant');
        $this->actingAs($accountant)->get('/unit-statements/'.$u->id)->assertRedirect();
        $htmlRes = $this->actingAs($accountant)->get('/units-workspace/'.$u->id.'?tab=statement')->assertOk();
        $htmlRes->assertSee('الفترة من')->assertSee('تاريخ الدفع الفعلي');
        foreach (['overview', 'lease', 'statement', 'payments', 'maintenance', 'documents'] as $tabName) {
            $this->actingAs($accountant)->get('/units-workspace/'.$u->id.'?tab='.$tabName)->assertOk();
        }
        $this->actingAs($accountant)->get('/finance')->assertOk();
        $this->actingAs($manager)->get('/workers/create')->assertOk();
        $this->actingAs($this->user($c, 'company_admin'))->get('/staff')->assertOk();
        $this->actingAs($accountant)->get('/units-workspace/'.$u->id.'?tab=statement&export=csv')->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $pdf = $this->actingAs($accountant)->get('/units-workspace/'.$u->id.'?tab=statement&export=pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertStringContainsString('no-store', (string) $pdf->headers->get('Cache-Control'));
        $this->assertSame($lcBefore, LedgerEntry::where('company_id', $c->id)->count());
        $this->assertSame($pcBefore, Payment::where('company_id', $c->id)->count());
    }

    public function test_maintenance_cost_lines_never_create_financial_postings_and_separate_status(): void
    {
        $c = $this->company();
        $p = $this->property($c);
        $u = $this->unit($c, $p, '2');
        $agent = $this->user($c, 'agent');
        $worker = Worker::create(['company_id' => $c->id, 'name' => 'نبيل', 'job_role' => 'maintenance_worker', 'status' => 'active']);
        $ticket = MaintenanceTicket::create(['company_id' => $c->id, 'property_id' => $p->id, 'unit_id' => $u->id, 'title' => 'صيانة دورية',
            'status' => 'in_progress', 'worker_id' => $worker->id, 'scheduled_on' => now()->toDateString()]);
        $commonTicket = MaintenanceTicket::create(['company_id' => $c->id, 'property_id' => $p->id, 'unit_id' => null, 'title' => 'صيانة درج المبنى', 'status' => 'open']);

        $vCount = Voucher::count(); $lCount = LedgerEntry::count(); $payCount = Payment::count();

        $this->actingAs($agent)->post('/maintenance-costs', ['maintenance_ticket_id' => $ticket->id, 'work_date' => now()->toDateString(),
            'description' => 'تغيير شطاف', 'quantity' => 2, 'unit_price' => 50, 'labor_cost' => 75, 'worker_id' => $worker->id])->assertSessionHasNoErrors();
        $this->actingAs($agent)->post('/maintenance-costs', ['maintenance_ticket_id' => $commonTicket->id, 'work_date' => now()->toDateString(),
            'description' => 'أعمال النجارة', 'labor_cost' => 120, 'is_common' => 1])->assertSessionHasNoErrors();

        $line1 = MaintenanceCostLine::where('maintenance_ticket_id', $ticket->id)->firstOrFail();
        $this->assertEqualsWithDelta(100.0, (float) $line1->material_cost, 0.001, 'Qty x unit_price fills material cost when material_cost omitted');
        $this->assertEqualsWithDelta(175.0, (float) $line1->total_cost, 0.001);
        $lineCommon = MaintenanceCostLine::where('maintenance_ticket_id', $commonTicket->id)->firstOrFail();
        $this->assertNull($lineCommon->unit_id, 'Common-area line must have null unit_id');

        $this->assertSame($vCount, Voucher::count(), 'Cost lines must not create vouchers');
        $this->assertSame($lCount, LedgerEntry::count(), 'Cost lines must not create ledger entries');
        $this->assertSame($payCount, Payment::count());

        // Linking a real disbursement voucher as a reference does not double-create postings.
        $acc = $this->cash($c);
        $v = VoucherPoster::create($c->id, 'disbursement', ['idempotency_key' => 'exp-1', 'kind' => 'maintenance', 'party_name' => 'مؤسسة صيانة',
            'financial_account_id' => $acc->id, 'amount' => 175, 'voucher_date' => now()->toDateString(), 'method' => 'cash', 'description' => 'سداد أعمال صيانة',
            'property_id' => $p->id, 'unit_id' => $u->id, 'maintenance_ticket_id' => $ticket->id, 'worker_id' => $worker->id], $agent, 'agent');
        $this->assertTrue($v->isPosted());
        $lAfterVoucher = LedgerEntry::count();

        $this->actingAs($agent)->post('/maintenance-costs', ['maintenance_ticket_id' => $ticket->id, 'work_date' => now()->toDateString(),
            'description' => 'إصلاح الإنارة', 'labor_cost' => 50, 'voucher_id' => $v->id])->assertSessionHasNoErrors();
        $this->assertSame($lAfterVoucher, LedgerEntry::count(), 'Referencing a voucher in cost register must not add a second posting');

        $res = $this->actingAs($agent)->get('/maintenance-costs?property_id='.$p->id)->assertOk();
        $res->assertSee('تغيير شطاف')->assertSee('حالة الدفع (محاسبياً)');
        $this->actingAs($agent)->get('/maintenance-costs?property_id='.$p->id.'&scope=common&export=csv')->assertOk();
    }

    public function test_handover_duplicate_prevention_explicit_confirm_and_idempotent_reprint(): void
    {
        $c = $this->company();
        $acc = $this->cash($c);
        $accountant = $this->user($c, 'accountant');
        $mkV = fn (string $type, float $amt, string $date, string $ext) => VoucherPoster::create($c->id, $type, [
            'idempotency_key' => 'v-'.uniqid(), 'kind' => $type === 'receipt' ? 'commission' : 'other', 'party_name' => 'طرف', 'financial_account_id' => $acc->id,
            'amount' => $amt, 'voucher_date' => $date, 'method' => 'cash', 'description' => 'بيان سند', 'external_ref' => $ext,
        ], $accountant, 'accountant');

        $today = now('Asia/Riyadh')->toDateString();
        $oldDate = now('Asia/Riyadh')->subDays(40)->toDateString();
        $v1 = $mkV('receipt', 500, $oldDate, 'EXT-1'); // older than today — must appear by default (never silently omitted)
        $v2 = $mkV('disbursement', 200, $oldDate, 'EXT-2');
        $v3 = $mkV('receipt', 300, $today, 'EXT-3');

        $idx = $this->actingAs($accountant)->get('/handover')->assertOk();
        $idx->assertSee($v1->external_ref);

        $lcBefore = LedgerEntry::count();
        $res = $this->actingAs($accountant)->post('/handover/batches', ['voucher_ids' => [$v1->id, $v2->id], 'handover_date' => $today])->assertSessionHasNoErrors();
        $b1 = FinancialHandoverBatch::firstOrFail();
        $this->assertSame('prepared', $b1->status);
        $this->assertNull($b1->confirmed_at);

        // Duplicate attempt containing already-included v1: v1 cannot be in two batches (DB unique + service filter).
        $this->actingAs($accountant)->post('/handover/batches', ['voucher_ids' => [$v1->id, $v3->id], 'handover_date' => $today])->assertSessionHasNoErrors();
        $this->assertSame(1, FinancialHandoverItem::where('voucher_id', $v1->id)->count());
        $this->assertSame(1, FinancialHandoverItem::where('voucher_id', $v3->id)->count());

        // Attempting only already-included vouchers fails validation without empty batch.
        $batchCount = FinancialHandoverBatch::count();
        $this->actingAs($accountant)->post('/handover/batches', ['voucher_ids' => [$v1->id], 'handover_date' => $today])->assertSessionHasErrors('voucher_ids');
        $this->assertSame($batchCount, FinancialHandoverBatch::count());

        // Opening summary, PDF, CSV before confirmation does NOT confirm and does NOT post anything.
        $this->actingAs($accountant)->get('/handover/batches/'.$b1->id)->assertOk()->assertSee($b1->reference)->assertSee('تأكيد التسليم للمحاسب');
        $pdf = $this->actingAs($accountant)->get('/handover/batches/'.$b1->id.'/pdf')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($accountant)->get('/handover/batches/'.$b1->id.'/export')->assertOk();
        $b1->refresh();
        $this->assertSame('prepared', $b1->status);
        $this->assertNull($b1->confirmed_at);
        $this->assertSame($lcBefore, LedgerEntry::count());

        // Explicit confirmation records user & date once; re-confirm is idempotent; reprint after confirm still no new postings.
        $this->actingAs($accountant)->post('/handover/batches/'.$b1->id.'/confirm')->assertSessionHasNoErrors();
        $b1->refresh();
        $this->assertSame('confirmed', $b1->status);
        $this->assertSame($accountant->id, $b1->confirmed_by);
        $this->assertNotNull($b1->confirmed_at);
        $this->actingAs($accountant)->post('/handover/batches/'.$b1->id.'/confirm')->assertSessionHasNoErrors();
        $this->actingAs($accountant)->get('/handover/batches/'.$b1->id.'/pdf')->assertOk();
        $this->assertSame($lcBefore, LedgerEntry::count(), 'Confirming or reprinting a handover batch must never create accounting postings');

        // Late/backdated entry remains visible in a subsequent batch.
        $vLate = $mkV('receipt', 999, $oldDate, 'EXT-LATE');
        $res2 = $this->actingAs($accountant)->get('/handover')->assertOk();
        $this->assertTrue(collect($res2->viewData('vouchers')->items())->contains(fn ($v) => $v->id === $vLate->id), 'Late/backdated unhanded voucher must be visible in subsequent batch');
    }

    public function test_role_cross_company_denial_worker_directory_and_activation_security(): void
    {
        $c = $this->company('أسوار الخليج');
        $p = $this->property($c);
        $u = $this->unit($c, $p, '1');
        $other = $this->company('شركة أخرى');
        $otherTicket = MaintenanceTicket::create(['company_id' => $other->id, 'property_id' => $this->property($other)->id, 'title' => 'أخرى']);

        $agent = $this->user($c, 'agent');
        $viewer = $this->user($c, 'viewer');
        $field = $this->user($c, 'field_worker');

        // Handover denied for non-finance roles; cross-company batch inaccessible.
        $this->actingAs($agent)->get('/handover')->assertForbidden();
        $this->actingAs($viewer)->get('/handover')->assertForbidden();
        $this->actingAs($viewer)->get('/maintenance-costs')->assertForbidden();
        $this->actingAs($viewer)->post('/maintenance-costs', [])->assertForbidden();
        $this->actingAs($field)->get('/property-units')->assertForbidden();
        $this->actingAs($field)->get('/units-workspace/'.$u->id)->assertForbidden();

        // Administrative assistant can view statement but cannot approve/post handover or view it.
        $this->actingAs($agent)->get('/units-workspace/'.$u->id.'?tab=statement')->assertOk();
        $this->actingAs($agent)->get('/units-workspace/'.$u->id.'?tab=overview')->assertOk();
        $this->actingAs($viewer)->get('/units-workspace/'.$u->id.'?tab=statement')->assertForbidden();
        $this->actingAs($viewer)->get('/units-workspace/'.$u->id.'?tab=overview')->assertOk();

        $admin = $this->user($c, 'company_admin');
        $this->actingAs($admin)->post('/handover/batches', ['voucher_ids' => [999999], 'handover_date' => now()->toDateString()])->assertSessionHasErrors('voucher_ids');
        $batchId = FinancialHandoverBatch::create(['company_id' => $c->id, 'reference' => 'HO-900001', 'handover_date' => now()->toDateString(), 'status' => 'prepared', 'currency' => 'SAR', 'created_by' => $admin->id])->id;
        $this->actingAs($this->user($other, 'accountant'))->get('/handover/batches/'.$batchId)->assertNotFound();
        $this->actingAs($agent)->get('/handover/batches/'.$batchId)->assertForbidden();

        // Cross-company ticket rejected on cost line store.
        $this->actingAs($agent)->post('/maintenance-costs', ['maintenance_ticket_id' => $otherTicket->id, 'work_date' => now()->toDateString(), 'description' => 'تجربة', 'labor_cost' => 10])->assertSessionHasErrors('maintenance_ticket_id');
        $this->assertSame(0, MaintenanceCostLine::count());

        // Simplified worker creation: name + job title only, no login, no invented phone; duplicate prevented.
        $uBefore = User::count();
        $this->actingAs($admin)->post('/workers', ['name' => 'نبيل', 'job_role' => 'maintenance_worker'])->assertSessionHasNoErrors();
        $w = Worker::firstOrFail();
        $this->assertNull($w->phone);
        $this->assertNull($w->user_id);
        $this->assertSame('active', $w->status);
        $this->assertSame($uBefore, User::count(), 'Worker directory record must not create an auth user');
        $this->actingAs($admin)->post('/workers', ['name' => 'نبيل', 'job_role' => 'maintenance_worker'])->assertSessionHasErrors('name');
        $this->assertSame(1, Worker::count());

        // Preserve Omar's current account while adding an activation-link company account.
        $omar = $this->user($c, 'company_admin', ['name' => 'عمر', 'email' => 'omar@example.test']);
        $omarHash = $omar->password;
        $this->actingAs($admin)->post('/staff', ['name' => 'أسوار الخليج', 'email' => 'office@aswar-confirmed.test', 'role' => 'manager', 'send_activation' => '1', 'phone' => '0500000001'])
            ->assertSessionHasNoErrors()->assertSessionHas('activation_url');
        $newUser = User::where('email', 'office@aswar-confirmed.test')->firstOrFail();
        $this->assertNull($newUser->email_verified_at);
        $url = session('activation_url');
        parse_str(parse_url($url, PHP_URL_QUERY), $qs);
        $token = last(explode('/', parse_url($url, PHP_URL_PATH)));
        $this->assertNotEmpty($token);
        $plainPassword = 'SecureClient!2026';
        auth()->logout();
        $this->get('/reset-password/'.$token.'?email='.urlencode($newUser->email))->assertOk();
        $this->post('/reset-password', ['token' => $token, 'email' => $newUser->email, 'password' => $plainPassword, 'password_confirmation' => $plainPassword])
            ->assertRedirect(route('login'));
        $newUser->refresh();
        $this->assertNotNull($newUser->email_verified_at);
        $this->assertTrue(Hash::check($plainPassword, $newUser->password));

        // Token single-use: second use fails.
        $this->post('/reset-password', ['token' => $token, 'email' => $newUser->email, 'password' => 'AnotherPass!999', 'password_confirmation' => 'AnotherPass!999'])->assertSessionHasErrors('email');

        $omar->refresh();
        $this->assertSame($omarHash, $omar->password, "Omar's password hash must be untouched");
        $this->assertSame('company_admin', $omar->role);
        $this->assertTrue($omar->is_active);
    }

    public function test_clean_footer_ejar_snapshot_untouched_and_voucher_tax_notice(): void
    {
        $c = $this->company('أسوار الخليج', 'aswar');
        $c->update(['tax_number' => null, 'commercial_register' => null]);
        $this->assertSame('هذا المستند صادر إلكترونياً عن أسوار الخليج', $c->documentFooterText());

        $p = $this->property($c);
        $u = $this->unit($c, $p, '5', 'occupied');
        $t = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر عقد', 'type' => 'tenant']);
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => 'EJ-INT-1', 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31',
            'rent_amount' => 12000, 'billing_cycle' => 'monthly', 'status' => 'active', 'ejar_status' => 'registered', 'ejar_contract_number' => 'EJAR-7788']);
        $snap = LeaseContractSnapshot::create(['company_id' => $c->id, 'lease_id' => $l->id, 'template_name' => 'نموذج مراجع قانونياً', 'template_version' => 1,
            'template_status' => 'approved', 'clauses' => ['نص البند الأصلي' => 'بند مجمّد لا يتغير'], 'frozen_at' => now()->subDays(10)]);
        $rawClauses = $snap->getRawOriginal('clauses');

        $admin = $this->user($c, 'company_admin');
        $this->actingAs($admin)->get('/units-workspace/'.$u->id.'?tab=lease')->assertOk()->assertSee('EJAR-7788')->assertSee('مجمّدة');
        $this->assertSame($rawClauses, $snap->fresh()->getRawOriginal('clauses'), 'Frozen clause snapshot must never be modified');
        $this->assertSame('EJAR-7788', $l->fresh()->ejar_contract_number);

        // Render voucher PDF and confirm clean footer + tax notice and no registration/tax numbers invented.
        $acc = $this->cash($c);
        $v = VoucherPoster::create($c->id, 'receipt', ['idempotency_key' => 'vr-1', 'kind' => 'commission', 'party_name' => 'عميل', 'financial_account_id' => $acc->id,
            'amount' => 100, 'voucher_date' => now()->toDateString(), 'method' => 'cash', 'description' => 'سعي', 'external_ref' => 'TAX-EXT-9'], $admin, 'company_admin');
        $this->actingAs($admin)->get('/vouchers/'.$v->id)->assertOk()->assertSee('هذا المستند صادر إلكترونياً عن أسوار الخليج')->assertSee('وثيقة تحصيل مستقلة عن ذمم الإيجار')->assertSee('TAX-EXT-9');
        $pdf = $this->actingAs($admin)->get('/vouchers/'.$v->id.'?pdf=1')->assertOk();
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->assertSame('هذا المستند صادر إلكترونياً عن أسوار الخليج', $c->fresh()->documentFooterText());
    }
}
