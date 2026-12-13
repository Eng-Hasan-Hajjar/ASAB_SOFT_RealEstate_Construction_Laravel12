<?php
namespace App\Services\Assistant;

use App\Services\LocalAssistant;

/**
 * Local Arabic text handling for the assistant: normalisation (digits, hamza, ta marbuta, tashkeel),
 * light prefix/suffix stripping, Arabic number words, and bounded typo tolerance.
 * Pure PHP — no external service, no model.
 */
final class ArabicText
{
    private const PREFIXES = ['وبال', 'فبال', 'وال', 'فال', 'بال', 'كال', 'لل', 'ال', 'و', 'ف', 'ب', 'ل', 'ك'];
    private const SUFFIXES = ['اتها', 'اتهم', 'ات', 'ين', 'ون', 'يه', 'ها', 'هم', 'نا', 'كم', 'ه', 'ي'];
    public const NUMBER_WORDS = [
        'واحد' => 1, 'واحده' => 1, 'اثنين' => 2, 'اثنان' => 2, 'ثنين' => 2, 'ثلاث' => 3, 'ثلاثه' => 3, 'تلات' => 3, 'تلاته' => 3,
        'اربع' => 4, 'اربعه' => 4, 'خمس' => 5, 'خمسه' => 5, 'ست' => 6, 'سته' => 6, 'سبع' => 7, 'سبعه' => 7, 'ثمان' => 8, 'ثمانيه' => 8, 'تمانيه' => 8,
        'تسع' => 9, 'تسعه' => 9, 'عشر' => 10, 'عشره' => 10, 'احدعشر' => 11, 'اثنعشر' => 12,
    ];

    public static function normalize(string $s): string
    {
        $s = LocalAssistant::normalize($s);
        // Common chat spellings: «كهربا», «اللي», «هال», duplicated letters «كتيييير».
        $s = preg_replace('/(\p{Arabic})\1{2,}/u', '$1', $s);
        return $s;
    }

    /** @return string[] */
    public static function tokens(string $normalized): array
    {
        return array_values(array_filter(explode(' ', $normalized), fn ($t) => $t !== ''));
    }

    /** All plausible stems of a token (the token itself, without prefixes, without suffixes). */
    public static function stems(string $token): array
    {
        $out = [$token];
        foreach (self::PREFIXES as $p) {
            if (mb_strlen($token) - mb_strlen($p) >= 2 && str_starts_with($token, $p)) { $out[] = mb_substr($token, mb_strlen($p)); }
        }
        foreach ($out as $t) {
            foreach (self::SUFFIXES as $s) {
                if (mb_strlen($t) - mb_strlen($s) >= 2 && str_ends_with($t, $s)) $out[] = mb_substr($t, 0, -mb_strlen($s));
            }
        }
        return array_values(array_unique($out));
    }

    /**
     * Does the question contain the synonym? Multi-word synonyms are matched as whole phrases;
     * single words match on stems, on a prefix (synonym of 4+ letters) or with one typo (6+ letters).
     */
    public static function has(string $normalized, string $synonym): bool
    {
        $syn = self::normalize($synonym);
        if ($syn === '') return false;
        if (str_contains($syn, ' ')) return preg_match('/(?:^|\s)(?:و|ف)?(?:ال)?'.preg_quote($syn, '/').'(?:\s|$)/u', $normalized) === 1;
        foreach (self::tokens($normalized) as $token) {
            foreach (self::stems($token) as $stem) {
                if ($stem === $syn) return true;
                if (mb_strlen($syn) >= 4 && str_starts_with($stem, $syn)) return true;
                if (mb_strlen($syn) >= 6 && mb_strlen($stem) >= 6 && abs(mb_strlen($stem) - mb_strlen($syn)) <= 1 && self::distance($stem, $syn) <= 1) return true;
            }
        }
        return false;
    }

    public static function hasAny(string $normalized, array $synonyms): bool
    {
        foreach ($synonyms as $s) if (self::has($normalized, $s)) return true;
        return false;
    }

    /** Integer from digits or Arabic number words («ثلاثة أشهر», «3 شهور», «شهرين»). */
    public static function numberBefore(string $normalized, string $unitPattern): ?int
    {
        if (preg_match('/(\d{1,3})\s*(?:'.$unitPattern.')/u', $normalized, $m)) return (int) $m[1];
        foreach (self::NUMBER_WORDS as $w => $n) {
            if (preg_match('/(?:^|\s)'.$w.'\s+(?:'.$unitPattern.')/u', $normalized)) return $n;
        }
        return null;
    }

    /** Unicode-safe Levenshtein distance (bounded inputs only). */
    public static function distance(string $a, string $b): int
    {
        $a = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY); $b = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY);
        $n = count($a); $m = count($b);
        if ($n > 40 || $m > 40) return 99;
        $prev = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $cur = [$i];
            for ($j = 1; $j <= $m; $j++) {
                $cur[$j] = min($prev[$j] + 1, $cur[$j - 1] + 1, $prev[$j - 1] + ($a[$i - 1] === $b[$j - 1] ? 0 : 1));
            }
            $prev = $cur;
        }
        return $prev[$m];
    }
}
