<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, FinancialAccount, Property, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V11 Phase 1 — platform page repair, role escalation fix, role-based home, searchable dropdown lookups. */
final class V11SecurityAndUiTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $slug): Company
    {
        return Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    private function user(?Company $c, string $role): User
    {
        return User::create(['company_id' => $c?->id, 'name' => $role.' '.($c?->slug ?? 'owner'), 'email' => $role.'.'.($c?->slug ?? 'owner').'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]);
    }

    public function test_platform_page_renders_companies_and_backups_for_owner_only(): void
    {
        $c = $this->company('plat');
        $this->actingAs($this->user(null, 'super_admin'));
        $this->get('/platform')->assertOk()->assertSee('إدارة الشركات والمساحات')->assertSee('شركة plat')
            ->assertSee('النسخ الاحتياطية')->assertDontSee('سلة المحذوفات');
        $this->actingAs($this->user($c, 'company_admin'));
        $this->get('/platform')->assertForbidden();
        $this->post('/platform/backups')->assertForbidden();
    }

    public function test_manager_cannot_create_or_promote_company_admin(): void
    {
        $c = $this->company('esc');
        $this->actingAs($this->user($c, 'manager'));
        $this->post('/staff', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'LongPassword123', 'password_confirmation' => 'LongPassword123', 'role' => 'company_admin'])
            ->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);

        $agent = User::create(['company_id' => $c->id, 'name' => 'a', 'email' => 'a@example.test', 'password' => 'OnlyForTests.99', 'role' => 'agent', 'is_active' => true]);
        $this->put('/staff/'.$agent->id.'/permissions', ['role' => 'company_admin'])->assertSessionHasErrors('role');
        $this->assertSame('agent', $agent->fresh()->role);
        $this->put('/staff/'.$agent->id.'/permissions', ['role' => 'accountant'])->assertSessionHasNoErrors();
        $this->assertSame('accountant', $agent->fresh()->role);
        $this->get('/staff')->assertOk()->assertDontSee('<option value="company_admin">', false);
    }

    public function test_manager_cannot_disable_or_edit_company_admin_but_admin_can_manage_staff(): void
    {
        $c = $this->company('esc2');
        $admin = $this->user($c, 'company_admin');
        $manager = $this->user($c, 'manager');
        $this->actingAs($manager);
        $this->patch('/staff/'.$admin->id.'/toggle')->assertForbidden();
        $this->put('/staff/'.$admin->id.'/permissions', ['role' => 'viewer'])->assertForbidden();
        $this->assertTrue($admin->fresh()->is_active);
        $this->assertSame('company_admin', $admin->fresh()->role);

        $this->actingAs($admin);
        $this->patch('/staff/'.$manager->id.'/toggle')->assertRedirect();
        $this->assertFalse($manager->fresh()->is_active);
        $this->post('/staff', ['name' => 'y', 'email' => 'y@example.test', 'password' => 'LongPassword123', 'password_confirmation' => 'LongPassword123', 'role' => 'company_admin'])
            ->assertSessionHasNoErrors();
    }

    public function test_staff_of_other_company_is_not_reachable(): void
    {
        $a = $this->company('sa'); $b = $this->company('sb');
        $victim = $this->user($b, 'agent');
        $this->actingAs($this->user($a, 'company_admin'));
        $this->patch('/staff/'.$victim->id.'/toggle')->assertNotFound();
        $this->get('/staff/'.$victim->id.'/permissions')->assertNotFound();
    }

    public function test_home_is_role_based_and_layout_loads_v11_assets(): void
    {
        $c = $this->company('home');
        $this->actingAs($this->user($c, 'accountant'));
        $this->get('/dashboard')->assertOk()->assertSee('سند قبض سريع')->assertSee('المستحقات الإيجارية')
            ->assertSee('asab-select.js')->assertSee('asab-v11.css')->assertSee('v11-actions', false);

        $this->actingAs($this->user($c, 'agent'));
        $this->get('/dashboard')->assertOk()->assertSee('الصيانة غير المنفذة')
            ->assertDontSee(route('quick-receipt.index'), false);

        $this->actingAs($this->user($c, 'company_admin'));
        $html = $this->get('/dashboard')->assertOk()->assertSee('الصيانة غير المنفذة')->assertSee('سند قبض سريع')->getContent();
        preg_match('/<nav class="v11-actions".*?<\/nav>/s', $html, $m);
        $count = substr_count($m[0] ?? '', '<a class="v11-action');
        $this->assertGreaterThanOrEqual(3, $count);
        $this->assertLessThanOrEqual(6, $count);
    }

    public function test_key_forms_mark_their_lists_searchable(): void
    {
        $c = $this->company('forms');
        $this->actingAs($this->user($c, 'company_admin'));
        $this->get('/leases/create')->assertOk()->assertSee('name="unit_id" required data-searchable', false)->assertSee('name="contact_id" required data-searchable', false);
        $this->get('/invoices/create')->assertOk()->assertSee('data-searchable', false);
        $this->get('/manage/units/create')->assertOk()->assertSee('data-searchable', false);
    }

    public function test_lookup_is_company_and_role_scoped(): void
    {
        $a = $this->company('la'); $b = $this->company('lb');
        $pa = Property::create(['company_id' => $a->id, 'name' => 'عمارة الإيمان', 'city' => 'الخبر', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $pb = Property::create(['company_id' => $b->id, 'name' => 'عمارة الأمل', 'city' => 'الخبر', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        Unit::create(['company_id' => $a->id, 'property_id' => $pa->id, 'code' => 'U-1', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 1]);
        Unit::create(['company_id' => $b->id, 'property_id' => $pb->id, 'code' => 'U-2', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 1]);
        Contact::create(['company_id' => $b->id, 'name' => 'عميل خارجي', 'type' => 'tenant']);
        FinancialAccount::create(['company_id' => $a->id, 'name' => 'صندوق أ', 'type' => 'cash', 'currency' => 'SAR', 'opening_balance' => 0, 'is_active' => true]);

        $this->actingAs($this->user($a, 'agent'));
        // Hamza-insensitive: "الايمان" finds "الإيمان".
        $this->getJson('/lookup/properties?q='.urlencode('الايمان'))->assertOk()->assertJsonPath('results.0.id', $pa->id)->assertJsonCount(1, 'results');
        $this->getJson('/lookup/properties?q='.urlencode('عمارة'))->assertOk()->assertJsonCount(1, 'results');
        $this->getJson('/lookup/units')->assertOk()->assertJsonCount(1, 'results')->assertJsonPath('results.0.text', 'U-1');
        $this->getJson('/lookup/contacts?q='.urlencode('خارجي'))->assertOk()->assertJsonCount(0, 'results');
        $this->getJson('/lookup/accounts')->assertForbidden();
        $this->getJson('/lookup/users')->assertNotFound();

        $this->actingAs($this->user($a, 'accountant'));
        $this->getJson('/lookup/accounts')->assertOk()->assertJsonCount(1, 'results');
    }
}
