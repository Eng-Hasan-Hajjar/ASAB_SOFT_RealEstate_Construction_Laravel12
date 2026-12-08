<?php
namespace App\Console\Commands;
use App\Support\License;
use Illuminate\Console\Command;
/** V11-F62/F63 — show the licence state of this deployment (read-only). */
class LicenseStatus extends Command
{
    protected $signature = 'asab:license:status';
    protected $description = 'عرض حالة ترخيص هذه النسخة (سحابية أو مُنصّبة)';
    public function handle(): int
    {
        $s = License::status();
        $this->line('edition: '.$s['edition'].' · state: '.$s['state']);
        $this->line($s['message']);
        if ($s['payload']) $this->line(json_encode($s['payload'], JSON_UNESCAPED_UNICODE));
        return in_array($s['state'], ['valid', 'grace', 'not_required'], true) ? self::SUCCESS : self::FAILURE;
    }
}
