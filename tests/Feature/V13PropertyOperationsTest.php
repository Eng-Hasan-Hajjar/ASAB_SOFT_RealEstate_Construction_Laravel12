<?php

namespace Tests\Feature;

use App\Models\{BrokerageCommission, Company, Contact, ContractTemplate, FinancialAccount, Invoice, LeaseInstallment, LedgerEntry, Lease, LeaseContractSnapshot, MaintenanceTicket, Property, SecurityDeposit, Unit, User, Voucher, Worker, WorkerAssignment, WorkerTask};
use App\Services\LeaseSchedule;
use App\Support\FinanceClassification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V13 — acceptance scenarios of the 2026-12-09 meeting (vouchers, commission, deposit, workers, contracts, isolation). */
final class V13PropertyOperationsTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $slug): Company
    {
        return Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function user(Company $c, string $role): User
    {
        return User::create(['company_id' => $c->id, 'name' => $role.' '.$c->slug, 'email' => $role.'.'.$c->slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    private function setupCompany(Company $c): array
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'برج '.$c->slug, 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $p2 = Property::create(['company_id' => $c->id, 'name' => 'عمارة '.$c->slug, 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => 'A-101', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 2500]);
        $u2 = Unit::create(['company_id' => $c->id, 'property_id' => $p2->id, 'code' => 'B-1', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 1000]);
        $t = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر '.$c->slug, 'type' => 'tenant', 'phone' => '0551112222']);
        $owner = Contact::create(['company_id' => $c->id, 'name' => 'مالك '.$c->slug, 'type' => 'owner', 'phone' => '0553334444']);
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => 'L-'.$c->slug,
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addYear()->subDay()->toDateString(), 'rent_amount' => 2500, 'billing_cycle' => 'monthly', 'status' => 'active']);
        LeaseSchedule::generate($l);
        $cash = FinancialAccount::create(['company_id' => $c->id, 'name' => 'صندوق '.$c->slug, 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        return compact('p', 'p2', 'u', 'u2', 't', 'owner', 'l', 'cash');
    }

    private function voucher(array $d, string $type, array $over): array
    {
        return array_merge(['idempotency_key' => 'v-'.uniqid(), 'party_name' => 'طرف', 'financial_account_id' => $d['cash']->id, 'method' => 'cash',
            'voucher_date' => today()->toDateString(), 'description' => 'بيان السند'], $over);
    }

    public function test_rent_commission_deposit_are_three_independent_balances_and_rent_needs_no_manual_invoice(): void
    {
        $c = $this->company('s1'); $d = $this->setupCompany($c);
        $this->actingAs($this->user($c, 'accountant'));
        $this->assertSame(0, Invoice::where('company_id', $c->id)->count());

        // Rent 1000 then 1500 — the due is issued from the lease schedule automatically, once.
        foreach ([1000, 1500] as $amount) {
            $this->post('/quick-receipt', ['idempotency_key' => 'r-'.$amount, 'contact_id' => $d['t']->id, 'amount' => $amount, 'paid_on' => today()->toDateString(),
                'method' => 'cash', 'financial_account_id' => $d['cash']->id, 'issue_dues' => 1])->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->assertSame(1, Invoice::where('company_id', $c->id)->count(), 'one rent due only');
        $inv = Invoice::where('company_id', $c->id)->first();
        $this->assertSame('paid', $inv->status);
        $this->assertEquals(2500, (float) $inv->amount);
        $this->assertSame(1, LeaseInstallment::where('lease_id', $d['l']->id)->where('status', 'invoiced')->count());

        // Commission 1000 with a commission record; deposit 1500 without a record (auto-opened).
        $this->post('/commissions', ['payer_name' => 'مستأجر', 'payer_role' => 'tenant', 'basis' => 'fixed', 'amount' => 1000, 'lease_id' => $d['l']->id])->assertRedirect();
        $com = BrokerageCommission::where('company_id', $c->id)->firstOrFail();
        $this->post('/vouchers/receipt', $this->voucher($d, 'receipt', ['kind' => 'commission', 'amount' => 1000, 'brokerage_commission_id' => $com->id]))->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/vouchers/receipt', $this->voucher($d, 'receipt', ['kind' => 'security_deposit', 'amount' => 1500, 'lease_id' => $d['l']->id]))->assertRedirect()->assertSessionHasNoErrors();

        $this->assertSame('paid', $com->fresh()->status);
        $dep = SecurityDeposit::where('company_id', $c->id)->firstOrFail();
        $this->assertSame('held', $dep->status);
        $this->assertEquals(1500, $dep->heldBalance());

        $totals = FinanceClassification::totals(LedgerEntry::where('company_id', $c->id));
        $this->assertEquals(3500, $totals['revenue'], 'rent 2500 + commission 1000');
        $this->assertEquals(1500, $totals['deposit'], 'deposit is a liability');
        $this->assertEquals(2500, (float) LedgerEntry::where('company_id', $c->id)->where('category', 'rent')->sum('amount'), 'commission/deposit not in rent');
        $this->assertSame(0, Invoice::where('company_id', $c->id)->where('amount', '>', 2500)->count());

        // Refund of the deposit reduces the liability and is not an operating expense.
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'deposit_refund', 'amount' => 1600, 'security_deposit_id' => $dep->id]))->assertSessionHasErrors('amount');
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'deposit_refund', 'amount' => 1500, 'security_deposit_id' => $dep->id]))->assertSessionHasNoErrors();
        $totals = FinanceClassification::totals(LedgerEntry::where('company_id', $c->id));
        $this->assertEquals(0, $totals['deposit']);
        $this->assertEquals(0, $totals['expense']);
        $this->assertSame('refunded', $dep->fresh()->status);
    }

    public function test_commission_receipt_without_lease_or_invoice_and_void_by_reversal_and_idempotency(): void
    {
        $c = $this->company('s2'); $d = $this->setupCompany($c);
        $this->actingAs($this->user($c, 'manager'));
        $payload = $this->voucher($d, 'receipt', ['kind' => 'commission', 'amount' => 750, 'idempotency_key' => 'same-key']);
        $this->post('/vouchers/receipt', $payload)->assertRedirect();
        $this->post('/vouchers/receipt', $payload)->assertRedirect();
        $this->assertSame(1, Voucher::where('company_id', $c->id)->count());
        $v = Voucher::where('company_id', $c->id)->first();
        $this->assertSame('RV-000001', $v->number);
        $this->assertSame(0, Invoice::where('company_id', $c->id)->count());
        $this->get('/vouchers/'.$v->id)->assertOk()->assertSee('سند قبض')->assertSee('RV-000001')->assertDontSee('فاتورة');

        $this->post('/vouchers/'.$v->id.'/void', ['reason' => 'إدخال خاطئ'])->assertRedirect();
        $this->assertSame('voided', $v->fresh()->status);
        $this->assertSame(2, LedgerEntry::where('voucher_id', $v->id)->count());
        $this->assertEquals(0, FinanceClassification::totals(LedgerEntry::where('company_id', $c->id))['revenue']);
        $this->post('/vouchers/'.$v->id.'/void', ['reason' => 'مرة ثانية'])->assertSessionHasErrors('reason');
    }

    public function test_disbursements_post_once_and_appear_in_the_right_place(): void
    {
        $c = $this->company('s3'); $d = $this->setupCompany($c);
        $this->actingAs($this->user($c, 'accountant'));
        $ticket = MaintenanceTicket::create(['company_id' => $c->id, 'property_id' => $d['p']->id, 'unit_id' => $d['u']->id, 'title' => 'تسرب', 'priority' => 'high']);

        // Electricity without property must be confirmed as a company-wide expense.
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'electricity', 'amount' => 400]))->assertSessionHasErrors('property_id');
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'electricity', 'amount' => 400, 'property_id' => $d['p']->id]))->assertSessionHasNoErrors();
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'maintenance', 'amount' => 350, 'maintenance_ticket_id' => $ticket->id]))->assertSessionHasNoErrors();
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'office', 'amount' => 200]))->assertSessionHasNoErrors();
        // A unit of another property is refused.
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'water', 'amount' => 10, 'property_id' => $d['p']->id, 'unit_id' => $d['u2']->id]))->assertSessionHasErrors('unit_id');

        $this->assertSame(3, LedgerEntry::where('company_id', $c->id)->whereNotNull('voucher_id')->count());
        $maint = Voucher::where('kind', 'maintenance')->first();
        $this->assertSame($d['u']->id, (int) $maint->unit_id);
        $this->assertSame($d['p']->id, (int) $maint->property_id);
        $this->assertEquals(350, $ticket->fresh()->actualCost());
        $this->assertEquals(750, FinanceClassification::totals(LedgerEntry::where('company_id', $c->id)->where('property_id', $d['p']->id))['expense']);
        $this->assertEquals(350, FinanceClassification::totals(LedgerEntry::where('company_id', $c->id)->where('unit_id', $d['u']->id))['expense']);
        $this->assertEquals(200, (float) Voucher::where('company_id', $c->id)->whereNull('property_id')->sum('amount'));

        $this->get('/properties/'.$d['p']->id.'/operations?period=month')->assertOk()->assertSee('SV-000001')->assertSee('SV-000002');
        $this->get('/units/'.$d['u']->id.'/operations')->assertOk()->assertSee('SV-000002')->assertDontSee('SV-000001');
        $this->get('/vouchers?scope=general&type=disbursement')->assertOk()->assertSee('SV-000003')->assertDontSee('SV-000001');
        $this->get('/finance?class=expense')->assertOk();
        $this->get('/analytics')->assertOk()->assertSee('السندات والسعي والتأمين والعاملون');
    }

    public function test_company_isolation_for_vouchers_and_links(): void
    {
        $a = $this->company('ia'); $b = $this->company('ib');
        $da = $this->setupCompany($a); $db = $this->setupCompany($b);
        $this->actingAs($this->user($a, 'manager'));
        $this->post('/vouchers/receipt', $this->voucher($da, 'receipt', ['kind' => 'commission', 'amount' => 100]))->assertSessionHasNoErrors();
        $va = Voucher::where('company_id', $a->id)->first();

        $this->actingAs($this->user($b, 'manager'));
        $this->get('/vouchers/'.$va->id)->assertNotFound();
        $this->post('/vouchers/'.$va->id.'/void', ['reason' => 'محاولة اختراق'])->assertNotFound();
        $this->post('/vouchers/receipt', $this->voucher($db, 'receipt', ['kind' => 'commission', 'amount' => 100, 'financial_account_id' => $da['cash']->id]))->assertSessionHasErrors('financial_account_id');
        $this->post('/vouchers/disbursement', $this->voucher($db, 'disbursement', ['kind' => 'maintenance', 'amount' => 5, 'property_id' => $da['p']->id]))->assertSessionHasErrors('property_id');
        $this->get('/vouchers')->assertOk()->assertDontSee($va->number.'</b>', false);
        $this->get('/properties/'.$da['p']->id.'/operations')->assertNotFound();
    }

    public function test_worker_without_login_guard_assignment_and_field_worker_sees_only_own_tasks(): void
    {
        $c = $this->company('w1'); $d = $this->setupCompany($c);
        $this->actingAs($this->user($c, 'manager'));
        $this->post('/workers', ['name' => 'حارس العمارة', 'job_role' => 'guard', 'phone' => '0550000001', 'whatsapp' => '0551234567', 'status' => 'active'])->assertRedirect();
        $guard = Worker::where('company_id', $c->id)->firstOrFail();
        $this->assertNull($guard->user_id);
        $this->assertSame('+966551234567', $guard->whatsapp);
        $this->post('/workers', ['name' => 'خطأ', 'job_role' => 'guard', 'whatsapp' => '12', 'status' => 'active'])->assertSessionHasErrors('whatsapp');
        $this->post('/workers/'.$guard->id.'/assignments', ['property_id' => $d['p']->id, 'role' => 'primary_guard', 'starts_on' => today()->toDateString()])->assertSessionHasNoErrors();

        $techUser = $this->user($c, 'field_worker');
        $this->post('/workers', ['name' => 'فني', 'job_role' => 'plumber', 'whatsapp' => '+966559999999', 'status' => 'active', 'user_id' => $techUser->id])->assertRedirect();
        $tech = Worker::where('user_id', $techUser->id)->firstOrFail();
        $this->post('/workers/'.$tech->id.'/assignments', ['property_id' => $d['p']->id, 'role' => 'technician', 'starts_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $ticketCommon = MaintenanceTicket::create(['company_id' => $c->id, 'property_id' => $d['p']->id, 'title' => 'إنارة الدرج', 'priority' => 'medium', 'worker_id' => $tech->id, 'responsible_worker_id' => $guard->id]);
        $ticketOther = MaintenanceTicket::create(['company_id' => $c->id, 'property_id' => $d['p2']->id, 'title' => 'سري للغاية', 'priority' => 'medium']);
        $this->post('/worker-tasks', ['worker_id' => $tech->id, 'property_id' => $d['p']->id, 'title' => 'فحص الخزان', 'task_type' => 'inspection', 'priority' => 'high', 'due_on' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->actingAs($techUser);
        $this->get('/field')->assertOk()->assertSee('إنارة الدرج')->assertSee('فحص الخزان')->assertDontSee('سري للغاية');
        $this->get('/finance')->assertForbidden();
        $this->get('/vouchers')->assertForbidden();
        $this->get('/dashboard')->assertForbidden();
        $task = WorkerTask::where('company_id', $c->id)->firstOrFail();
        $this->patch('/field/tasks/'.$task->id, ['status' => 'done', 'progress_note' => 'تم'])->assertRedirect();
        $this->assertSame('done', $task->fresh()->status);
        $this->post('/field/tickets/'.$ticketOther->id, ['note' => 'محاولة'])->assertNotFound();
        $this->post('/field/report', ['property_id' => $d['p2']->id, 'title' => 'عطل', 'priority' => 'low'])->assertSessionHasErrors('property_id');
        $this->post('/field/report', ['property_id' => $d['p']->id, 'unit_id' => $d['u']->id, 'title' => 'باب المصعد', 'priority' => 'low'])->assertSessionHasNoErrors();
        $this->assertSame(1, MaintenanceTicket::where('reporter_source', 'guard')->count());
        $this->assertSame(1, WorkerAssignment::where('worker_id', $guard->id)->whereNull('ends_on')->count());
    }

    public function test_contract_template_versions_never_change_a_frozen_lease_and_print_is_internal(): void
    {
        $c = $this->company('ct'); $d = $this->setupCompany($c);
        $this->actingAs($this->user($c, 'company_admin'));
        $this->post('/settings/contracts', ['name' => 'قالب سكني', 'applies_to' => 'residential', 'clauses' => [['title' => 'المدة', 'body' => 'نص البند الأول']]])->assertRedirect();
        $t = ContractTemplate::where('company_id', $c->id)->firstOrFail();
        // Freezing a draft is refused; approval needs reviewer/date/source/confirmation.
        $this->post('/leases/'.$d['l']->id.'/clauses', ['contract_template_id' => $t->id])->assertSessionHasErrors('contract_template_id');
        $this->post('/settings/contracts/'.$t->id.'/transition', ['to' => 'pending_legal_approval'])->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/settings/contracts/'.$t->id.'/transition', ['to' => 'approved'])->assertSessionHasErrors(['legal_reviewer', 'legal_reviewed_on']);
        $this->post('/settings/contracts/'.$t->id.'/transition', ['to' => 'approved', 'legal_reviewer' => 'مستشار', 'legal_reviewed_on' => today()->toDateString(), 'source_reference' => 'صياغة مستشار الشركة', 'confirm_licensed' => 1])->assertSessionHasNoErrors();
        $this->post('/leases/'.$d['l']->id.'/clauses', ['contract_template_id' => $t->id])->assertSessionHasNoErrors();

        $this->post('/settings/contracts/'.$t->id.'/version')->assertRedirect();
        $v2 = ContractTemplate::where('company_id', $c->id)->where('version', 2)->firstOrFail();
        $this->put('/settings/contracts/'.$v2->id, ['name' => 'قالب سكني', 'applies_to' => 'residential', 'clauses' => [['title' => 'المدة', 'body' => 'نص معدل']]])->assertRedirect();
        $this->assertSame('نص البند الأول', LeaseContractSnapshot::where('lease_id', $d['l']->id)->first()->clauses[0]['body']);
        $this->put('/settings/contracts/'.$t->id, ['name' => 'x', 'applies_to' => 'any', 'clauses' => [['title' => 'x', 'body' => 'x']]])->assertStatus(302)->assertSessionHasErrors('name');

        $this->get('/documents/leases/'.$d['l']->id)->assertOk()->assertSee('نص البند الأول')->assertSee('ليست «عقد الإيجار الموحد»')->assertDontSee('نص معدل');
        $this->post('/leases/'.$d['l']->id.'/ejar', ['ejar_status' => 'registered'])->assertSessionHasErrors('ejar_contract_number');
    }

    public function test_maintenance_ticket_form_rejects_unit_of_another_property_and_board_loads(): void
    {
        $c = $this->company('mt'); $d = $this->setupCompany($c);
        $this->actingAs($this->user($c, 'manager'));
        $this->post('/manage/tickets', ['title' => 'خلل', 'property_id' => $d['p']->id, 'unit_id' => $d['u2']->id, 'priority' => 'low', 'status' => 'open'])->assertSessionHasErrors('unit_id');
        $this->post('/manage/tickets', ['title' => 'خلل مشترك', 'property_id' => $d['p']->id, 'priority' => 'low', 'status' => 'under_review', 'reporter_source' => 'guard', 'estimated_cost' => 120])->assertSessionHasNoErrors();
        $this->get('/manage/tickets/create')->assertOk()->assertSee('data-units-of="property_id"', false)->assertSee('data-property="'.$d['p']->id.'"', false);
        $this->get('/maintenance?show=all&scope=common')->assertOk()->assertSee('خلل مشترك');
        $this->get('/units/'.$d['u']->id.'/operations?period=year')->assertOk();
    }

    public function test_owner_trust_money_and_approval_threshold_keep_balances_honest(): void
    {
        $c = $this->company('ot'); $d = $this->setupCompany($c);
        $c->putSettings(['vouchers.approval_threshold' => 5000]);
        $acc = $this->user($c, 'accountant');
        $this->actingAs($acc);
        // Owner collection needs the owner; it is trust money, not revenue.
        $this->post('/vouchers/receipt', $this->voucher($d, 'receipt', ['kind' => 'owner_collection', 'amount' => 3000]))->assertSessionHasErrors('contact_id');
        $this->post('/vouchers/receipt', $this->voucher($d, 'receipt', ['kind' => 'owner_collection', 'amount' => 3000, 'contact_id' => $d['owner']->id, 'property_id' => $d['p']->id]))->assertSessionHasNoErrors();
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'owner_payout', 'amount' => 3500, 'contact_id' => $d['owner']->id]))->assertSessionHasErrors('amount');
        $totals = FinanceClassification::totals(LedgerEntry::where('company_id', $c->id));
        $this->assertEquals(0, $totals['revenue']);
        $this->assertEquals(3000, $totals['owner']);
        // Above the threshold an accountant's voucher waits for a manager and touches no balance.
        $this->post('/vouchers/disbursement', $this->voucher($d, 'disbursement', ['kind' => 'maintenance', 'amount' => 6000, 'property_id' => $d['p']->id]))->assertSessionHasNoErrors();
        $pending = Voucher::where('company_id', $c->id)->where('status', 'pending_approval')->firstOrFail();
        $this->assertNull($pending->ledger_entry_id);
        $this->post('/vouchers/'.$pending->id.'/approve')->assertForbidden();
        $this->actingAs($this->user($c, 'manager'));
        $this->post('/vouchers/'.$pending->id.'/approve')->assertRedirect();
        $this->assertSame('posted', $pending->fresh()->status);
        $this->assertEquals(6000, FinanceClassification::totals(LedgerEntry::where('company_id', $c->id))['expense']);
        // Advance payments stay disabled until the accounting policy is approved.
        $this->post('/vouchers/receipt', $this->voucher($d, 'receipt', ['kind' => 'advance_payment', 'amount' => 100]))->assertSessionHasErrors('kind');
    }
}
