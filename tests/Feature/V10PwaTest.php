<?php

namespace Tests\Feature;

use App\Models\{Company, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V10-F01 — PWA: manifest validity, icons, service-worker security model.
 *
 * Static files are served by the web server (not the Laravel kernel), so these
 * tests assert the files on disk plus their wiring into the app layout — the
 * same contract the browser relies on.
 */
final class V10PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_manifest_is_valid_and_complete(): void
    {
        $path = public_path('manifest.webmanifest');
        $this->assertFileExists($path);
        $manifest = json_decode(file_get_contents($path), true);
        $this->assertIsArray($manifest);
        $this->assertSame('عصب سوفت', $manifest['short_name']);
        $this->assertSame('/dashboard', $manifest['start_url']);
        $this->assertSame('standalone', $manifest['display']);
        $this->assertSame('rtl', $manifest['dir']);
        $this->assertCount(3, $manifest['icons']);

        foreach (['icon-192.png', 'icon-512.png', 'icon-maskable-512.png'] as $icon) {
            $file = public_path('assets/images/'.$icon);
            $this->assertFileExists($file);
            $this->assertGreaterThan(1024, filesize($file));
            $this->assertStringStartsWith("\x89PNG", file_get_contents($file));
        }
        // Maskable icon declared for Android adaptive icons.
        $purposes = array_column($manifest['icons'], 'purpose');
        $this->assertContains('maskable', $purposes);
    }

    public function test_service_worker_caches_only_static_assets_never_tenant_data(): void
    {
        $path = public_path('sw.js');
        $this->assertFileExists($path);
        $sw = file_get_contents($path);

        $this->assertStringContainsString("CACHE_VERSION = 'asab-static-v10.0.0'", $sw); // per-release cache versioning
        $this->assertStringContainsString("caches.delete", $sw); // old cache cleanup on activate
        $this->assertStringContainsString("request.mode === 'navigate'", $sw); // pages: network-only
        $this->assertStringContainsString("/offline.html", $sw); // neutral offline fallback

        // No customer/financial surface may ever be precached or cached.
        foreach (["'/manage", "'/documents", "'/assistant", "'/invoices", "'/finance", "'/login", "'/dashboard'"] as $forbidden) {
            $this->assertStringNotContainsString($forbidden, $sw);
        }
    }

    public function test_offline_page_carries_no_customer_data(): void
    {
        $path = public_path('offline.html');
        $this->assertFileExists($path);
        $html = file_get_contents($path);
        $this->assertStringContainsString('عصب سوفت', $html);
        $this->assertStringNotContainsString('{{', $html); // no template placeholders
        $this->assertStringNotContainsString('مستأجر', $html); // no tenant context
    }

    public function test_layout_wires_manifest_button_and_script(): void
    {
        $c = Company::create(['name' => 'شركة pwa', 'slug' => 'pwa-a', 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
        $this->actingAs(User::create(['company_id' => $c->id, 'name' => 'مستخدم', 'email' => 'pwa-a@example.test',
            'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]));

        $response = $this->get('/dashboard')->assertOk();
        $response->assertSee('manifest.webmanifest', false);
        $response->assertSee('pwaInstallBtn', false);
        $response->assertSee('تثبيت تطبيق عصب سوفت', false);
        $response->assertSee('asab-v10.js', false);
        $response->assertSee('asab-v10.css', false);
        // Install button starts hidden — shown only when the browser fires beforeinstallprompt.
        $this->assertStringContainsString('id="pwaInstallBtn" type="button" hidden', $response->getContent());
    }
}
