<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, LedgerEntry, Lease, LeaseInstallment, Payment, Property, Reservation, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V11 Phase 2 — F18–F24: lease term vs payment schedule, alerts, renewal conflicts, short stays. */
final class V11P2LeasesTest extends TestCase
{
    use RefreshDatabase;

    private Company $c; private Unit $u; private Contact $t;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'شركة العقود', 'slug' => 'leases-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $p = Property::create(['company_id' => $this->c->id, 'name' => 'برج', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $this->u = Unit::create(['company_id' => $this->c->id, 'property_id' => $p->id, 'code' => 'U1', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 1000]);
        $this->t = Contact::create(['company_id' => $this->c->id, 'name' => 'مستأجر', 'type' => 'tenant', 'phone' => '0551112233']);
    }

    private function as(string $role): User
    {
        $u = User::create(['company_id' => $this->c->id, 'name' => $role, 'email' => $role.uniqid().'@example.test', 'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
        $this->actingAs($u);
        return $u;
    }

    private function createLease(array $over = []): Lease
    {
        $this->post('/leases', array_merge(['unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'contract_number' => 'L-'.uniqid(),
            'starts_on' => today()->toDateString(), 'ends_on' => today()->addYears(2)->subDay()->toDateString(),
            'rent_amount' => 1000, 'billing_cycle' => 'monthly', 'status' => 'active'], $over))->assertSessionHasNoErrors();
        return Lease::latest('id')->firstOrFail();
    }

    public function test_two_year_lease_paid_monthly_gets_24_planned_installments_and_no_money_moves(): void
    {
        $this->as('manager');
        $lease = $this->createLease();
        $this->assertSame(24, $lease->installments()->count());
        $this->assertEqualsWithDelta(24000, (float) $lease->fresh()->contract_value, 0.001);
        $this->assertSame(0, Invoice::count() + Payment::count() + LedgerEntry::count());
    }

    public function test_multi_year_lease_paid_yearly_and_semiannual_cycle(): void
    {
        $this->as('manager');
        $y = $this->createLease(['rent_amount' => 12000, 'billing_cycle' => 'yearly', 'ends_on' => today()->addYears(3)->subDay()->toDateString()]);
        $this->assertSame(3, $y->installments()->count());
        $this->assertSame(today()->addYear()->toDateString(), $y->installments()->get()[1]->due_on->format('Y-m-d'));
        Lease::query()->update(['status' => 'ended', 'ends_on' => today()->subDay()->toDateString()]);
        $s = $this->createLease(['rent_amount' => 6000, 'billing_cycle' => 'semiannual', 'starts_on' => today()->addYears(4)->toDateString(), 'ends_on' => today()->addYears(5)->subDay()->toDateString()]);
        $this->assertSame(2, $s->installments()->count());
    }

    public function test_partial_last_period_is_prorated_and_flagged(): void
    {
        $this->as('manager');
        $lease = $this->createLease(['starts_on' => '2027-01-01', 'ends_on' => '2027-03-15', 'rent_amount' => 3100]);
        $rows = $lease->installments()->get();
        $this->assertCount(3, $rows);
        $this->assertEqualsWithDelta(3100 * 15 / 31, (float) $rows[2]->amount, 0.001);
        $this->assertNotNull($rows[2]->note);
    }

    public function test_custom_schedule_must_keep_contract_value_and_invoiced_rows_are_locked(): void
    {
        $this->as('manager');
        $lease = $this->createLease(['ends_on' => today()->addMonths(4)->subDay()->toDateString()]); // 4 x 1000
        $first = $lease->installments()->first();
        $this->post('/leases/'.$lease->id.'/installments/'.$first->id.'/invoice')->assertSessionHasNoErrors();
        $d = fn ($m) => today()->addMonths($m)->toDateString();
        // Wrong total → refused, nothing changed.
        $this->put('/leases/'.$lease->id.'/schedule', ['rows' => [['due_on' => $d(1), 'amount' => 2000], ['due_on' => $d(2), 'amount' => 500]]])->assertSessionHasErrors('rows');
        $this->assertSame(4, $lease->installments()->count());
        // Same total (3000 remaining) as two agreed payments → saved; invoiced row kept.
        $this->put('/leases/'.$lease->id.'/schedule', ['rows' => [['due_on' => $d(1), 'amount' => 1000], ['due_on' => $d(3), 'amount' => 2000, 'note' => 'دفعة متفق عليها']]])->assertSessionHasNoErrors();
        $rows = $lease->installments()->get();
        $this->assertCount(3, $rows);
        $this->assertSame('invoiced', $rows[0]->status);
        $this->assertEqualsWithDelta(4000, (float) $rows->sum('amount'), 0.001);
        $this->assertSame('custom', $lease->fresh()->billing_cycle);
        $this->assertEqualsWithDelta(4000, (float) $lease->fresh()->contract_value, 0.001);
        // Date outside the term → refused.
        $this->put('/leases/'.$lease->id.'/schedule', ['rows' => [['due_on' => $d(12), 'amount' => 3000]]])->assertSessionHasErrors('rows');
    }

    public function test_issuing_an_installment_creates_one_invoice_only_and_no_payment(): void
    {
        $this->as('accountant');
        $this->actingAs(User::create(['company_id' => $this->c->id, 'name' => 'm', 'email' => 'm@example.test', 'password' => 'OnlyForTests.99', 'role' => 'manager', 'is_active' => true]));
        $lease = $this->createLease();
        $this->as('accountant');
        $inst = $lease->installments()->first();
        $this->post('/leases/'.$lease->id.'/installments/'.$inst->id.'/invoice')->assertSessionHasNoErrors();
        $this->post('/leases/'.$lease->id.'/installments/'.$inst->id.'/invoice')->assertSessionHasErrors('installment');
        $this->assertSame(1, Invoice::count());
        $this->assertSame('invoiced', $inst->fresh()->status);
        $this->assertEqualsWithDelta(1000, (float) Invoice::first()->amount, 0.001);
        $this->assertSame(0, Payment::count() + LedgerEntry::count());
    }

    public function test_monthly_generator_links_the_installment_instead_of_double_billing(): void
    {
        $this->as('manager');
        $lease = $this->createLease(['starts_on' => now()->startOfMonth()->toDateString()]);
        $this->post('/billing/generate', ['month' => now()->format('Y-m')])->assertRedirect();
        $inst = $lease->installments()->first();
        $this->assertSame('invoiced', $inst->fresh()->status);
        $this->post('/leases/'.$lease->id.'/installments/'.$inst->id.'/invoice')->assertSessionHasErrors('installment');
        $this->assertSame(1, Invoice::count());
        $this->assertDatabaseHas('activity_logs', ['entity_type' => 'monthly_invoices', 'entity_id' => null]);
    }

    public function test_only_management_can_plan_schedules_and_other_companies_get_404(): void
    {
        $this->as('manager');
        $lease = $this->createLease();
        $this->as('agent');
        $this->put('/leases/'.$lease->id.'/schedule', ['rows' => [['due_on' => today()->toDateString(), 'amount' => 24000]]])->assertForbidden();
        $this->as('viewer');
        $this->post('/leases/'.$lease->id.'/installments/'.$lease->installments()->first()->id.'/invoice')->assertForbidden();
        $other = Company::create(['name' => 'x', 'slug' => 'x-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $other->id, 'name' => 'o', 'email' => 'o@example.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]));
        $this->get('/leases/'.$lease->id)->assertNotFound();
        $this->post('/leases/'.$lease->id.'/schedule')->assertNotFound();
        $this->post('/leases/'.$lease->id.'/renew', [])->assertNotFound();
    }

    public function test_payment_after_expiry_never_extends_the_lease_and_alert_shows(): void
    {
        $this->as('company_admin');
        $lease = Lease::create(['company_id' => $this->c->id, 'unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'contract_number' => 'OLD-1',
            'starts_on' => today()->subYear()->toDateString(), 'ends_on' => today()->subDays(3)->toDateString(), 'rent_amount' => 1000, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $inv = Invoice::create(['company_id' => $this->c->id, 'lease_id' => $lease->id, 'contact_id' => $this->t->id, 'number' => 'I-OLD', 'issued_on' => today()->subMonth()->toDateString(), 'due_on' => today()->subMonth()->toDateString(), 'amount' => 1000, 'status' => 'unpaid']);
        $cash = FinancialAccount::create(['company_id' => $this->c->id, 'name' => 'ص', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        $this->post('/invoices/'.$inv->id.'/payments', ['amount' => 1000, 'paid_on' => today()->toDateString(), 'method' => 'cash', 'financial_account_id' => $cash->id])->assertSessionHasNoErrors();
        $this->assertSame(today()->subDays(3)->toDateString(), (string) $lease->fresh()->ends_on);
        $this->assertSame('ended', $lease->fresh()->effective_status);
        $this->assertSame(0, Lease::where('renewed_from_id', $lease->id)->count());
        $this->get('/leases?alert=expired_open')->assertOk()->assertSee('OLD-1')->assertSee('استمرار الدفع لا يُعد تجديداً');
        $this->get('/leases/'.$lease->id)->assertOk()->assertSee('استمرار الدفع لا يمدد العقد تلقائياً');
    }

    public function test_renewal_is_blocked_by_a_confirmed_booking_of_the_next_guest(): void
    {
        $this->as('manager');
        $lease = $this->createLease(['ends_on' => today()->addMonths(2)->subDay()->toDateString()]);
        $next = today()->addMonths(2);
        Reservation::create(['company_id' => $this->c->id, 'unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'reference' => 'R1',
            'check_in' => $next->copy()->addDays(10)->toDateString(), 'check_out' => $next->copy()->addDays(15)->toDateString(), 'total_price' => 500, 'status' => 'confirmed']);
        $payload = ['contract_number' => 'REN-1', 'starts_on' => $next->toDateString(), 'ends_on' => $next->copy()->addYear()->toDateString(),
            'rent_amount' => 1100, 'billing_cycle' => 'monthly'];
        $this->post('/leases/'.$lease->id.'/renew', $payload + ['status' => 'active'])->assertSessionHasErrors('unit_id');
        $this->post('/leases/'.$lease->id.'/renew', $payload + ['status' => 'draft'])->assertSessionHasErrors('starts_on');
        $this->assertSame(1, Lease::count());
        // Renewal ending before the booking → allowed and linked.
        $this->post('/leases/'.$lease->id.'/renew', ['contract_number' => 'REN-2', 'starts_on' => $next->toDateString(), 'ends_on' => $next->copy()->addDays(9)->toDateString(),
            'rent_amount' => 300, 'billing_cycle' => 'monthly', 'status' => 'active'])->assertSessionHasNoErrors();
        $this->assertSame($lease->id, Lease::where('contract_number', 'REN-2')->first()->renewed_from_id);
        // Overlapping the original term → refused by validation.
        $this->post('/leases/'.$lease->id.'/renew', ['contract_number' => 'REN-3', 'starts_on' => today()->toDateString(), 'ends_on' => today()->addMonth()->toDateString(),
            'rent_amount' => 300, 'billing_cycle' => 'monthly', 'status' => 'draft'])->assertSessionHasErrors('starts_on');
    }

    public function test_closing_a_lease_cancels_future_installments_without_deleting_them(): void
    {
        $this->as('manager');
        $lease = $this->createLease(['starts_on' => today()->subMonths(2)->toDateString()]);
        $before = LeaseInstallment::where('lease_id', $lease->id)->count();
        $this->assertSame(26, $before); // two months ago → two years ahead
        $this->patch('/leases/'.$lease->id.'/close')->assertRedirect();
        $this->assertSame($before, LeaseInstallment::where('lease_id', $lease->id)->count());
        $this->assertSame(0, LeaseInstallment::where('lease_id', $lease->id)->where('status', 'scheduled')->where('due_on', '>', today()->toDateString())->count());
        $this->assertGreaterThan(0, LeaseInstallment::where('lease_id', $lease->id)->where('status', 'cancelled')->count());
    }

    public function test_short_stay_check_in_check_out_and_early_departure_frees_the_unit(): void
    {
        $this->as('agent');
        $r = Reservation::create(['company_id' => $this->c->id, 'unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'reference' => 'S1',
            'check_in' => today()->subDay()->toDateString(), 'check_out' => today()->addDays(5)->toDateString(), 'total_price' => 900, 'status' => 'confirmed']);
        $future = Reservation::create(['company_id' => $this->c->id, 'unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'reference' => 'S2',
            'check_in' => today()->addDays(10)->toDateString(), 'check_out' => today()->addDays(12)->toDateString(), 'total_price' => 300, 'status' => 'confirmed']);
        $this->post('/reservations/'.$future->id.'/check-in')->assertSessionHasErrors('status');
        $this->post('/reservations/'.$r->id.'/check-out')->assertSessionHasErrors('status');
        $this->post('/reservations/'.$r->id.'/check-in')->assertSessionHasNoErrors();
        $this->get('/reservations?view=in_house')->assertOk()->assertSee('S1');
        $this->get('/reservations?view=upcoming')->assertOk()->assertSee('S2')->assertDontSee('>S1<', false);
        $this->post('/reservations/'.$r->id.'/check-out')->assertSessionHasNoErrors();
        $r->refresh();
        $this->assertSame('completed', $r->status);
        $this->assertSame(today()->toDateString(), $r->check_out->format('Y-m-d'));
        // Unit is free from today: a new confirmed booking starting today is accepted.
        $this->post('/reservations', ['unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'check_in' => today()->toDateString(),
            'check_out' => today()->addDays(2)->toDateString(), 'total_price' => 200, 'status' => 'confirmed'])->assertSessionHasNoErrors();
        // But a booking over the future guest's stay is still refused.
        $this->post('/reservations', ['unit_id' => $this->u->id, 'contact_id' => $this->t->id, 'check_in' => today()->addDays(11)->toDateString(),
            'check_out' => today()->addDays(13)->toDateString(), 'total_price' => 200, 'status' => 'confirmed'])->assertSessionHasErrors('unit_id');
    }
}
