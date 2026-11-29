<?php

namespace Tests\Feature;

use App\Models\{Company, Contact, Lease, Meter, Property, Unit, User};
use App\Services\MeterConsumption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class UtilityMetersTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $slug, string $role = 'company_admin'): Company
    {
        $c = Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم '.$slug, 'email' => $slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]));
        return $c;
    }

    private function unit(Company $c, string $code = '101'): Unit
    {
        $p = Property::create(['company_id' => $c->id, 'name' => 'عقار '.$code, 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        return Unit::create(['company_id' => $c->id, 'property_id' => $p->id, 'code' => $code, 'type' => 'apartment', 'status' => 'occupied', 'monthly_rent' => 1000]);
    }

    private function meter(Unit $unit, string $number = 'E-1', string $type = 'electricity', ?float $tariff = 0.5): Meter
    {
        return Meter::create(['company_id' => $unit->company_id, 'property_id' => $unit->property_id, 'unit_id' => $unit->id,
            'utility_type' => $type, 'meter_number' => $number, 'tariff_per_unit' => $tariff, 'status' => 'active']);
    }

    public function test_readings_compute_consumption_from_last_trusted_reading(): void
    {
        $c = $this->workspace('calc');
        $meter = $this->meter($this->unit($c));
        $service = app(MeterConsumption::class);
        $first = $service->recordReading($meter, '2026-10-01', 1000.0);
        $this->assertNull($first->consumption); // قراءة تأسيسية — لا استهلاك ولا صفر مفترض
        $second = $service->recordReading($meter, '2026-10-31', 1250.0);
        $this->assertSame(250.0, (float) $second->consumption);
        $this->assertSame(1000.0, (float) $second->previous_value);
        $summary = $service->periodConsumption($meter, '2026-10-01', '2026-10-31');
        $this->assertSame(250.0, $summary['consumption']);
        $this->assertFalse($summary['incomplete']);
        $this->assertSame(125.0, $summary['estimated_cost']); // 250 × 0.5
    }

    public function test_duplicate_and_decreasing_readings_are_rejected_unless_explicit_reset(): void
    {
        $c = $this->workspace('guard');
        $meter = $this->meter($this->unit($c));
        $service = app(MeterConsumption::class);
        $service->recordReading($meter, '2026-10-01', 1000.0);
        try {
            $service->recordReading($meter, '2026-10-01', 1010.0);
            $this->fail('القراءة المكررة لنفس اليوم يجب أن تُرفض');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reading_date', $e->errors());
        }
        try {
            $service->recordReading($meter, '2026-11-01', 900.0);
            $this->fail('انخفاض القراءة دون تصفير صريح يجب أن يُرفض');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('value', $e->errors());
        }
        $reset = $service->recordReading($meter, '2026-11-01', 40.0, true, 'تم استبدال العداد');
        $this->assertTrue($reset->is_reset);
        $this->assertSame(40.0, (float) $reset->consumption); // العداد الجديد يبدأ من الصفر
        try {
            $service->recordReading($meter, '2026-11-05', -5.0);
            $this->fail('القيم السالبة يجب أن تُرفض');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('value', $e->errors());
        }
    }

    public function test_backdated_reading_recalculates_the_chain(): void
    {
        $c = $this->workspace('backdated');
        $meter = $this->meter($this->unit($c));
        $service = app(MeterConsumption::class);
        $service->recordReading($meter, '2026-10-01', 1000.0);
        $service->recordReading($meter, '2026-10-31', 1250.0);
        $service->recordReading($meter, '2026-10-15', 1100.0); // قراءة متأخرة الإدخال بتاريخ وسيط
        $this->assertSame(100.0, (float) $meter->readings()->whereDate('reading_date', '2026-10-15')->first()->consumption);
        $this->assertSame(150.0, (float) $meter->readings()->whereDate('reading_date', '2026-10-31')->first()->consumption);
        // قراءة أقدم من التأسيسية: تصبح هي التأسيسية وتُحتسب اللاحقة منها
        $service->recordReading($meter, '2026-09-25', 970.0);
        $this->assertNull($meter->readings()->whereDate('reading_date', '2026-09-25')->first()->consumption);
        $this->assertSame(30.0, (float) $meter->readings()->whereDate('reading_date', '2026-10-01')->first()->consumption);
    }

    public function test_missing_period_is_unknown_not_zero(): void
    {
        $c = $this->workspace('gap');
        $meter = $this->meter($this->unit($c));
        $service = app(MeterConsumption::class);
        $summary = $service->periodConsumption($meter, '2026-09-01', '2026-09-30');
        $this->assertNull($summary['consumption']);
        $this->assertTrue($summary['incomplete']);
        $this->assertNull($summary['estimated_cost']);
    }

    public function test_tenant_is_resolved_by_approved_lease_dates_only(): void
    {
        $c = $this->workspace('tenant');
        $unit = $this->unit($c);
        $ahmad = Contact::create(['company_id' => $c->id, 'name' => 'أحمد الحالي', 'type' => 'tenant']);
        $sara = Contact::create(['company_id' => $c->id, 'name' => 'سارة السابقة', 'type' => 'tenant']);
        $draft = Contact::create(['company_id' => $c->id, 'name' => 'مسودة مستوردة', 'type' => 'tenant']);
        $service = app(MeterConsumption::class);
        // عقد معتمد ساري خلال نوفمبر
        Lease::create(['company_id' => $c->id, 'unit_id' => $unit->id, 'contact_id' => $ahmad->id, 'contract_number' => 'L-1',
            'starts_on' => '2026-10-01', 'ends_on' => '2026-12-31', 'rent_amount' => 1000, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $single = $service->tenantsForPeriod($unit, '2026-11-01', '2026-11-30');
        $this->assertSame('single', $single['status']);
        $this->assertSame($ahmad->id, $single['contact']->id);
        // مسودة تاريخية مستوردة لا تتحول تلقائياً إلى إقامة معتمدة
        $unit2 = $this->unit($c, '102');
        Lease::create(['company_id' => $c->id, 'unit_id' => $unit2->id, 'contact_id' => $draft->id, 'contract_number' => 'L-2',
            'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'rent_amount' => 900, 'billing_cycle' => 'monthly', 'status' => 'draft']);
        $this->assertSame('none', $service->tenantsForPeriod($unit2, '2026-11-01', '2026-11-30')['status']);
        // تبديل المستأجر خلال الفترة يُعلَّم ولا يُنسب تلقائياً
        $unit3 = $this->unit($c, '103');
        Lease::create(['company_id' => $c->id, 'unit_id' => $unit3->id, 'contact_id' => $sara->id, 'contract_number' => 'L-3',
            'starts_on' => '2026-10-01', 'ends_on' => '2026-11-15', 'rent_amount' => 900, 'billing_cycle' => 'monthly', 'status' => 'active']);
        Lease::create(['company_id' => $c->id, 'unit_id' => $unit3->id, 'contact_id' => $ahmad->id, 'contract_number' => 'L-4',
            'starts_on' => '2026-11-16', 'ends_on' => '2027-01-31', 'rent_amount' => 950, 'billing_cycle' => 'monthly', 'status' => 'active']);
        $transition = $service->tenantsForPeriod($unit3, '2026-11-01', '2026-11-30');
        $this->assertSame('transition', $transition['status']);
        $this->assertCount(2, $transition['contacts']);
    }

    public function test_company_isolation_on_pages_and_apis(): void
    {
        $a = $this->workspace('alpha');
        $meterA = $this->meter($this->unit($a));
        $this->workspace('beta'); // مستخدم شركة أخرى
        $this->get('/meters/'.$meterA->id)->assertNotFound();
        $this->post('/meters/'.$meterA->id.'/readings', ['reading_date' => today()->toDateString(), 'value' => 10])->assertNotFound();
        $this->get('/meters')->assertOk()->assertDontSee($meterA->meter_number);
    }

    public function test_pages_render_and_roles_are_enforced(): void
    {
        $c = $this->workspace('pages', 'viewer');
        $unit = $this->unit($c);
        $meter = $this->meter($unit);
        app(MeterConsumption::class)->recordReading($meter, today()->toDateString(), 100.0);
        // القارئ يشاهد الاستهلاك لكن لا يشاهد التكلفة ولا يستطيع التسجيل
        $this->get('/meters')->assertOk()->assertSee('عدادات الكهرباء والماء')->assertSee('E-1');
        $this->get('/meters/'.$meter->id)->assertOk()->assertSee('سجل القراءات')->assertDontSee('تسجيل قراءة جديدة')->assertDontSee('التكلفة التقديرية (قابلة للمراجعة)');
        $this->get('/meters/units/'.$unit->id)->assertOk()->assertSee('استهلاك الوحدة');
        $this->post('/meters/'.$meter->id.'/readings', ['reading_date' => today()->toDateString(), 'value' => 120])->assertForbidden();
        $this->get('/meters/create')->assertForbidden();
        // المحاسب يشاهد التكلفة التقديرية ولا يسجل قراءات
        $this->workspace('pages2', 'accountant');
        $meter2 = $this->meter($this->unit($this->workspaceCompany('pages2')), 'E-9');
        app(MeterConsumption::class)->recordReading($meter2, today()->toDateString(), 100.0);
        $this->get('/meters/'.$meter2->id)->assertOk()->assertSee('التكلفة التقديرية');
        $this->post('/meters/'.$meter2->id.'/readings', ['reading_date' => today()->toDateString(), 'value' => 120])->assertForbidden();
        // المدير يسجل قراءة عبر الواجهة ويُحتسب الاستهلاك
        $c3 = $this->workspace('pages3', 'manager');
        $meter3 = $this->meter($this->unit($c3), 'E-77');
        $this->post('/meters/'.$meter3->id.'/readings', ['reading_date' => today()->toDateString(), 'value' => 500])->assertRedirect();
        $this->post('/meters/'.$meter3->id.'/readings', ['reading_date' => today()->toDateString(), 'value' => 600])->assertSessionHasErrors('reading_date');
        $this->assertSame(1, $meter3->readings()->count());
        // مدير الشركة يفتح نموذج الإضافة ويسجل عداداً مرتبطاً بعقار الوحدة تلقائياً
        $c4 = $this->workspace('pages4', 'company_admin');
        $unit4 = $this->unit($c4, '301');
        $this->get('/meters/create')->assertOk()->assertSee('تسجيل عداد جديد');
        $this->post('/meters', ['unit_id' => $unit4->id, 'utility_type' => 'water', 'meter_number' => 'W-301', 'tariff_per_unit' => 0.25])->assertRedirect();
        $this->assertDatabaseHas('meters', ['company_id' => $c4->id, 'meter_number' => 'W-301', 'property_id' => $unit4->property_id]);
        $meter4 = Meter::where('company_id', $c4->id)->firstOrFail();
        $this->get('/meters/'.$meter4->id)->assertOk()->assertSee('W-301');
        $this->get('/assistant')->assertOk();
    }

    private function workspaceCompany(string $slug): Company
    {
        return Company::where('slug', $slug)->firstOrFail();
    }
}
