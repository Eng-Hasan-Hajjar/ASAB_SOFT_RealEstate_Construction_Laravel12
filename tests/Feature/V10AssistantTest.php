<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Lease, Property, Unit, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V10-F08 — Local assistant: new occupancy intents, real answers, trashed-data exclusion.
 */
final class V10AssistantTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $slug, string $role = 'company_admin'): Company
    {
        $c = Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم '.$slug, 'email' => $slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]));
        return $c;
    }

    private function unit(Company $c, Property $p, string $code, string $status): Unit
    {
        return Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => $status, 'monthly_rent' => 1000]);
    }

    private function currentLease(Company $c, Unit $u, string $tenant = 'خالد'): void
    {
        $contact = Contact::create(['company_id' => $c->id, 'name' => $tenant, 'type' => 'tenant']);
        Lease::create(['company_id' => $c->id, 'unit_id' => $u->id, 'contact_id' => $contact->id,
            'contract_number' => 'L-'.$c->id.'-'.$u->id, 'starts_on' => today()->subMonth()->toDateString(),
            'ends_on' => today()->addMonths(6)->toDateString(), 'rent_amount' => 12000, 'status' => 'active']);
    }

    public function test_occupied_units_intent_names_real_tenants(): void
    {
        $c = $this->workspace('ast-a');
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار النخبة', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $occupied = $this->unit($c, $p, '101', 'occupied');
        $this->currentLease($c, $occupied, 'خالد المستأجر');
        $this->unit($c, $p, '102', 'available');

        $response = $this->postJson('/assistant/ask', ['question' => 'ما هي الشقق المؤجرة؟'])->assertOk()->assertJsonPath('intent', 'occupied_units');
        $answer = $response->json('answer');
        $this->assertStringContainsString('خالد المستأجر', $answer);
        $this->assertStringContainsString('101', $answer);
        $this->assertStringNotContainsString('/ 102', $answer); // available units never leak into occupied
    }

    public function test_inactive_units_intent_with_audit_hint(): void
    {
        $c = $this->workspace('ast-b');
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار الياسمين', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $this->unit($c, $p, '201', 'inactive');

        $response = $this->postJson('/assistant/ask', ['question' => 'ما الوحدات غير النشطة؟'])->assertOk()->assertJsonPath('intent', 'inactive_units');
        $answer = $response->json('answer');
        $this->assertStringContainsString('201', $answer);
        $this->assertStringContainsString('realestate:audit-status', $answer); // points at the real fix
    }

    public function test_active_properties_intent(): void
    {
        $c = $this->workspace('ast-c');
        Property::create(['company_id' => $c->id, 'name' => 'عقار الروضة النشط', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        Property::create(['company_id' => $c->id, 'name' => 'عقار مغلق', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'inactive']);

        $response = $this->postJson('/assistant/ask', ['question' => 'ما العقارات النشطة؟'])->assertOk()->assertJsonPath('intent', 'active_properties');
        $answer = $response->json('answer');
        $this->assertStringContainsString('عقار الروضة النشط', $answer);
        $this->assertStringNotContainsString('عقار مغلق', $answer);
    }

    public function test_unit_details_intent_by_code(): void
    {
        $c = $this->workspace('ast-d');
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار السلام', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = $this->unit($c, $p, '101', 'occupied');
        $this->currentLease($c, $u, 'سالم');

        $response = $this->postJson('/assistant/ask', ['question' => 'ما تفاصيل الوحدة 101؟'])->assertOk()->assertJsonPath('intent', 'unit_details');
        $answer = $response->json('answer');
        $this->assertStringContainsString('عقار السلام', $answer);
        $this->assertStringContainsString('مؤجرة', $answer);
        $this->assertStringContainsString('سالم', $answer);

        $this->postJson('/assistant/ask', ['question' => 'ما تفاصيل الوحدة 999؟'])->assertOk()->assertJsonPath('intent', 'unit_not_found');
    }

    public function test_trashed_units_disappear_from_available_answers(): void
    {
        $c = $this->workspace('ast-e');
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار الأمل', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = $this->unit($c, $p, '301', 'available');

        $before = $this->postJson('/assistant/ask', ['question' => 'ما الوحدات المتاحة؟'])->assertOk()->json('answer');
        $this->assertStringContainsString('301', $before);

        $u->delete(); // recycle bin — must never be offered as available again
        $after = $this->postJson('/assistant/ask', ['question' => 'ما الوحدات المتاحة؟'])->assertOk()->json('answer');
        $this->assertStringNotContainsString('301', $after);
    }
}
