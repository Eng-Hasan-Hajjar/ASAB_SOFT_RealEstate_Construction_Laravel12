<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, Company, Contact, Property, User};
use App\Services\Audit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V10-F06 — Audit trail: coverage, diff values, isolation, secret filtering, read-only UI.
 */
final class V10ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    private function workspace(string $slug, string $role = 'company_admin'): Company
    {
        $c = Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم '.$slug, 'email' => $slug.'@example.test',
            'password' => 'OnlyForTests.99', 'role' => $role, 'is_active' => true]));
        return $c;
    }

    public function test_create_update_delete_restore_are_all_logged_with_values(): void
    {
        $c = $this->workspace('log-a');

        $this->post('/manage/properties', [
            'name' => 'عقار التوثيق', 'category' => 'residential', 'country_code' => 'SA', 'city' => 'الدمام', 'status' => 'active',
        ])->assertRedirect();
        $property = Property::where('company_id', $c->id)->first();
        $created = ActivityLog::where('company_id', $c->id)->where('action', 'created')->where('entity_type', 'properties')->latest('id')->first();
        $this->assertNotNull($created);
        $this->assertSame('عقار التوثيق', $created->new_values['name'] ?? null);

        $this->put('/manage/properties/'.$property->id, [
            'name' => 'عقار التوثيق المعدل', 'category' => 'residential', 'country_code' => 'SA', 'city' => 'الدمام', 'status' => 'active',
        ])->assertRedirect();
        $updated = ActivityLog::where('company_id', $c->id)->where('action', 'updated')->where('entity_type', 'properties')->latest('id')->first();
        $this->assertNotNull($updated);
        $this->assertSame('عقار التوثيق', $updated->old_values['name'] ?? null);
        $this->assertSame('عقار التوثيق المعدل', $updated->new_values['name'] ?? null);

        $this->delete('/manage/properties/'.$property->id)->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['company_id' => $c->id, 'action' => 'deleted', 'entity_type' => 'properties', 'entity_id' => $property->id]);

        $this->post('/trash/properties/'.$property->id.'/restore')->assertRedirect();
        $this->assertDatabaseHas('activity_logs', ['company_id' => $c->id, 'action' => 'restored', 'entity_type' => 'properties', 'entity_id' => $property->id]);

        // The browser page shows the trail.
        $this->get('/activity-log')->assertOk()->assertSee('عقار التوثيق المعدل');
    }

    public function test_logs_are_isolated_per_company(): void
    {
        $a = $this->workspace('log-b');
        Audit::record('created', 'properties', 1, 'نشاط شركة أولى');
        $b = Company::create(['name' => 'شركة ثانية', 'slug' => 'log-c', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        Audit::record('created', 'properties', 2, 'نشاط شركة ثانية سري', $b->id);

        $this->get('/activity-log')->assertOk()->assertSee('نشاط شركة أولى')->assertDontSee('نشاط شركة ثانية سري');
    }

    public function test_audit_never_stores_secrets(): void
    {
        $c = $this->workspace('log-d');
        Audit::record('updated', 'users', 5, 'تعديل مستخدم', null,
            ['password' => 'TopSecret123!', 'api_token' => 'tok-abc', 'name' => 'الاسم القديم'],
            ['password' => 'NewSecret456!', 'name' => 'الاسم الجديد']);

        $log = ActivityLog::where('company_id', $c->id)->latest('id')->first();
        $raw = json_encode([$log->old_values, $log->new_values], JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('TopSecret123!', $raw);
        $this->assertStringNotContainsString('NewSecret456!', $raw);
        $this->assertStringNotContainsString('tok-abc', $raw);
        $this->assertSame('الاسم القديم', $log->old_values['name']);
        $this->assertSame('الاسم الجديد', $log->new_values['name']);
    }

    public function test_log_page_is_management_only(): void
    {
        $this->workspace('log-e', 'accountant');
        $this->get('/activity-log')->assertForbidden();
        $this->workspace('log-f', 'agent');
        $this->get('/activity-log')->assertForbidden();
        $this->workspace('log-g', 'manager');
        $this->get('/activity-log')->assertOk();
    }

    public function test_filters_narrow_the_trail(): void
    {
        $c = $this->workspace('log-h');
        Audit::record('created', 'properties', 1, 'إضافة عقار للفلترة');
        Audit::record('deleted', 'units', 9, 'حذف وحدة للفلترة');

        $this->get('/activity-log?action=deleted')->assertOk()->assertSee('حذف وحدة للفلترة')->assertDontSee('إضافة عقار للفلترة');
        $this->get('/activity-log?entity_type=properties')->assertOk()->assertSee('إضافة عقار للفلترة')->assertDontSee('حذف وحدة للفلترة');
        $this->get('/activity-log?q=عقار')->assertOk()->assertSee('إضافة عقار للفلترة');
    }
}
