<?php

/**
 * V10-F07 — Backup & recovery settings.
 *
 * Backups are stored OUTSIDE the public web root. Restoring is a documented,
 * isolated-environment procedure (see V10_BACKUP_AND_RECOVERY_GUIDE.md) —
 * there is deliberately no web "restore" button in production.
 */
return [
    // Storage location (never under public/).
    'path' => env('BACKUP_PATH', storage_path('app/backups')),

    // How many successful FULL backups are kept before oldest are pruned.
    'retention' => (int) env('BACKUP_RETENTION', 14),

    // Optional external mirroring command run after a successful full backup,
    // e.g. rclone/rsync to off-site storage. {file} is replaced by the dump path.
    // Empty = disabled. Configure only on the server, never commit secrets.
    'remote_cmd' => env('BACKUP_REMOTE_CMD', ''),

    // V11-F86: optional at-rest encryption key for backup files (base64, 32 bytes), SEPARATE from APP_KEY.
    // Generate with: php artisan tinker --execute="echo App\\Services\\BackupCrypto::generateKey();"
    // Store it outside the server too — without it encrypted backups cannot be restored. Empty = off.
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY', ''),

    // Tables never included in a per-company export, even if they carry company_id.
    'company_export_excluded' => ['sessions', 'password_reset_tokens'],
];
