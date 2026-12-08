<?php
namespace App\Console\Commands;

use App\Services\BackupCrypto;
use Illuminate\Console\Command;

/** V11-F86/F87 — decrypt an encrypted backup for an ISOLATED restore test. Never restore onto production. */
class BackupDecrypt extends Command
{
    protected $signature = 'asab:backup:decrypt {input : path to .enc file} {output : path of the plaintext file to write}';
    protected $description = 'فك تشفير نسخة احتياطية مشفرة لاختبار الاستعادة في بيئة معزولة';

    public function handle(): int
    {
        try {
            BackupCrypto::decryptFile($this->argument('input'), $this->argument('output'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
        $this->info('تم فك التشفير: '.$this->argument('output').' — sha256 '.hash_file('sha256', $this->argument('output')));
        return self::SUCCESS;
    }
}
