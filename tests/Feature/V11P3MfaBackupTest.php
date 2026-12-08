<?php

namespace Tests\Feature;

use App\Models\{ActivityLog, User};
use App\Services\{BackupCrypto, BackupManager};
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** V11 Phase 3 — F84–F87: TOTP MFA, step-up confirmation for backup downloads, encrypted backups. */
final class V11P3MfaBackupTest extends TestCase
{
    use RefreshDatabase;

    private string $backupPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->backupPath = sys_get_temp_dir().'/asab-bk-'.uniqid();
        config(['backup.path' => $this->backupPath]);
        Cache::flush();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->backupPath.'/*') ?: [] as $f) @unlink($f);
        @rmdir($this->backupPath);
        parent::tearDown();
    }

    private function owner(): User
    {
        return User::create(['name' => 'owner', 'email' => 'owner@example.test', 'password' => 'OnlyForTests.99', 'role' => 'super_admin', 'is_active' => true]);
    }

    private function enrol(User $u): array
    {
        $this->actingAs($u)->get('/profile/mfa')->assertOk();
        $secret = session('mfa.setup_secret');
        $this->post('/profile/mfa', ['code' => Totp::code($secret), 'current_password' => 'OnlyForTests.99'])->assertRedirect('/profile/mfa');
        $recovery = session('mfa.recovery_plain');
        $this->assertCount(8, $recovery);
        return [$secret, $recovery];
    }

    public function test_enrolment_then_login_needs_a_valid_unreplayed_code(): void
    {
        // This test makes more than 5 code attempts in a minute on purpose; the throttle (429) is covered in V11P3ErrorPagesTest.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $u = $this->owner();
        $this->actingAs($u)->get('/profile/mfa');
        $this->post('/profile/mfa', ['code' => '000000', 'current_password' => 'OnlyForTests.99'])->assertSessionHasErrors('code');
        [$secret, $recovery] = $this->enrol($u);
        $this->assertTrue($u->fresh()->hasMfa());
        $this->assertStringNotContainsString($secret, (string) \DB::table('users')->where('id', $u->id)->value('mfa_secret')); // encrypted at rest
        $this->post('/logout');
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'OnlyForTests.99'])->assertRedirect('/login/mfa');
        $this->assertGuest();
        $this->get('/platform')->assertRedirect('/login');
        $this->post('/login/mfa', ['code' => '123456'])->assertSessionHasErrors('code');
        $code = Totp::code($secret);
        $this->post('/login/mfa', ['code' => $code])->assertRedirect('/platform');
        $this->assertAuthenticatedAs($u);
        // The same code cannot be replayed.
        $this->post('/logout');
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'OnlyForTests.99']);
        $this->post('/login/mfa', ['code' => $code])->assertSessionHasErrors('code');
        // A recovery code works once.
        $this->post('/login/mfa', ['code' => $recovery[0]])->assertRedirect('/platform');
        $this->assertCount(7, $u->fresh()->mfa_recovery_codes);
        $this->post('/logout');
        $this->post('/login', ['email' => 'owner@example.test', 'password' => 'OnlyForTests.99']);
        $this->post('/login/mfa', ['code' => $recovery[0]])->assertSessionHasErrors('code');
        $this->assertDatabaseHas('activity_logs', ['action' => 'mfa_failed']);
    }

    public function test_enforced_owner_mfa_redirects_until_enrolled(): void
    {
        config(['asab.enforce_owner_mfa' => true]);
        $u = $this->owner();
        $this->actingAs($u)->get('/platform')->assertRedirect('/profile/mfa');
        $this->enrol($u);
        $this->get('/platform')->assertOk();
        $this->delete('/profile/mfa', ['code' => '000000', 'current_password' => 'OnlyForTests.99'])->assertStatus(422);
    }

    public function test_failed_login_is_audited_without_the_password(): void
    {
        $this->post('/login', ['email' => 'nobody@example.test', 'password' => 'Secret-Value-123'])->assertSessionHasErrors('email');
        $log = ActivityLog::where('action', 'login_failed')->firstOrFail();
        $this->assertStringNotContainsString('Secret-Value-123', $log->summary);
        $this->assertStringNotContainsString('nobody@example.test', $log->summary);
    }

    public function test_backup_download_requires_fresh_identity_confirmation(): void
    {
        config(['database.connections.bk' => ['driver' => 'sqlite', 'database' => $db = sys_get_temp_dir().'/asab-bk-src-'.uniqid().'.sqlite', 'prefix' => '']]);
        file_put_contents($db, 'SQLite format 3 test payload');
        $originalDefault = config('database.default');
        config(['database.default' => 'bk']);
        $info = app(BackupManager::class)->runFull();
        config(['database.default' => $originalDefault]); // restore whatever the suite runs on (SQLite or MariaDB)
        $this->assertSame('success', $info['status']);
        $u = $this->owner();
        $this->actingAs($u)->get('/platform/backups/'.$info['name'].'/download')->assertRedirect('/platform')->assertSessionHasErrors('confirm');
        $this->post('/platform/confirm-identity', ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post('/platform/confirm-identity', ['current_password' => 'OnlyForTests.99'])->assertRedirect();
        $this->get('/platform/backups/'.$info['name'].'/download')->assertOk()->assertDownload();
        $this->assertDatabaseHas('activity_logs', ['action' => 'backup_download']);
        // With MFA enrolled, the code is required as well.
        $this->enrol($u);
        $this->withSession(['sensitive_confirmed_at' => 0]);
        $this->post('/platform/confirm-identity', ['current_password' => 'OnlyForTests.99'])->assertSessionHasErrors('code');
        @unlink($db);
    }

    public function test_backups_are_encrypted_at_rest_when_a_key_is_configured(): void
    {
        $key = BackupCrypto::generateKey();
        config(['backup.encryption_key' => $key]);
        config(['database.connections.bk' => ['driver' => 'sqlite', 'database' => $db = sys_get_temp_dir().'/asab-bk-src-'.uniqid().'.sqlite', 'prefix' => '']]);
        $payload = str_repeat("INSERT INTO tenants VALUES ('سري');\n", 60000); // > 1 MB → several chunks
        file_put_contents($db, $payload);
        $originalDefault = config('database.default');
        config(['database.default' => 'bk']);
        $info = app(BackupManager::class)->runFull();
        config(['database.default' => $originalDefault]); // restore whatever the suite runs on (SQLite or MariaDB)
        $this->assertSame('success', $info['status']);
        $this->assertTrue($info['encrypted']);
        $enc = $this->backupPath.'/'.$info['file'];
        $this->assertStringEndsWith('.enc', $enc);
        $this->assertFileDoesNotExist(substr($enc, 0, -4));               // no plaintext left behind
        $this->assertStringNotContainsString('سري', file_get_contents($enc));
        $out = $enc.'.restored';
        $this->artisan('asab:backup:decrypt', ['input' => $enc, 'output' => $out])->assertExitCode(0);
        $this->assertSame($payload, file_get_contents($out));
        // Wrong key and truncated file are rejected.
        config(['backup.encryption_key' => BackupCrypto::generateKey()]);
        $this->artisan('asab:backup:decrypt', ['input' => $enc, 'output' => $out.'2'])->assertExitCode(1);
        config(['backup.encryption_key' => $key]);
        file_put_contents($enc.'.cut', substr(file_get_contents($enc), 0, 2000));
        $this->artisan('asab:backup:decrypt', ['input' => $enc.'.cut', 'output' => $out.'3'])->assertExitCode(1);
        @unlink($db); @unlink($out); @unlink($enc.'.cut');
    }

    public function test_totp_matches_rfc6238_vectors(): void
    {
        $s = Totp::base32Encode('12345678901234567890');
        $this->assertSame('287082', Totp::code($s, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($s, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($s, intdiv(1234567890, 30)));
    }
}
