<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Invoice, LedgerEntry, Lease, MaintenanceTicket, MaintenanceTicketEvent, Payment, Property, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** V11 Phase 2 — F25–F30: maintenance workflow, phone portal with verification, optional modules. */
final class V11P2MaintenanceTest extends TestCase
{
    use RefreshDatabase;

    private Company $c; private Property $p; private Unit $u; private Contact $t; private Lease $l;

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('mp-ip:127.0.0.1');
        $this->c = Company::create(['name' => 'شركة الصيانة', 'slug' => 'mnt-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        [$this->p, $this->u, $this->t, $this->l] = $this->tenancy($this->c, 'A-1', 'C-100', '+966 55 123 4567');
    }

    private function tenancy(Company $c, string $code, string $contract, string $phone, ?Property $p = null): array
    {
        $p ??= Property::create(['company_id' => $c->id, 'name' => 'عمارة '.$code, 'city' => 'الخبر', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $t = Contact::create(['company_id' => $c->id, 'name' => 'ساكن '.$code, 'type' => 'tenant', 'phone' => $phone]);
        $l = Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $t->id, 'contract_number' => $contract,
            'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 1000, 'status' => 'active']);
        return [$p, $u, $t, $l];
    }

    private function as(string $role, ?Company $c = null): User
    {
        $c ??= $this->c;
        $u = User::create(['company_id' => $c->id, 'name' => $role, 'email' => $role.uniqid().'@example.test', 'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
        $this->actingAs($u);
        return $u;
    }

    public function test_ticket_lifecycle_is_logged_and_never_creates_charges(): void
    {
        $agent = $this->as('agent');
        $this->post('/manage/tickets', ['title' => 'تسريب مياه', 'property_id' => $this->p->id, 'unit_id' => $this->u->id, 'contact_id' => $this->t->id,
            'priority' => 'high', 'status' => 'open'])->assertRedirect();
        $ticket = MaintenanceTicket::firstOrFail();
        $this->assertStringStartsWith('MT-', $ticket->reference);
        $this->assertFalse($ticket->is_billable);
        $this->patch('/maintenance/'.$ticket->id, ['status' => 'in_progress', 'assigned_to' => $agent->id, 'event_note' => 'تم إرسال الفني'])->assertSessionHasNoErrors();
        $this->patch('/maintenance/'.$ticket->id, ['status' => 'resolved', 'assigned_to' => $agent->id])->assertSessionHasNoErrors();
        $this->patch('/maintenance/'.$ticket->id, ['status' => 'closed', 'assigned_to' => $agent->id])->assertSessionHasNoErrors();
        $events = MaintenanceTicketEvent::where('maintenance_ticket_id', $ticket->id)->pluck('event')->all();
        $this->assertSame(['created', 'status', 'assigned', 'status', 'status'], $events);
        $this->assertSame('تم إرسال الفني', MaintenanceTicketEvent::where('event', 'status')->first()->note);
        $this->assertNotNull($ticket->fresh()->closed_at);
        // Re-opening a closed ticket is management only.
        $this->patch('/maintenance/'.$ticket->id, ['status' => 'in_progress'])->assertForbidden();
        $this->get('/maintenance/'.$ticket->id)->assertOk()->assertSee('سجل النشاط')->assertSee('صيانة اعتيادية مجانية');
        $this->assertSame(0, Invoice::count() + Payment::count() + LedgerEntry::count());
    }

    public function test_board_respects_roles_scope_and_company(): void
    {
        MaintenanceTicket::create(['company_id' => $this->c->id, 'property_id' => $this->p->id, 'title' => 'مكيف', 'priority' => 'urgent', 'status' => 'open']);
        $this->as('viewer');
        $this->get('/maintenance')->assertOk()->assertSee('مكيف');
        $id = MaintenanceTicket::first()->id;
        $this->patch('/maintenance/'.$id, ['status' => 'closed'])->assertForbidden();
        $this->as('accountant');
        $this->get('/maintenance')->assertForbidden();
        $this->get('/dashboard')->assertOk()->assertDontSee('طلبات صيانة بانتظار التنفيذ');
        $other = Company::create(['name' => 'o', 'slug' => 'o-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->as('company_admin', $other);
        $this->get('/maintenance')->assertOk()->assertDontSee('مكيف');
        $this->get('/maintenance/'.$id)->assertNotFound();
        $this->patch('/maintenance/'.$id, ['status' => 'closed'])->assertNotFound();
    }

    public function test_portal_is_off_by_default(): void
    {
        $this->get('/c/mnt-co/maintenance')->assertNotFound();
        $this->post('/c/mnt-co/maintenance/verify', ['phone' => '0551234567', 'contract_number' => 'C-100'])->assertNotFound();
    }

    public function test_portal_verifies_phone_and_contract_before_revealing_anything(): void
    {
        $this->c->putSettings(['maintenance_portal' => true]);
        $this->get('/c/mnt-co/maintenance')->assertOk()->assertDontSee('A-1');
        // Right phone, wrong contract → generic message, no unit shown.
        $this->from('/c/mnt-co/maintenance')->post('/c/mnt-co/maintenance/verify', ['phone' => '0551234567', 'contract_number' => 'WRONG'])
            ->assertSessionHasErrors('phone');
        $this->get('/c/mnt-co/maintenance')->assertDontSee('A-1');
        // Submitting without verification is refused.
        $this->post('/c/mnt-co/maintenance', ['title' => 'x', 'priority' => 'medium'])->assertRedirect('/c/mnt-co/maintenance');
        $this->assertSame(0, MaintenanceTicket::count());
        // Local format of the same number + contract → verified; unit shown; request recorded for that tenant.
        $this->post('/c/mnt-co/maintenance/verify', ['phone' => '055 123 4567', 'contract_number' => 'c-100'])->assertRedirect('/c/mnt-co/maintenance');
        $this->get('/c/mnt-co/maintenance')->assertOk()->assertSee('A-1');
        $this->post('/c/mnt-co/maintenance', ['title' => 'انقطاع كهرباء', 'description' => 'المطبخ', 'priority' => 'urgent'])->assertRedirect();
        $t = MaintenanceTicket::firstOrFail();
        $this->assertSame([$this->t->id, $this->u->id, $this->l->id, 'phone_portal', 'open', false], [$t->contact_id, $t->unit_id, $t->lease_id, $t->source, $t->status, $t->is_billable]);
        $this->assertSame(0, Invoice::count() + Payment::count() + LedgerEntry::count());
        // Session is single-use.
        $this->post('/c/mnt-co/maintenance', ['title' => 'مرة ثانية', 'priority' => 'medium'])->assertRedirect('/c/mnt-co/maintenance');
        $this->assertSame(1, MaintenanceTicket::count());
    }

    public function test_one_phone_with_several_units_is_disambiguated_by_contract_number(): void
    {
        $this->c->putSettings(['maintenance_portal' => true]);
        [, $u2, , $l2] = $this->tenancy($this->c, 'B-2', 'C-200', '0551234567');
        $this->post('/c/mnt-co/maintenance/verify', ['phone' => '0551234567', 'contract_number' => 'C-200'])->assertRedirect();
        $this->get('/c/mnt-co/maintenance')->assertSee('B-2')->assertDontSee('A-1');
        $this->post('/c/mnt-co/maintenance', ['title' => 'باب', 'priority' => 'medium']);
        $this->assertSame($u2->id, MaintenanceTicket::first()->unit_id);
    }

    public function test_portal_cannot_cross_companies_and_is_rate_limited(): void
    {
        $this->c->putSettings(['maintenance_portal' => true]);
        $other = Company::create(['name' => 'o', 'slug' => 'other-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $other->putSettings(['maintenance_portal' => true]);
        $this->post('/c/other-co/maintenance/verify', ['phone' => '0551234567', 'contract_number' => 'C-100'])->assertSessionHasErrors('phone');
        for ($i = 0; $i < 4; $i++) $this->post('/c/mnt-co/maintenance/verify', ['phone' => '0551234567', 'contract_number' => 'NO-'.$i]);
        $this->post('/c/mnt-co/maintenance/verify', ['phone' => '0551234567', 'contract_number' => 'C-100'])->assertSessionHasErrors('phone');
        $this->assertStringContainsString('محاولات كثيرة', session('errors')->first('phone'));
    }

    public function test_switching_off_construction_hides_it_keeps_history_and_leaves_maintenance_working(): void
    {
        $admin = $this->as('company_admin');
        $this->post('/manage/contractors', ['name' => 'مقاول قديم'])->assertRedirect();
        $this->put('/settings/modules', ['lease_alert_days' => 30, 'crm' => 1])->assertRedirect();
        $this->assertFalse($this->c->fresh()->moduleEnabled('construction'));
        $this->get('/dashboard')->assertOk()->assertDontSee('/manage/projects', false)->assertSee(route('maintenance.index'), false);
        $this->get('/manage/contractors')->assertOk()->assertSee('مقاول قديم');
        $this->post('/manage/contractors', ['name' => 'جديد'])->assertForbidden();
        $this->get('/manage/contractors/create')->assertForbidden();
        $this->post('/manage/tickets', ['title' => 'صيانة مستمرة', 'property_id' => $this->p->id, 'priority' => 'low', 'status' => 'open'])->assertRedirect();
        $this->assertSame(1, MaintenanceTicket::count());
        // Manager cannot change module settings.
        $this->as('manager');
        $this->put('/settings/modules', ['lease_alert_days' => 30, 'construction' => 1])->assertForbidden();
        $this->assertFalse($this->c->fresh()->moduleEnabled('construction'));
    }
}
