<?php

namespace Tests\Feature;

use App\Models\{Company, CompanySubscription, Contact, Plan, SubscriptionEvent, User};
use App\Support\{License, Subscriptions};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** V11 Phase 3 — F61–F68, F90: subscriptions, grace, read-only policy (off by default), licences. */
final class V11P3SubscriptionsLicenseTest extends TestCase
{
    use RefreshDatabase;

    private Company $c; private User $owner; private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->c = Company::create(['name' => 'شركة الاشتراك', 'slug' => 'sub-co', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->owner = User::create(['name' => 'owner', 'email' => 'owner@example.test', 'password' => 'OnlyForTests.99', 'role' => 'super_admin', 'is_active' => true]);
        $this->admin = User::create(['company_id' => $this->c->id, 'name' => 'admin', 'email' => 'admin@example.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]);
    }

    private function sub(string $ends, string $status = 'active', int $grace = 14): void
    {
        CompanySubscription::updateOrCreate(['company_id' => $this->c->id], ['starts_on' => today()->subYear()->toDateString(), 'ends_on' => $ends,
            'grace_days' => $grace, 'status' => $status, 'edition' => 'saas']);
        $this->c->unsetRelation('subscription');
    }

    public function test_states_are_derived_from_dates_and_admin_status_separately(): void
    {
        $this->assertSame('none', Subscriptions::state($this->c)['state']);
        $this->sub(today()->addMonths(6)->toDateString());
        $this->assertSame('active', Subscriptions::state($this->c->fresh())['state']);
        $this->sub(today()->addDays(10)->toDateString());
        $this->assertSame('expiring', Subscriptions::state($this->c->fresh())['state']);
        $this->sub(today()->subDays(3)->toDateString());
        $this->assertSame('grace', Subscriptions::state($this->c->fresh())['state']);
        $this->sub(today()->subDays(30)->toDateString());
        $this->assertSame('expired', Subscriptions::state($this->c->fresh())['state']);
        $this->sub(today()->addYear()->toDateString(), 'suspended');
        $this->assertSame('suspended', Subscriptions::state($this->c->fresh())['state']);
    }

    public function test_enforcement_is_off_by_default_so_nobody_is_blocked(): void
    {
        $this->assertSame('off', config('subscriptions.enforcement'));
        $this->sub(today()->subDays(60)->toDateString());
        $this->actingAs($this->admin);
        $this->get('/dashboard')->assertOk()->assertSee('الاشتراك منتهٍ')->assertSee('بياناتكم محفوظة');
        $this->post('/manage/contacts', ['name' => 'يعمل', 'type' => 'tenant'])->assertRedirect();
        $this->assertSame(1, Contact::count());
    }

    public function test_read_only_policy_when_switched_on_keeps_reading_and_export(): void
    {
        config(['subscriptions.enforcement' => 'read_only']);
        $this->sub(today()->subDays(3)->toDateString()); // grace → still writable
        $this->actingAs($this->admin)->post('/manage/contacts', ['name' => 'سماح', 'type' => 'tenant'])->assertRedirect();
        $this->sub(today()->subDays(60)->toDateString()); // expired
        $this->get('/dashboard')->assertOk()->assertSee('للقراءة والتصدير فقط');
        $this->get('/manage/contacts')->assertOk()->assertSee('سماح');
        $this->get('/reports/export?month='.today()->format('Y-m'))->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->post('/manage/contacts', ['name' => 'ممنوع', 'type' => 'tenant'])->assertStatus(402)->assertSee('الاشتراك يحتاج تجديداً');
        $this->postJson('/manage/contacts', ['name' => 'ممنوع', 'type' => 'tenant'])->assertStatus(402)->assertJsonStructure(['message']);
        $this->assertSame(1, Contact::count());
        // Renewal restores writing immediately.
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->c->id.'/subscription/renew', ['months' => 12])->assertRedirect();
        $this->actingAs($this->admin)->post('/manage/contacts', ['name' => 'بعد التجديد', 'type' => 'tenant'])->assertRedirect();
        $this->assertSame(2, Contact::count());
        // Administrative suspension is read-only too, and lifts on resume.
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->c->id.'/subscription/suspend', ['reason' => 'مراجعة أمنية'])->assertRedirect();
        $this->actingAs($this->admin)->post('/manage/contacts', ['name' => 'x', 'type' => 'tenant'])->assertStatus(402);
        $this->actingAs($this->owner)->post('/platform/companies/'.$this->c->id.'/subscription/resume')->assertRedirect();
        $this->actingAs($this->admin)->post('/manage/contacts', ['name' => 'استئناف', 'type' => 'tenant'])->assertRedirect();
        $this->assertSame(['renewed', 'suspended', 'resumed'], SubscriptionEvent::orderBy('id')->pluck('action')->all());
    }

    public function test_owner_manages_subscriptions_and_staff_cannot_touch_them(): void
    {
        $this->actingAs($this->owner)->post('/platform/plans', ['code' => 'pro', 'name' => 'احترافية', 'price' => 1200, 'period_months' => 12, 'modules' => ['construction']])->assertRedirect();
        $plan = Plan::firstOrFail();
        $this->put('/platform/companies/'.$this->c->id.'/subscription', ['plan_id' => $plan->id, 'edition' => 'saas', 'starts_on' => today()->toDateString(),
            'ends_on' => today()->addYear()->toDateString(), 'grace_days' => 10, 'status' => 'active'])->assertRedirect();
        $this->get('/platform')->assertOk()->assertSee('احترافية');
        $before = CompanySubscription::first()->ends_on->format('Y-m-d');
        $this->actingAs($this->admin);
        $this->post('/platform/companies/'.$this->c->id.'/subscription/renew', ['months' => 60])->assertForbidden();
        $this->put('/platform/companies/'.$this->c->id.'/subscription', ['edition' => 'saas', 'starts_on' => today()->toDateString(), 'ends_on' => '2099-01-01', 'grace_days' => 90, 'status' => 'active'])->assertForbidden();
        $this->post('/platform/plans', ['code' => 'x', 'name' => 'x', 'price' => 0, 'period_months' => 1])->assertForbidden();
        $this->assertSame($before, CompanySubscription::first()->ends_on->format('Y-m-d'));
        $this->get('/settings')->assertOk()->assertSee('احترافية'); // read-only status for the customer
    }

    public function test_plan_module_gating_only_when_enabled(): void
    {
        $plan = Plan::create(['code' => 'basic', 'name' => 'أساسية', 'modules' => ['crm'], 'price' => 0, 'period_months' => 12]);
        CompanySubscription::create(['company_id' => $this->c->id, 'plan_id' => $plan->id, 'starts_on' => today()->toDateString(), 'ends_on' => today()->addYear()->toDateString(), 'grace_days' => 7, 'status' => 'active']);
        $this->actingAs($this->admin);
        $this->get('/manage/contractors/create')->assertOk(); // gating off by default
        config(['subscriptions.plan_module_gating' => true]);
        $this->get('/manage/contractors/create')->assertForbidden();
        $this->get('/manage/contractors')->assertOk(); // history still readable
        $this->get('/manage/leads/create')->assertOk();
    }

    public function test_installed_edition_licence_is_verified_offline_with_ed25519(): void
    {
        $this->assertSame('not_required', License::status()['state']);
        $kp = sodium_crypto_sign_keypair();
        $path = sys_get_temp_dir().'/asab-licence-'.uniqid().'.json';
        config(['subscriptions.edition' => 'installed', 'subscriptions.license_path' => $path, 'subscriptions.license_public_key' => base64_encode(sodium_crypto_sign_publickey($kp))]);
        $this->assertSame('missing', License::status()['state']);
        $write = function (array $payload, ?string $secret = null) use ($path, $kp) {
            $sig = sodium_crypto_sign_detached(License::canonical($payload), $secret ?? sodium_crypto_sign_secretkey($kp));
            file_put_contents($path, json_encode(['payload' => $payload, 'signature' => base64_encode($sig)]));
        };
        $p = ['licensee' => 'عميل', 'edition' => 'installed', 'issued_at' => today()->toDateString(), 'expires_at' => today()->addMonth()->toDateString(), 'grace_days' => 7];
        $write($p);
        $this->assertSame('valid', License::status()['state']);
        // Tampering with the payload breaks the signature.
        $doc = json_decode(file_get_contents($path), true); $doc['payload']['expires_at'] = '2099-12-31'; file_put_contents($path, json_encode($doc));
        $this->assertSame('invalid', License::status()['state']);
        // Signed by another key → invalid.
        $write($p, sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair()));
        $this->assertSame('invalid', License::status()['state']);
        $write(['expires_at' => today()->subDays(3)->toDateString()] + $p);
        $this->assertSame('grace', License::status()['state']);
        $write(['expires_at' => today()->subDays(30)->toDateString()] + $p);
        $this->assertSame('expired', License::status()['state']);
        $this->assertFalse(License::restrictsWrites()); // enforcement off by default
        config(['subscriptions.enforcement' => 'read_only']);
        $this->assertTrue(License::restrictsWrites());
        $this->actingAs($this->admin)->post('/manage/contacts', ['name' => 'x', 'type' => 'tenant'])->assertStatus(402);
        $this->get('/manage/contacts')->assertOk();
        @unlink($path);
    }
}
