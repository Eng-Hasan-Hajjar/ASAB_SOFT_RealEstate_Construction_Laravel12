<?php
namespace App\Support;

/**
 * V11-F84/F85 — RFC 6238 TOTP (SHA-1, 6 digits, 30 s), compatible with Google Authenticator,
 * Microsoft Authenticator, 1Password, etc. Implemented in-house to avoid a new dependency.
 */
final class Totp
{
    private const ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

    public static function generateSecret(int $bytes = 20): string { return self::base32Encode(random_bytes($bytes)); }

    public static function base32Encode(string $data): string
    {
        $bits = ''; foreach (str_split($data) as $c) $bits .= str_pad(decbin(ord($c)), 8, '0', STR_PAD_LEFT);
        $out = ''; foreach (str_split($bits, 5) as $chunk) $out .= self::ALPHABET[bindec(str_pad($chunk, 5, '0'))];
        return $out;
    }

    public static function base32Decode(string $b32): string
    {
        $b32 = strtoupper(preg_replace('/[^A-Za-z2-7]/', '', $b32));
        $bits = ''; foreach (str_split($b32) as $c) $bits .= str_pad(decbin(strpos(self::ALPHABET, $c)), 5, '0', STR_PAD_LEFT);
        $out = ''; foreach (str_split($bits, 8) as $byte) if (strlen($byte) === 8) $out .= chr(bindec($byte));
        return $out;
    }

    public static function code(string $secret, ?int $timestep = null): string
    {
        $timestep ??= intdiv(time(), 30);
        $hash = hash_hmac('sha1', pack('N*', 0, $timestep), self::base32Decode($secret), true);
        $o = ord($hash[19]) & 0x0f;
        $n = ((ord($hash[$o]) & 0x7f) << 24) | (ord($hash[$o + 1]) << 16) | (ord($hash[$o + 2]) << 8) | ord($hash[$o + 3]);
        return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
    }

    /** Returns the matched timestep (±1 window for clock drift) or null. */
    public static function verify(string $secret, string $code, int $window = 1): ?int
    {
        $code = preg_replace('/\D/', '', $code);
        if (strlen($code) !== 6) return null;
        $now = intdiv(time(), 30);
        for ($i = -$window; $i <= $window; $i++) if (hash_equals(self::code($secret, $now + $i), $code)) return $now + $i;
        return null;
    }

    public static function uri(string $secret, string $account, string $issuer = 'ASAB SOFT'): string
    {
        return 'otpauth://totp/'.rawurlencode($issuer.':'.$account).'?secret='.$secret.'&issuer='.rawurlencode($issuer).'&algorithm=SHA1&digits=6&period=30';
    }
}
