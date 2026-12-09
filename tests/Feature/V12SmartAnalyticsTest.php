<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Invoice, LedgerEntry, Lease, OperationalAlert, Payment, Property, PropertyAccessGrant, Reservation, Unit, User};
use App\Services\Analytics\{AnalyticsContext, SmartAnalyticsService, SmartInsightService};
use App\Services\OperationalAlertGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

final class V12SmartAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $slug = 'v12'): Company
    {
        return Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function user(Company $company, string $role = 'company_admin'): User
    {
        return User::create(['company_id' => $company->id, 'name' => $role, 'email' => uniqid($role).'@example.test', 'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    private function property(Company $company, string $name = 'عقار V12'): Property
    {
        return Property::create(['company_id' => $company->id, 'name' => $name, 'city' => 'الرياض', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
    }

    private function unit(Company $company, Property $property, string $code, string $status = 'available'): Unit
    {
        return Unit::create(['company_id' => $company->id, 'property_id' => $property->id, 'code' => $code, 'type' => 'apartment', 'monthly_rent' => 1000, 'status' => $status]);
    }

    private function lease(Company $company, Unit $unit, ?Contact $contact = null): Lease
    {
        $contact ??= Contact::create(['company_id' => $company->id, 'name' => 'مستأجر '.$unit->code, 'type' => 'tenant']);
        return Lease::create(['company_id' => $company->id, 'unit_id' => $unit->id, 'contact_id' => $contact->id, 'contract_number' => 'L-'.$unit->code,
            'starts_on' => today()->subMonth()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'rent_amount' => 1000, 'billing_cycle' => 'monthly', 'status' => 'active']);
    }

    private function invoice(Company $company, Lease $lease, array $overrides = []): Invoice
    {
        return Invoice::create(array_merge(['company_id' => $company->id, 'lease_id' => $lease->id, 'contact_id' => $lease->contact_id,
            'number' => 'INV-'.uniqid(), 'issued_on' => today()->subMonth()->toDateString(), 'due_on' => today()->subDays(3)->toDateString(), 'amount' => 1000, 'status' => 'unpaid'], $overrides));
    }

    private function context(Company $company, User $user, array $query = []): AnalyticsContext
    {
        $this->actingAs($user);
        return AnalyticsContext::fromRequest(Request::create('/analytics', 'GET', $query), $company->id, $user);
    }

    public function test_available_units_use_occupancy_scope_and_real_module_filter(): void
    {
        $c = $this->company(); $admin = $this->user($c); $p = $this->property($c);
        $available = $this->unit($c, $p, 'AV-1');
        $occupied = $this->unit($c, $p, 'OC-1'); $this->lease($c, $occupied);
        $reserved = $this->unit($c, $p, 'RS-1');
        $contact = Contact::create(['company_id' => $c->id, 'name' => 'نزيل', 'type' => 'tenant']);
        Reservation::create(['company_id' => $c->id, 'unit_id' => $reserved->id, 'contact_id' => $contact->id, 'reference' => 'R-1',
            'check_in' => today()->subDay()->toDateString(), 'check_out' => today()->addDays(3)->toDateString(), 'total_price' => 500, 'status' => 'confirmed']);
        $this->unit($c, $p, 'IN-1', 'inactive'); $this->unit($c, $p, 'MT-1', 'maintenance');
        $groups = (new SmartAnalyticsService($this->context($c, $admin)))->groups();
        $unitGroup = collect($groups)->firstWhere('key', 'units');
        $metrics = collect($unitGroup['metrics'])->keyBy('label');
        $this->assertSame(1, $metrics['الوحدات المتاحة']['value']);
        $this->assertStringContainsString('f%5Bstatus%5D=available', $metrics['الوحدات المتاحة']['url']);
        $this->actingAs($admin)->get('/manage/units?'.http_build_query(['f' => ['status' => 'available']]))
            ->assertOk()->assertSee('AV-1')->assertDontSee('OC-1')->assertDontSee('RS-1')->assertDontSee('IN-1')->assertDontSee('MT-1');
        $unitGroups = (new SmartAnalyticsService($this->context($c, $admin, ['unit_id' => $available->id])))->groups();
        $unitMetrics = collect(collect($unitGroups)->firstWhere('key', 'units')['metrics'])->keyBy('label');
        $this->assertStringContainsString('unit_scope='.$available->id, $unitMetrics['الوحدات المتاحة']['url']);
        $this->get($unitMetrics['الوحدات المتاحة']['url'])->assertOk()->assertSee('AV-1')->assertDontSee('OC-1');
    }

    public function test_financial_analytics_are_hidden_from_agent_and_viewer(): void
    {
        $c = $this->company(); $agent = $this->user($c, 'agent');
        $this->actingAs($agent)->get('/analytics')->assertOk()->assertDontSee('الفواتير والتحصيل والتدفق');
        $this->get('/analytics/finance')->assertForbidden();
        $viewer = $this->user($c, 'viewer');
        $this->actingAs($viewer)->get('/analytics')->assertOk()->assertDontSee('الفواتير والتحصيل والتدفق');
        $this->get('/analytics/collections')->assertForbidden();
    }

    public function test_tenant_and_property_scope_cannot_be_changed_by_query_string(): void
    {
        $a = $this->company('scope-a'); $b = $this->company('scope-b');
        $pa = $this->property($a, 'سري للشركة أ'); $ua = $this->unit($a, $pa, 'SECRET-A');
        $adminB = $this->user($b);
        $this->actingAs($adminB)->get('/analytics?property_id='.$pa->id)->assertSessionHasErrors('property_id');
        $this->actingAs($adminB)->get('/analytics')->assertOk()->assertDontSee('SECRET-A')->assertDontSee('سري للشركة أ');
        $agent = $this->user($a, 'agent'); $agent->update(['scope_properties' => true]);
        $allowed = $this->property($a, 'المخول');
        PropertyAccessGrant::create(['company_id' => $a->id, 'user_id' => $agent->id, 'property_id' => $allowed->id,
            'can_view_property' => true, 'can_view_sale_price' => false, 'can_view_rent_price' => false, 'can_edit_prices' => false]);
        $this->actingAs($agent)->get('/analytics?property_id='.$pa->id)->assertNotFound();
    }

    public function test_transfers_are_excluded_from_cash_flow_and_void_invoices_from_collection_denominator(): void
    {
        $c = $this->company(); $admin = $this->user($c); $p = $this->property($c); $u = $this->unit($c, $p, 'FIN-1'); $lease = $this->lease($c, $u);
        $account = FinancialAccount::create(['company_id' => $c->id, 'name' => 'الصندوق', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);
        foreach ([['in', 100, null], ['out', 40, null], ['in', 9000, 'transfer-x'], ['out', 9000, 'transfer-x']] as [$direction, $amount, $group]) {
            LedgerEntry::create(['company_id' => $c->id, 'financial_account_id' => $account->id, 'posted_on' => today()->toDateString(), 'direction' => $direction,
                'category' => $group ? 'transfer' : 'general', 'amount' => $amount, 'property_id' => $p->id, 'transfer_group' => $group]);
        }
        $scope = $this->context($c, $admin);
        $summary = (new SmartAnalyticsService($scope))->financialSummary();
        $this->assertSame(100.0, $summary['income']); $this->assertSame(40.0, $summary['expense']); $this->assertSame(60.0, $summary['net']);
        $void = $this->invoice($c, $lease, ['status' => 'void', 'due_on' => today()->toDateString()]);
        $unpaid = $this->invoice($c, $lease, ['status' => 'unpaid', 'due_on' => today()->toDateString()]);
        $this->actingAs($admin)->get('/invoices?'.http_build_query(['status' => 'collectable', 'due_from' => today()->toDateString(), 'due_to' => today()->toDateString()]))
            ->assertOk()->assertSee($unpaid->number)->assertDontSee($void->number);
        Payment::create(['company_id' => $c->id, 'invoice_id' => $unpaid->id, 'amount' => 500, 'paid_on' => today()->toDateString(), 'method' => 'cash']);
        $groups = (new SmartAnalyticsService($scope))->groups();
        $financeMetrics = collect(collect($groups)->firstWhere('key', 'finance')['metrics'])->keyBy('label');
        $this->assertSame(50.0, $financeMetrics['نسبة تحصيل المستحق']['value']);
    }

    public function test_open_balance_is_clamped_per_invoice_not_across_the_whole_ledger(): void
    {
        $c = $this->company('balance-v12'); $admin = $this->user($c); $p = $this->property($c);
        $lease = $this->lease($c, $this->unit($c, $p, 'BAL-1'));
        $overpaid = $this->invoice($c, $lease, ['amount' => 1000, 'status' => 'partially_paid']);
        $open = $this->invoice($c, $lease, ['amount' => 1000, 'status' => 'partially_paid']);
        Payment::create(['company_id' => $c->id, 'invoice_id' => $overpaid->id, 'amount' => 1500, 'paid_on' => today()->toDateString(), 'method' => 'cash']);
        Payment::create(['company_id' => $c->id, 'invoice_id' => $open->id, 'amount' => 250, 'paid_on' => today()->toDateString(), 'method' => 'cash']);
        $service = new SmartAnalyticsService($this->context($c, $admin));
        $this->assertSame(750.0, $service->invoiceBalance(\App\Models\Invoice::where('company_id', $c->id)->whereIn('status', ['unpaid', 'partially_paid'])));
    }

    public function test_alerts_are_deduplicated_per_company_and_read_state_is_per_user(): void
    {
        $c = $this->company(); $admin = $this->user($c); $manager = $this->user($c, 'manager');
        $p = $this->property($c); $u = $this->unit($c, $p, 'AL-1'); $invoice = $this->invoice($c, $this->lease($c, $u));
        $generator = app(OperationalAlertGenerator::class);
        $generator->generateCompany($c); $generator->generateCompany($c);
        $this->assertSame(1, OperationalAlert::where('company_id', $c->id)->where('type', 'invoice_overdue')->count());
        $alert = OperationalAlert::where('company_id', $c->id)->where('type', 'invoice_overdue')->firstOrFail();
        $this->actingAs($admin)->patch('/notifications/'.$alert->id.'/read')->assertRedirect();
        $this->assertSame(0, \App\Http\Controllers\NotificationCenterController::unreadCount($c->id, $admin));
        $this->assertSame(1, \App\Http\Controllers\NotificationCenterController::unreadCount($c->id, $manager));
        $invoice->update(['status' => 'paid']); $generator->generateCompany($c);
        $this->assertSame('resolved', $alert->fresh()->status);
    }

    public function test_financial_alerts_are_not_visible_to_agents_or_across_companies(): void
    {
        $c = $this->company(); $agent = $this->user($c, 'agent');
        $p = $this->property($c); $u = $this->unit($c, $p, 'PRIV-1'); $this->invoice($c, $this->lease($c, $u));
        app(OperationalAlertGenerator::class)->generateCompany($c);
        $alert = OperationalAlert::where('company_id', $c->id)->where('financial', true)->firstOrFail();
        $this->actingAs($agent)->get('/notifications')->assertOk()->assertDontSee($alert->title);
        $this->patch('/notifications/'.$alert->id.'/read')->assertForbidden();
        $other = $this->company('other-alert'); $this->actingAs($this->user($other))->patch('/notifications/'.$alert->id.'/read')->assertNotFound();
    }

    public function test_empty_analysis_is_explicit_and_does_not_invent_utility_conclusions(): void
    {
        $c = $this->company('empty-v12'); $admin = $this->user($c);
        $result = (new SmartInsightService($this->context($c, $admin)))->analyze();
        $this->assertFalse($result['has_data']); $this->assertSame([], $result['insights']);
        $this->assertSame('لا تتوفر بيانات كافية لإصدار تحليل موثوق حالياً', $result['empty_message']);
    }

    public function test_dynamic_manifest_contains_only_company_branding(): void
    {
        $c = $this->company('pwa-v12'); $c->putSettings(['branding.app_name' => 'تطبيق الاختبار']); $admin = $this->user($c);
        $response = $this->actingAs($admin)->get('/app-manifest.webmanifest')->assertOk()
            ->assertJsonPath('name', 'عصب سوفت — تطبيق الاختبار')->assertJsonPath('dir', 'rtl')->assertJsonMissingPath('company_id');
        $cacheControl = $response->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
    }
}
