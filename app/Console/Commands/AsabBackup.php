<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\BackupManager;
use Illuminate\Console\Command;

/**
 * V10-F07 — asab:backup
 *
 *   php artisan asab:backup              → full platform database backup (owner ops)
 *   php artisan asab:backup --company=3  → per-company JSON export (that tenant only)
 *
 * Scheduled daily (see routes/console.php). Restore is a documented manual
 * procedure in an isolated environment — never a web button.
 */
class AsabBackup extends Command
{
    protected $signature = 'asab:backup {--company= : Company id or slug for a per-company export}';
    protected $description = 'Run a full platform backup or a per-company data export';

    public function handle(BackupManager $backups): int
    {
        if ($companyRef = $this->option('company')) {
            $company = Company::where('id', is_numeric($companyRef) ? (int) $companyRef : -1)
                ->orWhere('slug', $companyRef)->first();
            if (! $company) {
                $this->error('لم يتم العثور على الشركة المحددة.');
                return self::FAILURE;
            }
            $info = $backups->runCompanyExport($company);
            $this->info('تصدير الشركة «'.$company->name.'»: '.$info['status'].' — '.$info['file'].' ('.$info['size'].' bytes)');
            return str_starts_with($info['status'], 'failed') ? self::FAILURE : self::SUCCESS;
        }

        $info = $backups->runFull();
        $this->info('نسخ احتياطي كامل: '.$info['status'].' — '.$info['file'].' ('.$info['size'].' bytes)');
        return str_starts_with($info['status'], 'failed') ? self::FAILURE : self::SUCCESS;
    }
}
