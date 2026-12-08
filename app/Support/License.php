<?php
namespace App\Support;

/**
 * V11-F61–F63/F66/F70 — licence status of THIS deployment.
 *
 * SaaS (ASAB_EDITION=saas, default): ASAB SOFT hosts everything; customers' rights are their
 *   subscriptions (see Subscriptions). No licence file, no device fingerprint, no dongle.
 * Installed (ASAB_EDITION=installed): the customer's server must hold a licence file signed by
 *   ASAB SOFT with Ed25519. Verification is OFFLINE (public key only): a missing internet connection
 *   never invalidates a licence (F66); only the signed dates do. The PRIVATE signing key never ships —
 *   licences are issued by ASAB SOFT with a separate internal tool (not part of this repository).
 *
 * File format: {"payload":{"licensee":"…","edition":"installed","issued_at":"Y-m-d","expires_at":"Y-m-d",
 *   "grace_days":14,"max_users":50,"modules":["construction"]},"signature":"<base64 ed25519>"}
 */
final class License
{
    public static function canonical(array $payload): string
    {
        ksort($payload);
        return json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** @return array{edition:string,state:string,message:string,payload:?array} */
    public static function status(): array
    {
        $edition = config('subscriptions.edition', 'saas');
        if ($edition !== 'installed') return ['edition' => 'saas', 'state' => 'not_required', 'message' => 'نسخة سحابية: لا يلزم ملف ترخيص.', 'payload' => null];
        $path = config('subscriptions.license_path');
        $pub = base64_decode((string) config('subscriptions.license_public_key'), true);
        if (!$pub || strlen($pub) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) return self::r('invalid', 'المفتاح العام للترخيص غير مضبوط.');
        if (!is_file($path)) return self::r('missing', 'ملف الترخيص غير موجود.');
        $doc = json_decode((string) file_get_contents($path), true);
        $sig = base64_decode((string) ($doc['signature'] ?? ''), true);
        if (!is_array($doc['payload'] ?? null) || !$sig || strlen($sig) !== SODIUM_CRYPTO_SIGN_BYTES) return self::r('invalid', 'ملف الترخيص تالف.');
        if (!sodium_crypto_sign_verify_detached($sig, self::canonical($doc['payload']), $pub)) return self::r('invalid', 'توقيع الترخيص غير صحيح.');
        $p = $doc['payload'];
        if (($p['edition'] ?? '') !== 'installed') return self::r('invalid', 'الترخيص ليس لنسخة مُنصّبة.', $p);
        $today = date('Y-m-d');
        $graceUntil = date('Y-m-d', strtotime(($p['expires_at'] ?? '1970-01-01').' +'.(int) ($p['grace_days'] ?? 0).' days'));
        if ($today <= ($p['expires_at'] ?? '')) return self::r('valid', 'الترخيص ساري حتى '.$p['expires_at'].'.', $p);
        if ($today <= $graceUntil) return self::r('grace', 'انتهى الترخيص؛ فترة السماح حتى '.$graceUntil.'.', $p);
        return self::r('expired', 'انتهى الترخيص وفترة السماح.', $p);
    }

    private static function r(string $state, string $message, ?array $payload = null): array
    {
        return ['edition' => 'installed', 'state' => $state, 'message' => $message, 'payload' => $payload];
    }

    /** Read-only only when enforcement is switched on AND an installed edition's licence is not usable. */
    public static function restrictsWrites(): bool
    {
        return Subscriptions::enforcing() && in_array(self::status()['state'], ['missing', 'invalid', 'expired'], true);
    }
}
