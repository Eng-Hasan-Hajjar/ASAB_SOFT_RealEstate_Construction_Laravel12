<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, Contact, Property, SupportAccessGrant, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V11 Phase 3 — F74–F81, F89: platform owner access only by customer consent, scoped, time-boxed, logged. */
final class V11P3SupportAccessTest extends TestCase
{
    use RefreshDatabase;

    private Company $a; private Company $b; private User $owner; private User $adminA;

    protected function setUp(): void
    {
        parent::setUp();
        $this->a = Company::create(['name' => 'شركة أ', 'slug' => 'co-a', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->b = Company::create(['name' => 'شركة ب', 'slug' => 'co-b', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->owner = User::create(['name' => 'مالك المنصة', 'email' => 'owner@example.test', 'password' => 'OnlyForTests.99', 'role' => 'super_admin', 'is_active' => true]);
        $this->adminA = User::create(['company_id' => $this->a->id, 'name' => 'مدير أ', 'email' => 'admin-a@example.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]);
        Contact::create(['company_id' => $this->a->id, 'name' => 'مستأجر سري جداً', 'type' => 'tenant', 'phone' => '0559990000']);
        Property::create(['company_id' => $this->a->id, 'name' => 'عقار أ', 'city' => 'الخبر', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
    }

    private function requestAccess(string $scope = 'read_only', int $minutes = 60): SupportAccessGrant
    {
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->a->id.'/support-requests', ['reason' => 'مراجعة خطأ في الفواتير بطلب العميل', 'scope' => $scope, 'duration_minutes' => $minutes])->assertRedirect();
        return SupportAccessGrant::latest('id')->firstOrFail();
    }

    private function approve(SupportAccessGrant $g, string $scope = 'read_only', int $minutes = 60): void
    {
        $this->actingAs($this->adminA)->post('/settings/support-access/'.$g->id.'/approve', ['scope' => $scope, 'duration_minutes' => $minutes])->assertRedirect();
    }

    public function test_direct_enter_without_consent_is_refused_and_owner_console_shows_no_tenant_data(): void
    {
        $this->actingAs($this->owner);
        $this->post('/platform/companies/'.$this->a->id.'/enter')->assertForbidden();
        $this->get('/dashboard')->assertForbidden();
        $this->get('/manage/contacts')->assertForbidden();
        // Forging the session key alone gives nothing.
        $this->withSession(['platform_company_id' => $this->a->id])->get('/dashboard')->assertRedirect('/platform');
        $this->withSession(['platform_company_id' => $this->a->id])->get('/manage/contacts')->assertRedirect('/platform');
        $this->get('/platform')->assertOk()->assertSee('شركة أ')->assertDontSee('مستأجر سري جداً')->assertDontSee('0559990000');
        // A pending (not yet approved) request does not open anything either.
        $g = $this->requestAccess();
        $this->post('/platform/companies/'.$this->a->id.'/enter')->assertForbidden();
        $this->withSession(['platform_company_id' => $this->a->id, 'support_grant_id' => $g->id])->get('/dashboard')->assertRedirect('/platform');
    }

    public function test_read_only_session_reads_cannot_write_and_everything_is_logged(): void
    {
        $g = $this->requestAccess('full');
        $this->approve($g, 'read_only'); // customer narrowed the scope
        $this->assertSame('read_only', $g->fresh()->scope);
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->a->id.'/enter')->assertRedirect('/dashboard');
        $this->get('/manage/contacts')->assertOk()->assertSee('مستأجر سري جداً');
        $this->post('/manage/contacts', ['name' => 'محاولة', 'type' => 'tenant'])->assertForbidden();
        $this->put('/settings/company', ['name' => 'x'])->assertForbidden();
        $this->assertSame(1, Contact::count());
        $views = ActivityLog::where('entity_type', 'support_session')->where('entity_id', $g->id)->pluck('action')->all();
        $this->assertContains('support_start', $views);
        $this->assertContains('support_view', $views);
        $this->assertDatabaseHas('activity_logs', ['entity_id' => $g->id, 'summary' => 'GET modules.index']);
        // The customer sees the log.
        $this->post('/platform/leave')->assertRedirect('/platform');
        $this->actingAs($this->adminA)->get('/settings/support-access')->assertOk()->assertSee('GET modules.index')->assertSee('مراجعة خطأ في الفواتير');
    }

    public function test_full_scope_allows_changes_but_never_self_approval_or_platform_functions(): void
    {
        $g = $this->requestAccess('full', 30);
        $this->approve($g, 'full', 120); // cannot widen duration beyond the request
        $this->assertSame(30, $g->fresh()->duration_minutes);
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->a->id.'/enter')->assertRedirect('/dashboard');
        $this->post('/manage/contacts', ['name' => 'أضيف بالدعم', 'type' => 'tenant'])->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['entity_id' => $g->id, 'action' => 'support_action', 'summary' => 'POST modules.store']);
        // Owner (role company_admin inside the session) cannot approve support requests.
        $g2 = SupportAccessGrant::create(['company_id' => $this->a->id, 'requested_by' => $this->owner->id, 'reason' => 'طلب ثانٍ للاختبار', 'scope' => 'full', 'duration_minutes' => 60]);
        $this->post('/settings/support-access/'.$g2->id.'/approve', ['scope' => 'full', 'duration_minutes' => 60])->assertForbidden();
        $this->assertSame('pending', $g2->fresh()->status);
        // Platform-wide functions are blocked inside a support session.
        $this->post('/platform/backups')->assertForbidden();
        $this->get('/platform/backups/asab-full-x/download')->assertForbidden();
    }

    public function test_revocation_and_expiry_end_the_session_on_the_next_request(): void
    {
        $g = $this->requestAccess();
        $this->approve($g);
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->a->id.'/enter');
        $this->get('/dashboard')->assertOk();
        $this->actingAs($this->adminA)->post('/settings/support-access/'.$g->id.'/revoke')->assertRedirect();
        $this->actingAs($this->owner)->get('/dashboard')->assertRedirect('/platform');
        $this->get('/dashboard')->assertForbidden(); // session keys were cleared
        // Expiry.
        $g2 = $this->requestAccess();
        $this->approve($g2);
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->a->id.'/enter')->assertRedirect('/dashboard');
        $g2->forceFill(['expires_at' => now()->subMinute()])->save();
        $this->get('/manage/contacts')->assertRedirect('/platform');
        $this->assertSame('expired', $g2->fresh()->status);
        $this->getJson('/lookup/contacts')->assertForbidden();
    }

    public function test_a_grant_of_one_company_never_opens_another(): void
    {
        $g = $this->requestAccess();
        $this->approve($g);
        $this->actingAs($this->owner);
        $this->post('/platform/companies/'.$this->b->id.'/enter')->assertForbidden();
        $this->withSession(['platform_company_id' => $this->b->id, 'support_grant_id' => $g->id])->get('/dashboard')->assertRedirect('/platform');
    }

    public function test_only_this_companys_admin_decides(): void
    {
        $g = $this->requestAccess();
        $manager = User::create(['company_id' => $this->a->id, 'name' => 'م', 'email' => 'm@example.test', 'password' => 'OnlyForTests.99', 'role' => 'manager', 'is_active' => true]);
        $this->actingAs($manager)->get('/settings/support-access')->assertOk();
        $this->post('/settings/support-access/'.$g->id.'/approve', ['scope' => 'read_only', 'duration_minutes' => 30])->assertForbidden();
        $adminB = User::create(['company_id' => $this->b->id, 'name' => 'ب', 'email' => 'b@example.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]);
        $this->actingAs($adminB)->post('/settings/support-access/'.$g->id.'/approve', ['scope' => 'read_only', 'duration_minutes' => 30])->assertNotFound();
        $this->assertSame('pending', $g->fresh()->status);
        $this->actingAs($this->adminA)->get('/dashboard')->assertOk()->assertSee('طلب دعم فني من عصب سوفت بانتظار قراركم');
        $this->post('/settings/support-access/'.$g->id.'/deny')->assertRedirect();
        $this->assertSame('denied', $g->fresh()->status);
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->a->id.'/enter')->assertForbidden();
    }
}
