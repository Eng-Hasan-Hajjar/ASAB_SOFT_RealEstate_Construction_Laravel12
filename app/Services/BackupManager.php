<?php

namespace App\Services;

use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V10-F07 — Backup & Recovery.
 *
 * Two clearly separated artifact types:
 *  - FULL platform backup (database dump). Platform-owner responsibility only.
 *  - Per-company export (JSON, that company's rows only). Safe to hand to a
 *    company — it can never contain another tenant's data.
 *
 * Files live outside public/ and every run writes a sidecar manifest with the
 * result, size and checksum so integrity is verifiable before any restore.
 */
final class BackupManager
{
    public function path(): string
    {
        $path = config('backup.path');
        if (! is_dir($path)) mkdir($path, 0770, true);
        return $path;
    }

    /** Full database backup. Returns the created file info. */
    public function runFull(?int $userId = null): array
    {
        $connection = config('database.default');
        $driver = config("database.connections.$connection.driver");
        $stamp = $this->stamp();
        $name = 'asab-full-'.$stamp;
        $file = $this->path().'/'.$name.'.sql';

        try {
            match ($driver) {
                'mysql', 'mariadb' => $this->dumpMysql($connection, $file),
                'sqlite' => $this->dumpSqlite($connection, $file),
                default => throw new \RuntimeException('نسخ احتياطي آلي غير مدعوم لهذا المحرك: '.$driver),
            };
            $file = $this->encryptIfConfigured($file);
            $info = $this->manifest($file, $name, 'full', null, 'success', $userId);
            $this->mirror($file);
        } catch (\Throwable $e) {
            report($e);
            $info = $this->manifest($file, $name, 'full', null, 'failed: '.$e->getMessage(), $userId);
        }

        $this->prune();
        return $info;
    }

    /** Per-company JSON export — contains ONLY the given company's rows. */
    public function runCompanyExport(Company $company, ?int $userId = null): array
    {
        $stamp = $this->stamp();
        $name = 'asab-company-'.$company->id.'-'.$stamp;
        $file = $this->path().'/'.$name.'.json';

        try {
            $payload = [
                'company' => $company->only(['id', 'name', 'slug', 'country_code', 'currency', 'city']),
                'exported_at' => now()->toIso8601String(),
                'tables' => [],
            ];
            foreach (Schema::getTables() as $table) {
                $tableName = $table['name'];
                if (in_array($tableName, config('backup.company_export_excluded', []), true)) continue;
                if (! Schema::hasColumn($tableName, 'company_id')) continue;
                $rows = DB::table($tableName)->where('company_id', $company->id)->get();
                if ($rows->isEmpty()) continue;
                $payload['tables'][$tableName] = $rows->map(fn ($r) => (array) $r)->all();
            }
            file_put_contents($file, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
            $file = $this->encryptIfConfigured($file);
            $info = $this->manifest($file, $name, 'company', $company->id, 'success', $userId);
        } catch (\Throwable $e) {
            report($e);
            $info = $this->manifest($file, $name, 'company', $company->id, 'failed: '.$e->getMessage(), $userId);
        }
        return $info;
    }

    /** List known backups from their sidecar manifests, newest first. */
    public function list(): array
    {
        $items = [];
        foreach (glob($this->path().'/*.manifest.json') ?: [] as $manifestFile) {
            $meta = json_decode((string) file_get_contents($manifestFile), true);
            if (! is_array($meta)) continue;
            $meta['exists'] = is_file($this->path().'/'.$meta['file']);
            if ($meta['exists']) $meta['size'] = filesize($this->path().'/'.$meta['file']);
            $items[] = $meta;
        }
        usort($items, fn ($a, $b) => strcmp($b['created_at'], $a['created_at']));
        return $items;
    }

    /** Absolute path of a known backup file (validated against the manifest list). */
    public function filePath(string $name): ?string
    {
        foreach ($this->list() as $item) {
            if ($item['name'] === $name && $item['exists']) {
                $path = $this->path().'/'.$item['file'];
                return str_starts_with(realpath($path) ?: '', realpath($this->path())) ? $path : null;
            }
        }
        return null;
    }

    /** Keep the newest N successful full backups, prune older ones (with their manifests). */
    public function prune(): void
    {
        $keep = max(1, (int) config('backup.retention', 14));
        $full = array_values(array_filter($this->list(), fn ($i) => $i['kind'] === 'full' && $i['status'] === 'success' && $i['exists']));
        foreach (array_slice($full, $keep) as $old) {
            @unlink($this->path().'/'.$old['file']);
            @unlink($this->path().'/'.$old['name'].'.manifest.json');
        }
    }

    private function dumpMysql(string $connection, string $file): void
    {
        $cfg = config("database.connections.$connection");
        $bin = env('MYSQLDUMP_PATH', 'mysqldump');
        $cmd = sprintf(
            '%s --single-transaction --routines --no-tablespaces -h %s -P %s -u %s %s %s > %s',
            escapeshellarg($bin),
            escapeshellarg($cfg['host'] ?? '127.0.0.1'),
            escapeshellarg((string) ($cfg['port'] ?? '3306')),
            escapeshellarg($cfg['username'] ?? ''),
            ! empty($cfg['password']) ? '-p'.escapeshellarg($cfg['password']) : '',
            escapeshellarg($cfg['database'] ?? ''),
            escapeshellarg($file)
        );
        exec($cmd.' 2>&1', $out, $code);
        if ($code !== 0 || ! is_file($file) || filesize($file) === 0) {
            @unlink($file);
            throw new \RuntimeException('mysqldump فشل: '.implode(' ', array_slice($out, 0, 3)));
        }
    }

    private function dumpSqlite(string $connection, string $file): void
    {
        $database = config("database.connections.$connection.database");
        if (! is_file($database)) throw new \RuntimeException('ملف قاعدة البيانات غير موجود.');
        if (! copy($database, $file)) throw new \RuntimeException('تعذر نسخ ملف قاعدة البيانات.');
    }

    /**
     * Timestamp with a short random suffix — two backups started inside the
     * same second must never overwrite each other's file or manifest.
     */
    private function stamp(): string
    {
        return now()->format('Y-m-d_His').'-'.bin2hex(random_bytes(3));
    }

    private function manifest(string $file, string $name, string $kind, ?int $companyId, string $status, ?int $userId): array
    {
        $info = [
            'name' => $name,
            'file' => basename($file),
            'kind' => $kind, // full | company
            'company_id' => $companyId,
            'created_at' => now()->toIso8601String(),
            'created_by' => $userId,
            'status' => $status,
            'size' => is_file($file) ? filesize($file) : 0,
            'sha256' => is_file($file) ? hash_file('sha256', $file) : null,
            'encrypted' => str_ends_with($file, '.enc'),
        ];
        file_put_contents($this->path().'/'.$name.'.manifest.json', json_encode($info, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
        return $info;
    }

    /** V11-F86: replace the plaintext dump by its encrypted form when a backup key is configured. */
    private function encryptIfConfigured(string $file): string
    {
        if (! BackupCrypto::enabled()) return $file;
        $enc = $file.'.enc';
        BackupCrypto::encryptFile($file, $enc);
        @unlink($file);
        return $enc;
    }

    /** Optional external mirroring (rclone/rsync/…) — configured on the server only. */
    private function mirror(string $file): void
    {
        $cmd = trim((string) config('backup.remote_cmd', ''));
        if ($cmd === '') return;
        $full = str_replace('{file}', escapeshellarg($file), $cmd);
        exec($full.' 2>&1', $out, $code);
        if ($code !== 0) report(new \RuntimeException('فشل النسخ الخارجي للنسخة الاحتياطية: '.implode(' ', array_slice($out, 0, 3))));
    }
}
