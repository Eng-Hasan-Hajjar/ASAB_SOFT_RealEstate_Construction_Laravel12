<?php
namespace App\Services;

/**
 * V11-F86 — at-rest encryption of backup files (libsodium secretstream, XChaCha20-Poly1305, chunked so
 * large dumps never need to fit in memory). Enabled only when BACKUP_ENCRYPTION_KEY is set: a
 * base64-encoded 32-byte key that is deliberately SEPARATE from APP_KEY and must be stored outside the
 * server (password manager / vault). Losing it makes encrypted backups unrecoverable — see the guide.
 */
final class BackupCrypto
{
    private const MAGIC = "ASABENC1";
    private const CHUNK = 1048576;

    public static function key(): ?string
    {
        $raw = (string) config('backup.encryption_key', '');
        if ($raw === '') return null;
        $key = base64_decode(str_starts_with($raw, 'base64:') ? substr($raw, 7) : $raw, true);
        if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_KEYBYTES) {
            throw new \RuntimeException('BACKUP_ENCRYPTION_KEY غير صالح: يجب أن يكون 32 بايت بترميز base64.');
        }
        return $key;
    }

    public static function enabled(): bool { return self::key() !== null; }

    public static function generateKey(): string { return 'base64:'.base64_encode(sodium_crypto_secretstream_xchacha20poly1305_keygen()); }

    public static function encryptFile(string $in, string $out, ?string $key = null): void
    {
        $key ??= self::key();
        if (!$key) throw new \RuntimeException('لا يوجد مفتاح تشفير للنسخ الاحتياطية.');
        $src = fopen($in, 'rb'); $dst = fopen($out, 'wb');
        if (!$src || !$dst) throw new \RuntimeException('تعذر فتح ملف النسخة للتشفير.');
        [$state, $header] = sodium_crypto_secretstream_xchacha20poly1305_init_push($key);
        fwrite($dst, self::MAGIC.$header);
        while (!feof($src)) {
            $chunk = fread($src, self::CHUNK);
            $tag = feof($src) ? SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL : SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_MESSAGE;
            $c = sodium_crypto_secretstream_xchacha20poly1305_push($state, (string) $chunk, '', $tag);
            fwrite($dst, pack('N', strlen($c)).$c);
        }
        fclose($src); fclose($dst);
    }

    public static function decryptFile(string $in, string $out, ?string $key = null): void
    {
        $key ??= self::key();
        if (!$key) throw new \RuntimeException('لا يوجد مفتاح تشفير للنسخ الاحتياطية.');
        $src = fopen($in, 'rb');
        if (!$src || fread($src, strlen(self::MAGIC)) !== self::MAGIC) throw new \RuntimeException('الملف ليس نسخة مشفرة من عصب سوفت.');
        $header = fread($src, SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_HEADERBYTES);
        $state = sodium_crypto_secretstream_xchacha20poly1305_init_pull($header, $key);
        $dst = fopen($out, 'wb'); $final = false;
        while (!feof($src) && ($len = fread($src, 4)) !== '' && strlen($len) === 4) {
            $c = fread($src, unpack('N', $len)[1]);
            $res = sodium_crypto_secretstream_xchacha20poly1305_pull($state, $c);
            if ($res === false) { fclose($dst); @unlink($out); throw new \RuntimeException('فشل فك التشفير: المفتاح خاطئ أو الملف تالف.'); }
            [$plain, $tag] = $res;
            fwrite($dst, $plain);
            if ($tag === SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_TAG_FINAL) { $final = true; break; }
        }
        fclose($src); fclose($dst);
        if (!$final) { @unlink($out); throw new \RuntimeException('الملف مقطوع: لم يُعثر على نهاية النسخة المشفرة.'); }
    }
}
