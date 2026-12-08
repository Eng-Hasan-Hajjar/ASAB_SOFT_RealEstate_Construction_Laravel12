<?php
namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;

/**
 * V11-F51/F83/F85/F86 — read-only production readiness report. It changes NOTHING; it only reads the
 * effective configuration so the owner can verify a server before go-live.
 */
class SecurityCheck extends Command
{
    protected $signature = 'asab:security-check {--strict : exit non-zero if any check fails}';
    protected $description = 'فحص إعدادات الأمان للإنتاج (قراءة فقط)';

    public function handle(): int
    {
        $rows = [
            ['APP_ENV=production', app()->environment('production')],
            ['APP_DEBUG=false', !config('app.debug')],
            ['APP_KEY مضبوط', !empty(config('app.key'))],
            ['APP_URL يبدأ بـ https', str_starts_with((string) config('app.url'), 'https://')],
            ['SESSION_SECURE_COOKIE=true', (bool) config('session.secure')],
            ['SESSION_HTTP_ONLY', (bool) config('session.http_only', true)],
            ['SESSION_SAME_SITE lax/strict', in_array(config('session.same_site'), ['lax', 'strict'], true)],
            ['تشفير النسخ الاحتياطية (BACKUP_ENCRYPTION_KEY)', !empty(config('backup.encryption_key'))],
            ['مسار النسخ خارج public', !str_starts_with(realpath((string) config('backup.path')) ?: (string) config('backup.path'), public_path())],
            ['MFA لكل حسابات مالك المنصة', $this->ownersHaveMfa()],
            ['ASAB_ENFORCE_OWNER_MFA=true', (bool) config('asab.enforce_owner_mfa')],
            ['LOG_LEVEL ليس debug', config('logging.channels.'.config('logging.default').'.level', 'debug') !== 'debug' || !app()->environment('production')],
        ];
        $failed = 0;
        foreach ($rows as [$label, $ok]) { $this->line(($ok ? '  ✔ ' : '  ✘ ').$label); if (!$ok) $failed++; }
        $this->newLine();
        $this->line($failed ? "{$failed} بند يحتاج ضبطاً — انظر V11_DEPLOYMENT_CLOUDPANEL.md" : 'جميع البنود مضبوطة.');
        return $this->option('strict') && $failed ? self::FAILURE : self::SUCCESS;
    }

    private function ownersHaveMfa(): bool
    {
        try {
            return User::where('role', 'super_admin')->where('is_active', true)->whereNull('mfa_enabled_at')->doesntExist();
        } catch (\Throwable $e) {
            $this->warn('تعذر الاتصال بقاعدة البيانات لفحص حسابات MFA: '.class_basename($e));
            return false;
        }
    }
}
