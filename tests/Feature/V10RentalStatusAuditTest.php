<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Lease, Property, Unit};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * V10-F02 — realestate:audit-status command (dry-run default, safe --fix only).
 */
final class V10RentalStatusAuditTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $slug): Company
    {
        return Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function unit(Company $c, string $code, string $status): Unit
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار '.$code, 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        return Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => $status, 'monthly_rent' => 1000]);
    }

    private function currentLease(Company $c, Unit $u): void
    {
        $contact = Contact::create(['company_id' => $c->id, 'name' => 'مستأجر '.$u->code, 'type' => 'tenant']);
        Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $contact->id,
            'contract_number' => 'L-'.$c->id.'-'.$u->id, 'starts_on' => today()->subMonth()->toDateString(),
            'ends_on' => today()->addMonths(6)->toDateString(), 'rent_amount' => 12000, 'status' => 'active']);
    }

    public function test_dry_run_reports_without_changing_anything(): void
    {
        $c = $this->company('aud-a');
        $unit = $this->unit($c, '101', 'inactive');
        $this->currentLease($c, $unit);

        $exit = Artisan::call('realestate:audit-status');
        $this->assertSame(0, $exit);
        $this->assertStringContainsString('DRY RUN', Artisan::output());
        $this->assertSame('inactive', $unit->fresh()->status); // untouched
        $this->assertDatabaseMissing('activity_logs', ['action' => 'status_corrected']);
    }

    public function test_fix_corrects_inactive_unit_with_current_lease_and_audits(): void
    {
        $c = $this->company('aud-b');
        $unit = $this->unit($c, '102', 'inactive');
        $this->currentLease($c, $unit);

        Artisan::call('realestate:audit-status', ['--fix' => true]);
        $this->assertSame('occupied', $unit->fresh()->status);

        $log = \App\Models\ActivityLog::where('company_id', $c->id)->where('action', 'status_corrected')->where('entity_id', $unit->id)->first();
        $this->assertNotNull($log);
        $this->assertSame('inactive', $log->old_values['status']);
        $this->assertSame('occupied', $log->new_values['status']);
    }

    public function test_fix_releases_stale_occupied_unit_without_lease_evidence(): void
    {
        $c = $this->company('aud-c');
        $unit = $this->unit($c, '103', 'occupied'); // no lease at all

        Artisan::call('realestate:audit-status', ['--fix' => true]);
        $this->assertSame('available', $unit->fresh()->status);
    }

    public function test_maintenance_with_lease_is_never_rewritten_automatically(): void
    {
        $c = $this->company('aud-d');
        $unit = $this->unit($c, '104', 'maintenance');
        $this->currentLease($c, $unit);

        Artisan::call('realestate:audit-status', ['--fix' => true]);
        $this->assertSame('maintenance', $unit->fresh()->status); // report-only conflict
        $this->assertStringContainsString('مراجعة يدوية', Artisan::output());
    }

    public function test_unknown_status_is_normalized_conservatively(): void
    {
        $c = $this->company('aud-e');
        $withLease = $this->unit($c, '105', 'legacy_imported');
        $this->currentLease($c, $withLease);
        $withoutLease = $this->unit($c, '106', 'legacy_imported');

        Artisan::call('realestate:audit-status', ['--fix' => true]);
        $this->assertSame('occupied', $withLease->fresh()->status);  // lease evidence wins
        $this->assertSame('inactive', $withoutLease->fresh()->status); // parked for review, never "available" by guess
    }

    public function test_company_option_scopes_the_audit(): void
    {
        $a = $this->company('aud-f');
        $unitA = $this->unit($a, '201', 'inactive');
        $this->currentLease($a, $unitA);
        $b = $this->company('aud-g');
        $unitB = $this->unit($b, '202', 'inactive');
        $this->currentLease($b, $unitB);

        Artisan::call('realestate:audit-status', ['--company' => 'aud-f', '--fix' => true]);
        $this->assertSame('occupied', $unitA->fresh()->status);
        $this->assertSame('inactive', $unitB->fresh()->status); // other company untouched

        $this->assertSame(1, Artisan::call('realestate:audit-status', ['--company' => 'no-such-company']));
    }
}
