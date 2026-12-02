<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Lease, Meter, Property, Unit, User};
use App\Services\MeterConsumption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class AssistantUtilitiesTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $slug, string $role = 'company_admin'): Company
    {
        $c = Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم '.$slug, 'email' => $slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]));
        return $c;
    }

    private function unitWithMeter(Company $c, string $propertyName, string $code, string $type = 'electricity', ?float $tariff = 0.5, string $number = 'M-1'): array
    {
        $p = Property::create(['company_id' => $c->id, 'name' => $propertyName, 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $u = Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $m = Meter::create(['company_id' => $c->id, 'property_id' => $p->id, 'unit_id' => $u->id,
            'utility_type' => $type, 'meter_number' => $number, 'tariff_per_unit' => $tariff, 'status' => 'active']);
        return [$u, $m];
    }

    private function ask(string $question): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/assistant/ask', compact('question'))->assertOk();
    }

    public function test_unit_consumption_question_matches_documented_example(): void
    {
        // V10 test-hygiene fix (documented): freeze "today" to mid-month. On the 1st of a
        // month, startOfMonth() == now() and the V9-B duplicate-reading guard correctly
        // rejects the second reading — a calendar-dependent test defect, not app behavior.
        $this->travelTo(now()->startOfMonth()->addDays(14));
        $c = $this->workspace('u1');
        [$unit, $meter] = $this->unitWithMeter($c, 'عقار النخبة', '101');
        $service = app(MeterConsumption::class);
        $service->recordReading($meter, now()->startOfMonth()->toDateString(), 1000.0);
        $service->recordReading($meter, now()->toDateString(), 1250.0);
        $response = $this->ask('كم استهلكت شقة 101 كهرباء هذا الشهر؟')->assertJsonPath('intent', 'utility_consumption');
        $answer = $response->json('answer');
        $this->assertStringContainsString('101', $answer);
        $this->assertStringContainsString('250', $answer);
        $this->assertStringContainsString('ك.و.س', $answer);
    }

    public function test_tenant_month_question_uses_lease_and_reading_dates(): void
    {
        $c = $this->workspace('t1');
        [$unit, $meter] = $this->unitWithMeter($c, 'عقار النخبة', '201');
        $ahmad = Contact::create(['company_id' => $c->id, 'name' => 'أحمد', 'type' => 'tenant']);
        Lease::create(['company_id' => $c->id, 'unit_id' => $unit->id, 'contact_id' => $ahmad->id, 'contract_number' => 'L-10',
            'starts_on' => '2026-09-01', 'ends_on' => '2027-02-28', 'rent_amount' => 1000, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $service = app(MeterConsumption::class);
        $service->recordReading($meter, '2026-10-01', 500.0);
        $service->recordReading($meter, '2026-10-31', 700.0);
        $response = $this->ask('كم استهلاك الكهرباء للمستأجر أحمد في أكتوبر 2026؟')->assertJsonPath('intent', 'utility_consumption');
        $answer = $response->json('answer');
        $this->assertStringContainsString('أحمد', $answer);
        $this->assertStringContainsString('200', $answer);
        // مستأجر سابق منتهي العقد لا تُنسب له فترة لاحقة
        $sara = Contact::create(['company_id' => $c->id, 'name' => 'سارة', 'type' => 'tenant']);
        Lease::create(['company_id' => $c->id, 'unit_id' => $unit->id, 'contact_id' => $sara->id, 'contract_number' => 'L-9',
            'starts_on' => '2025-01-01', 'ends_on' => '2025-12-31', 'rent_amount' => 900, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $this->ask('كم استهلاك الكهرباء للمستأجر سارة في أكتوبر 2026؟')->assertJsonPath('intent', 'utility_no_data')
            ->assertJsonPath('answer', fn ($v) => str_contains($v, 'مستأجر سابق'));
    }

    public function test_property_water_question_and_missing_readings(): void
    {
        $c = $this->workspace('p1');
        $taj = Property::create(['company_id' => $c->id, 'name' => 'شقق التاج', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $unitW = Unit::create(['company_id' => $c->id, 'property_id' => $taj->id, 'code' => '1', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $unitE = Unit::create(['company_id' => $c->id, 'property_id' => $taj->id, 'code' => '2', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
        $meterWater = Meter::create(['company_id' => $c->id, 'property_id' => $taj->id, 'unit_id' => $unitW->id, 'utility_type' => 'water', 'meter_number' => 'W-1', 'tariff_per_unit' => null, 'status' => 'active']);
        Meter::create(['company_id' => $c->id, 'property_id' => $taj->id, 'unit_id' => $unitE->id, 'utility_type' => 'electricity', 'meter_number' => 'E-2', 'tariff_per_unit' => 0.5, 'status' => 'active']);
        $prev = now()->subMonthNoOverflow();
        $service = app(MeterConsumption::class);
        $service->recordReading($meterWater, $prev->copy()->startOfMonth()->toDateString(), 300.0);
        $service->recordReading($meterWater, $prev->copy()->endOfMonth()->toDateString(), 345.0);
        $response = $this->ask('ما استهلاك المياه في شقق التاج الشهر السابق؟')->assertJsonPath('intent', 'utility_consumption');
        $answer = $response->json('answer');
        $this->assertStringContainsString('التاج', $answer);
        $this->assertStringContainsString('45', $answer);
        $this->assertStringContainsString('م³', $answer);
        // عداد الماء له قراءة هذا الشهر؟ لا — لكن السؤال عن النواقص يجب أن يرصد العدادين
        $missing = $this->ask('هل توجد قراءات ناقصة لهذا الشهر؟')->assertJsonPath('intent', 'utility_missing');
        $this->assertStringContainsString('W-1', $missing->json('answer'));
        $this->assertStringContainsString('E-2', $missing->json('answer'));
    }

    public function test_cost_is_finance_gated_and_never_fabricated(): void
    {
        // V10 test-hygiene fix (documented): freeze "today" to mid-month — see the
        // explanation on test_unit_consumption_question_matches_documented_example.
        $this->travelTo(now()->startOfMonth()->addDays(14));
        $c = $this->workspace('c1');
        [, $meter] = $this->unitWithMeter($c, 'عقار النخبة', '101');
        $service = app(MeterConsumption::class);
        $service->recordReading($meter, now()->startOfMonth()->toDateString(), 1000.0);
        $service->recordReading($meter, now()->toDateString(), 1250.0);
        $admin = $this->ask('كم التكلفة التقديرية لكهرباء شقة 101؟')->assertJsonPath('intent', 'utility_cost');
        $this->assertStringContainsString('125.00', $admin->json('answer'));
        $this->assertStringContainsString('ليس فاتورة', $admin->json('answer'));
        // القارئ يرى الاستهلاك ولا يرى القيمة المالية
        $this->workspace('c1v', 'viewer');
        Property::create(['company_id' => Company::where('slug', 'c1v')->first()->id, 'name' => 'عقار آخر', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $viewerCompany = Company::where('slug', 'c1v')->first();
        $u = Unit::create(['company_id' => $viewerCompany->id, 'property_id' => Property::where('company_id', $viewerCompany->id)->first()->id, 'code' => '101', 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 800]);
        $m2 = Meter::create(['company_id' => $viewerCompany->id, 'property_id' => $u->property_id, 'unit_id' => $u->id, 'utility_type' => 'electricity', 'meter_number' => 'V-1', 'tariff_per_unit' => 0.5, 'status' => 'active']);
        $service->recordReading($m2, now()->startOfMonth()->toDateString(), 100.0);
        $service->recordReading($m2, now()->toDateString(), 150.0);
        $viewer = $this->ask('كم التكلفة التقديرية لكهرباء شقة 101؟')->assertJsonPath('intent', 'utility_cost');
        $this->assertStringNotContainsString('25.00', $viewer->json('answer'));
        $this->assertStringContainsString('للأدوار المخولة', $viewer->json('answer'));
    }

    public function test_ambiguity_missing_data_and_no_fabrication(): void
    {
        $c = $this->workspace('a1');
        [$unit, $meter] = $this->unitWithMeter($c, 'عقار النخبة', '101');
        // لا قراءات إطلاقاً: لا اختلاق ولا صفر
        $empty = $this->ask('كم استهلكت شقة 101 كهرباء هذا الشهر؟')->assertJsonPath('intent', 'utility_no_data');
        $this->assertStringContainsString('لا يُحسب صفراً', $empty->json('answer'));
        // اسم مكرر: طلب تحديد
        Contact::create(['company_id' => $c->id, 'name' => 'أحمد', 'type' => 'tenant']);
        Contact::create(['company_id' => $c->id, 'name' => 'أحمد', 'type' => 'tenant']);
        $this->ask('كم استهلاك الكهرباء للمستأجر أحمد؟')->assertJsonPath('intent', 'utility_clarify');
        // «الشقة» دون رقم: طلب تحديد بدل التخمين
        $this->ask('كم التكلفة التقديرية لكهرباء الشقة؟')->assertJsonPath('intent', 'utility_clarify');
        // رمز وحدة غير موجود: لا اختلاق
        $this->ask('كم استهلكت شقة 999 كهرباء هذا الشهر؟')->assertJsonPath('intent', 'utility_clarify')
            ->assertJsonPath('answer', fn ($v) => str_contains($v, '999'));
        // وحدة مكررة الرمز في عقارين: طلب تحديد باسم العقار
        $this->unitWithMeter($c, 'عقار السلام', '101', 'electricity', 0.5, 'M-2');
        $dup = $this->ask('كم استهلاك الكهرباء لشقة 101؟')->assertJsonPath('intent', 'utility_clarify');
        $this->assertStringContainsString('عقار النخبة', $dup->json('answer'));
        $this->assertStringContainsString('عقار السلام', $dup->json('answer'));
    }

    public function test_v7_and_v8_intents_survive_the_new_module(): void
    {
        $c = $this->workspace('r1');
        $p = Property::create(['company_id' => $c->id, 'name' => 'شقق سويكت', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'mixed', 'status' => 'active']);
        Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => 'A-1', 'type' => 'apartment', 'status' => 'available', 'monthly_rent' => 1000]);
        $this->ask('هل يوجد شقق سويكت لدينا؟')->assertJsonPath('intent', 'property_lookup');
        $this->ask('ما أسماء العقارات الموجودة لدينا؟')->assertJsonPath('intent', 'property_list');
        $this->ask('كم وحدة متاحة؟')->assertJsonPath('intent', 'available_units');
        $this->ask('ما هو اسمي؟')->assertJsonPath('intent', 'account_name');
        $this->ask('كم عقار عندي؟')->assertJsonPath('intent', 'portfolio');
    }
}
