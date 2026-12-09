<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\OperationalAlertGenerator;
use Illuminate\Console\Command;

class GenerateOperationalAlerts extends Command
{
    protected $signature = 'asab:generate-alerts {--company= : Restrict generation to one existing company id}';
    protected $description = 'Refresh internal operational alerts without external messages or business changes';

    public function handle(OperationalAlertGenerator $generator): int
    {
        $companyId = $this->option('company');
        $query = Company::query()->where('is_active', true);
        if ($companyId !== null) $query->whereKey((int) $companyId);
        $total = 0;
        $query->chunkById(50, function ($companies) use ($generator, &$total) {
            foreach ($companies as $company) {
                $total += $generator->generateCompany($company);
            }
        });
        $this->info('Internal alerts refreshed. Active alerts: '.$total);
        return self::SUCCESS;
    }
}
