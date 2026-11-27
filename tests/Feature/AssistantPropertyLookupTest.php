<?php

namespace Tests\Feature;

use App\Models\{Company, Property, PropertyAccessGrant, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AssistantPropertyLookupTest extends TestCase
{
    use RefreshDatabase;

    private function company(string $slug): Company
    {
        return Company::create([
            'name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA',
            'currency' => 'SAR', 'city' => 'الدمام', 'is_active' => true,
        ]);
    }

    private function login(Company $company, string $role = 'company_admin', bool $scoped = false): User
    {
        $user = User::create([
            'company_id' => $company->id, 'name' => 'مستخدم اختبار',
            'email' => uniqid('assistant-').'@example.test',
            'password' => 'OnlyForTests.2026!', 'role' => $role,
            'is_active' => true, 'scope_properties' => $scoped,
        ]);
        $this->actingAs($user);
        return $user;
    }

    private function property(Company $company, string $name): Property
    {
        return Property::create([
            'company_id' => $company->id, 'name' => $name, 'city' => 'الدمام',
            'country_code' => 'SA', 'category' => 'mixed', 'status' => 'active',
        ]);
    }

    public function test_answers_imported_property_existence_from_real_database(): void
    {
        $company = $this->company('omar');
        $this->login($company);
        $property = $this->property($company, 'شقق سويكت');
        foreach (['A-101', 'A-102'] as $code) {
            Unit::create([
                'company_id' => $company->id, 'property_id' => $property->id,
                'code' => $code, 'type' => 'apartment', 'status' => 'inactive',
            ]);
        }
        $response = $this->postJson('/assistant/ask', ['question' => 'هل يوجد شقق سويكت لدينا؟'])
            ->assertOk()->assertJsonPath('intent', 'property_lookup');
        $answer = $response->json('answer');
        $this->assertStringContainsString('شقق سويكت', $answer);
        $this->assertStringContainsString('عدد الوحدات: 2', $answer);
        $this->assertStringContainsString('المتاحة المؤكدة: 0', $answer);
        $this->assertStringContainsString('بانتظار المراجعة: 2', $answer);
    }

    public function test_lists_names_and_distinguishes_numbered_properties(): void
    {
        $company = $this->company('list');
        $this->login($company);
        $this->property($company, 'شقق الجوهرة 1');
        $this->property($company, 'شقق الجوهرة 2');
        $list = $this->postJson('/assistant/ask', ['question' => 'ما أسماء العقارات الموجودة لدينا؟'])
            ->assertOk()->assertJsonPath('intent', 'property_list')->json('answer');
        $this->assertStringContainsString('شقق الجوهرة 1', $list);
        $this->assertStringContainsString('شقق الجوهرة 2', $list);
        $single = $this->postJson('/assistant/ask', ['question' => 'هل يوجد شقق الجوهرة 1 عندنا؟'])
            ->assertOk()->assertJsonPath('intent', 'property_lookup')->json('answer');
        $this->assertStringContainsString('شقق الجوهرة 1', $single);
        $this->assertStringNotContainsString('شقق الجوهرة 2', $single);
    }

    public function test_typo_gets_suggestion_not_fabricated_confirmation(): void
    {
        $company = $this->company('typo');
        $this->login($company);
        $this->property($company, 'شقق سويكت');
        $response = $this->postJson('/assistant/ask', ['question' => 'هل عندنا شقق سويكيت؟'])
            ->assertOk()->assertJsonPath('intent', 'property_suggestion');
        $this->assertStringContainsString('هل تقصد', $response->json('answer'));
        $this->assertStringContainsString('شقق سويكت', $response->json('answer'));
    }

    public function test_never_reveals_other_company_property(): void
    {
        $outside = $this->company('other');
        $this->property($outside, 'شقق سويكت السرية');
        $inside = $this->company('my');
        $this->login($inside);
        $response = $this->postJson('/assistant/ask', ['question' => 'هل يوجد شقق سويكت السرية لدينا؟'])
            ->assertOk()->assertJsonPath('intent', 'property_not_found');
        $this->assertStringNotContainsString('السرية', $response->json('answer'));
    }

    public function test_property_grants_control_search_and_listing(): void
    {
        $company = $this->company('restricted');
        $visible = $this->property($company, 'شقق التاج');
        $this->property($company, 'شقق سويكت');
        $viewer = $this->login($company, 'viewer', true);
        PropertyAccessGrant::create([
            'company_id' => $company->id, 'user_id' => $viewer->id,
            'property_id' => $visible->id, 'can_view_property' => true,
            'can_view_sale_price' => false, 'can_view_rent_price' => false,
            'can_edit_prices' => false,
        ]);
        $list = $this->postJson('/assistant/ask', ['question' => 'ما أسماء العقارات الموجودة لدينا؟'])
            ->assertOk()->assertJsonPath('intent', 'property_list')->json('answer');
        $this->assertStringContainsString('شقق التاج', $list);
        $this->assertStringNotContainsString('شقق سويكت', $list);
        $this->postJson('/assistant/ask', ['question' => 'هل يوجد شقق سويكت عندنا؟'])
            ->assertOk()->assertJsonPath('intent', 'property_not_found');
    }
}
