<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, Contact, Invoice, Lease, Property, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V10-F04 — Recycle bin & deletion protection.
 */
final class V10RecycleBinTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $slug, string $role = 'company_admin'): Company
    {
        $c = Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم '.$slug, 'email' => $slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]));
        return $c;
    }

    private function propertyWithUnit(Company $c, string $code = '101'): array
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار '.$code, 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 1000]);
        return [$p, $u];
    }

    private function currentLease(Company $c, Unit $u, ?Contact $contact = null): Lease
    {
        $contact ??= Contact::create(['company_id' => $c->id, 'name' => 'مستأجر اختبار', 'type' => 'tenant']);
        return Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $contact->id,
            'contract_number' => 'L-'.$u->id, 'starts_on' => today()->subMonth()->toDateString(),
            'ends_on' => today()->addMonths(6)->toDateString(), 'rent_amount' => 12000, 'status' => 'active']);
    }

    public function test_soft_delete_moves_property_to_recycle_bin_and_audits(): void
    {
        $c = $this->workspace('bin-a');
        [$p, $u] = $this->propertyWithUnit($c);

        $this->delete('/manage/properties/'.$p->id)->assertRedirect();
        $this->assertSoftDeleted('properties', ['id' => $p->id]);
        $this->assertDatabaseHas('activity_logs', ['company_id' => $c->id, 'action' => 'deleted', 'entity_type' => 'properties', 'entity_id' => $p->id]);

        $this->get('/trash')->assertOk()->assertSee('عقار 101');
    }

    public function test_delete_is_blocked_when_unit_has_current_lease(): void
    {
        $c = $this->workspace('bin-b');
        [$p, $u] = $this->propertyWithUnit($c);
        $this->currentLease($c, $u);

        $this->delete('/manage/units/'.$u->id)->assertSessionHasErrors();
        $this->assertDatabaseHas('units', ['id' => $u->id, 'deleted_at' => null]); // NOT trashed

        // The parent property is protected too (lease evidence aggregates to the property).
        $this->delete('/manage/properties/'.$p->id)->assertSessionHasErrors();
        $this->assertDatabaseHas('properties', ['id' => $p->id, 'deleted_at' => null]);
    }

    public function test_delete_is_blocked_when_contact_has_open_invoice(): void
    {
        $c = $this->workspace('bin-c');
        [$p, $u] = $this->propertyWithUnit($c);
        $contact = Contact::create(['company_id' => $c->id, 'name' => 'عميل فاتورة', 'type' => 'tenant']);
        $lease = $this->currentLease($c, $u, $contact);
        Invoice::create(['company_id' => $c->id, 'lease_id' => $lease->id, 'contact_id' => $contact->id,
            'number' => 'INV-1', 'issued_on' => today()->toDateString(), 'due_on' => today()->addDays(10)->toDateString(),
            'amount' => 1000, 'status' => 'unpaid']);

        $this->delete('/manage/contacts/'.$contact->id)->assertSessionHasErrors();
        $this->assertDatabaseHas('contacts', ['id' => $contact->id, 'deleted_at' => null]);
    }

    public function test_restore_returns_record_and_audits(): void
    {
        $c = $this->workspace('bin-d');
        [$p, $u] = $this->propertyWithUnit($c);
        $this->delete('/manage/units/'.$u->id);
        $this->assertSoftDeleted('units', ['id' => $u->id]);

        $this->post('/trash/units/'.$u->id.'/restore')->assertRedirect();
        $this->assertDatabaseHas('units', ['id' => $u->id, 'deleted_at' => null, 'deleted_by' => null]);
        $this->assertDatabaseHas('activity_logs', ['company_id' => $c->id, 'action' => 'restored', 'entity_type' => 'units', 'entity_id' => $u->id]);
    }

    public function test_restore_is_blocked_while_parent_property_is_trashed(): void
    {
        $c = $this->workspace('bin-e');
        [$p, $u] = $this->propertyWithUnit($c);
        $this->delete('/manage/units/'.$u->id);
        $this->delete('/manage/properties/'.$p->id);

        $this->post('/trash/units/'.$u->id.'/restore')->assertSessionHasErrors();
        $this->assertSoftDeleted('units', ['id' => $u->id]); // still trashed

        // Restore the parent first, then the unit succeeds.
        $this->post('/trash/properties/'.$p->id.'/restore');
        $this->post('/trash/units/'.$u->id.'/restore');
        $this->assertDatabaseHas('units', ['id' => $u->id, 'deleted_at' => null]);
    }

    public function test_purge_requires_company_admin_and_exact_typed_name(): void
    {
        $c = $this->workspace('bin-f');
        $contact = Contact::create(['company_id' => $c->id, 'name' => 'عميل قديم', 'type' => 'owner']);
        $this->delete('/manage/contacts/'.$contact->id);
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);

        // Wrong typed name → still there.
        $this->delete('/trash/contacts/'.$contact->id, ['confirm_name' => 'اسم مختلف'])->assertSessionHasErrors();
        $this->assertNotNull(Contact::withTrashed()->find($contact->id));

        // Exact name → permanently gone, audited.
        $this->delete('/trash/contacts/'.$contact->id, ['confirm_name' => 'عميل قديم'])->assertRedirect();
        $this->assertNull(Contact::withTrashed()->find($contact->id));
        $this->assertDatabaseHas('activity_logs', ['company_id' => $c->id, 'action' => 'purged', 'entity_type' => 'contacts']);
    }

    public function test_manager_cannot_purge_and_unauthorized_roles_cannot_delete_or_view_trash(): void
    {
        $c = $this->workspace('bin-g', 'manager');
        $contact = Contact::create(['company_id' => $c->id, 'name' => 'عميل المدير', 'type' => 'tenant']);
        $this->delete('/manage/contacts/'.$contact->id); // manager may soft-delete
        $this->assertSoftDeleted('contacts', ['id' => $contact->id]);
        $this->delete('/trash/contacts/'.$contact->id, ['confirm_name' => 'عميل المدير'])->assertForbidden(); // but never purge

        $viewerCompany = $this->workspace('bin-h', 'viewer');
        $this->get('/trash')->assertForbidden();
        [$p] = $this->propertyWithUnit($viewerCompany, '701');
        $this->delete('/manage/properties/'.$p->id)->assertForbidden();
    }

    public function test_cross_company_records_are_invisible_and_untouchable(): void
    {
        $a = $this->workspace('bin-i');
        [$pa, $ua] = $this->propertyWithUnit($a, 'A1');

        $b = Company::create(['name' => 'شركة أخرى', 'slug' => 'bin-j', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $ub = Unit::create(['company_id' => $b->id, 'property_id' => Property::create(['company_id' => $b->id, 'name' => 'عقار ب', 'city' => 'جدة', 'country_code' => 'SA', 'category' => 'mixed', 'status' => 'active'])->id,
            'code' => 'B1', 'type' => 'shop', 'status' => 'available', 'monthly_rent' => 500]);
        $ub->delete(); // trashed in company B

        // Company A admin cannot see B's trashed unit nor restore/purge it (404, not data leak).
        $this->get('/trash')->assertOk()->assertDontSee('B1');
        $this->post('/trash/units/'.$ub->id.'/restore')->assertNotFound();
        $this->delete('/trash/units/'.$ub->id, ['confirm_name' => 'B1'])->assertNotFound();
        $this->delete('/manage/units/'.$ub->id)->assertNotFound();
    }
}
