<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** V11 Phase 3 — F93: unified error pages (HTML + JSON), no technical leakage, 419 recovery, Nginx fallbacks. */
final class V11P3ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    private const CODES = [400, 401, 402, 403, 404, 405, 408, 409, 419, 422, 429, 500, 502, 503, 504];
    private const LEAKS = ['Stack trace', 'SQLSTATE', 'vendor/laravel', '.php', 'APP_KEY', 'DB_PASSWORD', 'Whoops', 'Symfony\\'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        Route::middleware('web')->get('/__v11/abort/{code}', fn (int $code) => abort($code))->whereNumber('code');
        Route::middleware('web')->get('/__v11/boom', fn () => throw new \RuntimeException('SQLSTATE[42S02] secret table /var/www/app/x.php DB_PASSWORD=hunter2'));
        Route::middleware('web')->post('/__v11/expired', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        Route::middleware('web')->get('/__v11/forbidden-msg', fn () => abort(403, 'هذا المستند مالي ومتاح لذوي الصلاحية فقط.'));
    }

    public function test_every_required_code_renders_the_branded_bilingual_page_with_the_real_status(): void
    {
        foreach (self::CODES as $code) {
            $res = $this->get('/__v11/abort/'.$code)->assertStatus($code);
            $html = $res->getContent();
            $this->assertStringContainsString('عصب سوفت', $html, "brand $code");
            $this->assertStringContainsString('dir="rtl"', $html, "rtl $code");
            $this->assertStringContainsString('lang="en"', $html, "english block $code");
            $this->assertStringContainsString('prefers-color-scheme:dark', $html, "dark $code");
            $this->assertStringContainsString('width=device-width', $html, "mobile $code");
            $this->assertStringContainsString('>'.$code.'<', $html);
            foreach (self::LEAKS as $leak) $this->assertStringNotContainsString($leak, $html, "leak $leak in $code");
        }
        $this->get('/__v11/abort/419')->assertSee('انتهت صلاحية الجلسة')->assertSee('تسجيل الدخول');
        $this->get('/__v11/abort/429')->assertSee('محاولات كثيرة')->assertSee('إعادة المحاولة');
    }

    public function test_api_requests_keep_json_for_every_code(): void
    {
        foreach (self::CODES as $code) {
            $this->getJson('/__v11/abort/'.$code)->assertStatus($code)->assertHeader('content-type', 'application/json')->assertJsonStructure(['message']);
        }
        $this->getJson('/__v11/boom')->assertStatus(500)->assertJson(['message' => 'Server Error'])->assertDontSee('SQLSTATE');
    }

    public function test_unexpected_exception_never_leaks_details(): void
    {
        $html = $this->get('/__v11/boom')->assertStatus(500)->assertSee('خطأ داخلي')->getContent();
        foreach (['SQLSTATE', 'hunter2', '/var/www', 'secret table'] as $leak) $this->assertStringNotContainsString($leak, $html);
    }

    public function test_real_routing_errors_404_405_and_model_404_hide_internals(): void
    {
        $this->get('/no-such-page-v11')->assertNotFound()->assertSee('الصفحة غير موجودة');
        $this->get('/login/mfa')->assertNotFound(); // no pending login
        $this->get('/logout')->assertStatus(405)->assertSee('طريقة الطلب غير مسموحة');
        $c = Company::create(['name' => 'x', 'slug' => 'x', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'u', 'email' => 'u@example.test', 'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]));
        $this->get('/invoices/999999')->assertNotFound()->assertDontSee('App\\Models')->assertDontSee('No query results');
    }

    public function test_authored_403_message_is_shown_but_english_users_get_ltr(): void
    {
        $this->get('/__v11/forbidden-msg')->assertForbidden()->assertSee('هذا المستند مالي ومتاح لذوي الصلاحية فقط.');
        // An English browser alone keeps Arabic first (both languages are always on the page)…
        $this->assertStringContainsString('<html lang="ar" dir="rtl">', $this->get('/__v11/abort/404', ['Accept-Language' => 'en-US,en;q=0.9'])->getContent());
        // …English first only on explicit request (?lang=en, as on the public site).
        $html = $this->get('/__v11/abort/404?lang=en')->getContent();
        $this->assertStringContainsString('<html lang="en" dir="ltr">', $html);
        $this->assertStringContainsString('Page not found', $html);
    }

    public function test_419_on_a_form_returns_to_the_form_with_safe_input_restored(): void
    {
        $this->from('/login')->post('/__v11/expired', ['email' => 'kept@example.test', 'password' => 'NeverFlash-99', 'notes' => 'ملاحظة'])
            ->assertRedirect('/login')->assertSessionHasErrors('_session')
            ->assertSessionHasInput('email', 'kept@example.test')->assertSessionHasInput('notes', 'ملاحظة');
        $this->assertNull(session()->getOldInput('password'));
        // Without a same-site referer (or for JSON) the 419 page / JSON is returned, CSRF still enforced.
        $this->flushHeaders(); // from() keeps the referer header for later requests in the same test
        $this->post('/__v11/expired')->assertStatus(419)->assertSee('انتهت صلاحية الجلسة');
        $this->postJson('/__v11/expired')->assertStatus(419)->assertJsonStructure(['message']);
        $this->from('https://evil.example/form')->post('/__v11/expired', ['email' => 'x'])->assertStatus(419);
    }

    public function test_429_from_the_real_login_throttle(): void
    {
        for ($i = 0; $i < 6; $i++) $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong-'.$i]);
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'wrong'])->assertStatus(429)->assertSee('محاولات كثيرة');
    }

    public function test_static_nginx_fallbacks_are_self_contained(): void
    {
        foreach ([502, 503, 504] as $code) {
            $file = public_path("errors/$code.html");
            $this->assertFileExists($file);
            $html = file_get_contents($file);
            $this->assertStringContainsString('>'.$code.'<', $html);
            $this->assertStringContainsString('dir="rtl"', $html);
            $this->assertStringContainsString('prefers-color-scheme:dark', $html);
            $this->assertDoesNotMatchRegularExpression('/(src|href)="https?:/', $html); // no external assets
            $this->assertStringNotContainsString('{{', $html);
        }
        $conf = file_get_contents(base_path('deploy/nginx/asab-error-pages.conf'));
        foreach (['error_page 502 /errors/502.html;', 'error_page 503 /errors/503.html;', 'error_page 504 /errors/504.html;', 'internal;'] as $line) $this->assertStringContainsString($line, $conf);
        $this->assertStringNotContainsString('fastcgi_intercept_errors on', $conf);
    }
}
