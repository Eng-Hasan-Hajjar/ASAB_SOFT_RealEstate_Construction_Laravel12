<?php

namespace Tests\Feature;

use App\Models\{Company, Property, User};
use App\Services\BackupManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * V10-F07 — Backup & recovery: per-company isolation, manifest integrity,
 * path traversal protection, owner-only routes.
 */
final class V10BackupTest extends TestCase
{
    use RefreshDatabase;

    private string $backupPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupPath = storage_path('framework/v10-test-backups');
        config(['backup.path' => $this->backupPath]);
        array_map('unlink', glob($this->backupPath.'/*') ?: []);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->backupPath.'/*') ?: []);
        @rmdir($this->backupPath);
        parent::tearDown();
    }

    private function company(string $slug): Company
    {
        return Company::create(['name' => 'شركة '.$slug, 'slug' => $slug, 'country_code' => 'SA', 'currency' => 'SAR', 'is_active' => true]);
    }

    public function test_company_export_contains_only_that_companys_rows(): void
    {
        $a = $this->company('bak-a');
        Property::create(['company_id' => $a->id, 'name' => 'عقار شركة أ', 'city' => 'الدمام', 'country_code' => 'SA', 'category' => 'residential', 'status' => 'active']);
        $b = $this->company('bak-b');
        Property::create(['company_id' => $b->id, 'name' => 'عقار شركة ب السري', 'city' => 'جدة', 'country_code' => 'SA', 'category' => 'mixed', 'status' => 'active']);

        $info = app(BackupManager::class)->runCompanyExport($a);
        $this->assertSame('success', $info['status']);
        $this->assertSame('company', $info['kind']);
        $this->assertSame($a->id, $info['company_id']);

        $file = $this->backupPath.'/'.$info['file'];
        $this->assertFileExists($file);
        $payload = json_decode(file_get_contents($file), true);
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString('عقار شركة أ', $json);
        $this->assertStringNotContainsString('عقار شركة ب السري', $json); // tenant isolation
        // Integrity manifest: recorded sha256 must match the actual file.
        $this->assertSame(hash_file('sha256', $file), $info['sha256']);
        $this->assertFileExists($this->backupPath.'/'.$info['name'].'.manifest.json');
    }

    public function test_backups_live_outside_public_and_paths_are_validated(): void
    {
        $manager = app(BackupManager::class);
        $this->assertStringStartsWith(storage_path(), $this->backupPath);
        $this->assertStringNotContainsString(public_path(), $this->backupPath);

        $this->assertNull($manager->filePath('../.env'));
        $this->assertNull($manager->filePath('nonexistent-backup'));

        $a = $this->company('bak-c');
        $info = $manager->runCompanyExport($a);
        $path = $manager->filePath($info['name']);
        $this->assertNotNull($path);
        $this->assertStringStartsWith(realpath($this->backupPath), realpath($path));
    }

    public function test_listing_reflects_manifests_newest_first(): void
    {
        $a = $this->company('bak-d');
        app(BackupManager::class)->runCompanyExport($a);
        app(BackupManager::class)->runCompanyExport($a);
        $list = app(BackupManager::class)->list();
        $this->assertCount(2, $list);
        $this->assertTrue($list[0]['created_at'] >= $list[1]['created_at']);
        $this->assertTrue($list[0]['exists']);
    }

    public function test_full_backup_on_memory_sqlite_fails_gracefully_and_honestly(): void
    {
        // In-memory test databases have no file to dump — the manager must record
        // an honest "failed" manifest instead of pretending success or crashing.
        // V11 Phase 3: this scenario only exists on in-memory SQLite. On MySQL/MariaDB mysqldump really
        // succeeds (verified in V11 tests), so the test is skipped there instead of failing falsely.
        if (config('database.connections.'.config('database.default').'.driver') !== 'sqlite') {
            $this->markTestSkipped('خاص بقاعدة SQLite في الذاكرة؛ على MySQL/MariaDB ينجح mysqldump فعلياً.');
        }
        $info = app(BackupManager::class)->runFull();
        $this->assertStringStartsWith('failed', $info['status']);
        $this->assertFileExists($this->backupPath.'/'.$info['name'].'.manifest.json');
    }

    public function test_backup_routes_are_platform_owner_only(): void
    {
        $company = $this->company('bak-e');
        $this->actingAs(User::create(['company_id' => $company->id, 'name' => 'مدير شركة', 'email' => 'bak-e@example.test',
            'password' => 'OnlyForTests.99', 'role' => 'company_admin', 'is_active' => true]));

        $this->post('/platform/backups')->assertForbidden();
        $this->get('/platform/backups/whatever/download')->assertForbidden();

        $this->actingAs(User::create(['company_id' => null, 'name' => 'مالك المنصة', 'email' => 'owner@example.test',
            'password' => 'OnlyForTests.99', 'role' => 'super_admin', 'is_active' => true]));
        $this->get('/platform')->assertOk()->assertSee('النسخ الاحتياطية');
        // Download rejects invalid names with 404 (never a path traversal).
        $this->get('/platform/backups/..%2F..%2F.env/download')->assertNotFound();
    }
}
