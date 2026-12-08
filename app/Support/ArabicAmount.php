<?php
namespace App\Support;

/**
 * V11-F38 — amount in Arabic words for receipts ("فقط ألف ومائتان وخمسون ريالاً سعودياً لا غير").
 * Covers 0 … 999,999,999,999 with the common accounting forms (dual, 3–10 plural, 11+ singular).
 * Fractions use هللة (SAR, 2 decimals) or فلس (BHD, 3 decimals).
 */
final class ArabicAmount
{
    private const ONES = ['', 'واحد', 'اثنان', 'ثلاثة', 'أربعة', 'خمسة', 'ستة', 'سبعة', 'ثمانية', 'تسعة'];
    private const TEENS = ['عشرة', 'أحد عشر', 'اثنا عشر', 'ثلاثة عشر', 'أربعة عشر', 'خمسة عشر', 'ستة عشر', 'سبعة عشر', 'ثمانية عشر', 'تسعة عشر'];
    private const TENS = ['', '', 'عشرون', 'ثلاثون', 'أربعون', 'خمسون', 'ستون', 'سبعون', 'ثمانون', 'تسعون'];
    private const HUNDREDS = ['', 'مائة', 'مائتان', 'ثلاثمائة', 'أربعمائة', 'خمسمائة', 'ستمائة', 'سبعمائة', 'ثمانمائة', 'تسعمائة'];
    /** [singular, dual, plural(3-10)] */
    private const SCALES = [1 => ['ألف', 'ألفان', 'آلاف'], 2 => ['مليون', 'مليونان', 'ملايين'], 3 => ['مليار', 'ملياران', 'مليارات']];

    public static function below1000(int $n): string
    {
        $parts = [];
        $h = intdiv($n, 100); $rest = $n % 100;
        if ($h) $parts[] = self::HUNDREDS[$h];
        if ($rest >= 10 && $rest < 20) $parts[] = self::TEENS[$rest - 10];
        elseif ($rest) {
            $o = $rest % 10; $t = intdiv($rest, 10);
            if ($o && $t) $parts[] = self::ONES[$o].' و'.self::TENS[$t];
            elseif ($o) $parts[] = self::ONES[$o];
            else $parts[] = self::TENS[$t];
        }
        return implode(' و', $parts);
    }

    public static function integer(int $n): string
    {
        if ($n === 0) return 'صفر';
        $groups = [];
        for ($i = 0; $n > 0 && $i <= 3; $i++) { $groups[$i] = $n % 1000; $n = intdiv($n, 1000); }
        $parts = [];
        for ($i = count($groups) - 1; $i >= 0; $i--) {
            $g = $groups[$i];
            if (!$g) continue;
            if ($i === 0) { $parts[] = self::below1000($g); continue; }
            [$one, $two, $many] = self::SCALES[$i];
            $tail = $g % 100;
            if ($g === 1) $parts[] = $one;
            elseif ($g === 2) $parts[] = $two;
            elseif ($g <= 10) $parts[] = self::below1000($g).' '.$many;
            // Accusative singular after 11..99 (أحد عشر ألفاً، مائة وخمسون ألفاً); genitive after round hundreds (مائة ألف).
            else $parts[] = self::below1000($g).' '.$one.($tail >= 11 ? 'اً' : '');
        }
        // When the scale word is the last word, it is read before the currency noun: "أحد عشر ألف ريال".
        $last = count($parts) - 1;
        $parts[$last] = preg_replace('/(ألف|مليون|مليار)اً$/u', '$1', $parts[$last]);
        return implode(' و', $parts);
    }

    public static function money(float|string $amount, string $currency = 'SAR'): string
    {
        $decimals = $currency === 'BHD' ? 3 : 2;
        $amount = round((float) $amount, $decimals);
        $int = (int) floor($amount);
        $frac = (int) round(($amount - $int) * (10 ** $decimals));
        [$unit, $sub] = match ($currency) {
            // Uninflected currency names, as commonly printed on Saudi/Bahraini receipts.
            'BHD' => ['دينار بحريني', 'فلس'],
            default => ['ريال سعودي', 'هللة'],
        };
        $text = 'فقط '.self::integer($int).' '.$unit;
        if ($frac > 0) $text .= ' و'.self::integer($frac).' '.$sub;
        return $text.' لا غير';
    }
}
