<?php
namespace App\Services\Assistant;

use Carbon\CarbonImmutable;

/**
 * Relative and absolute periods in Arabic/English: اليوم، أمس، هذا الأسبوع، الشهر الماضي، آخر ثلاثة أشهر،
 * هذه السنة، نوفمبر / تشرين الثاني [2026]، 2026-11، من 2026-01-01 إلى 2026-03-31.
 * Returns null when the question names no period (each intent then applies, and states, its default).
 */
final class PeriodParser
{
    private const MONTHS = [
        1 => ['يناير', 'كانون الثاني', 'january', 'jan'], 2 => ['فبراير', 'شباط', 'february', 'feb'], 3 => ['مارس', 'اذار', 'march'],
        4 => ['ابريل', 'نيسان', 'april', 'apr'], 5 => ['مايو', 'ايار', 'may'], 6 => ['يونيو', 'حزيران', 'june', 'jun'],
        7 => ['يوليو', 'تموز', 'july', 'jul'], 8 => ['اغسطس', 'اب', 'august', 'aug'], 9 => ['سبتمبر', 'ايلول', 'september', 'sep'],
        10 => ['اكتوبر', 'تشرين الاول', 'october', 'oct'], 11 => ['نوفمبر', 'تشرين الثاني', 'november', 'nov'], 12 => ['ديسمبر', 'كانون الاول', 'december', 'dec'],
    ];

    /** @return array{from:string,to:string,label:string,key:string}|null */
    public static function parse(string $q, ?CarbonImmutable $today = null): ?array
    {
        $t = $today ?? CarbonImmutable::today();
        $p = fn (CarbonImmutable $f, CarbonImmutable $to, string $label, string $key) => ['from' => $f->toDateString(), 'to' => $to->toDateString(), 'label' => $label, 'key' => $key];

        if (preg_match('/(\d{4})\s*(\d{2})\s*(\d{2})\s+(?:الى|حتى|لغايه|to|until|و)\s+(\d{4})\s*(\d{2})\s*(\d{2})/u', $q, $m)
            && checkdate((int) $m[2], (int) $m[3], (int) $m[1]) && checkdate((int) $m[5], (int) $m[6], (int) $m[4])) {
            $f = CarbonImmutable::create((int) $m[1], (int) $m[2], (int) $m[3]); $to = CarbonImmutable::create((int) $m[4], (int) $m[5], (int) $m[6]);
            if ($to->lt($f)) [$f, $to] = [$to, $f];
            return $p($f, $to, 'من '.$f->toDateString().' إلى '.$to->toDateString(), 'custom');
        }
        if (preg_match('/(?:^|\s)(?:اليوم|today|هاليوم)(?:\s|$)/u', $q)) return $p($t, $t, 'اليوم '.$t->toDateString(), 'today');
        if (preg_match('/(?:^|\s)(?:امس|البارحه|مبارح|yesterday)(?:\s|$)/u', $q)) { $y = $t->subDay(); return $p($y, $y, 'أمس '.$y->toDateString(), 'yesterday'); }

        $n = ArabicText::numberBefore($q, 'شهور|اشهر|شهر|months|month');
        if (preg_match('/(?:^|\s)(?:اخر|خلال|في اخر|اخر ال|last|past)\s+/u', $q) || preg_match('/(?:^|\s)شهرين(?:\s|$)/u', $q)) {
            if (preg_match('/(?:^|\s)شهرين(?:\s|$)/u', $q)) $n = 2;
            if ($n) {
                $n = max(1, min(24, $n));
                return $p($t->startOfMonth()->subMonthsNoOverflow($n - 1), $t, 'آخر '.$n.' أشهر (من '.$t->startOfMonth()->subMonthsNoOverflow($n - 1)->toDateString().' حتى اليوم)', 'last_'.$n.'_months');
            }
            $d = ArabicText::numberBefore($q, 'يوم|ايام|days|day');
            if ($d) { $d = max(1, min(366, $d)); return $p($t->subDays($d - 1), $t, 'آخر '.$d.' يوماً', 'last_'.$d.'_days'); }
            if (preg_match('/(?:^|\s)(?:اسبوعين)(?:\s|$)/u', $q)) return $p($t->subDays(13), $t, 'آخر أسبوعين', 'last_14_days');
        }
        if (preg_match('/(?:الاسبوع|اسبوع|week)\s*(?:الماضي|السابق|اللي فات|last)/u', $q)) {
            $s = $t->subWeek()->startOfWeek(CarbonImmutable::SATURDAY);
            return $p($s, $s->addDays(6), 'الأسبوع الماضي', 'last_week');
        }
        if (preg_match('/(?:هذا|هالـ?|هال|this)\s*(?:الاسبوع|اسبوع|week)/u', $q) || preg_match('/(?:^|\s)(?:الاسبوع الحالي|هالاسبوع)(?:\s|$)/u', $q)) {
            return $p($t->startOfWeek(CarbonImmutable::SATURDAY), $t, 'هذا الأسبوع', 'this_week');
        }
        if (preg_match('/(?:الشهر|شهر|month)\s*(?:الماضي|السابق|اللي فات|الفائت|last|previous)|last month/u', $q)) {
            $m = $t->subMonthNoOverflow();
            return $p($m->startOfMonth(), $m->endOfMonth(), 'الشهر الماضي ('.$m->format('Y-m').')', 'last_month');
        }
        if (preg_match('/(?:هذا الشهر|هالشهر|الشهر الحالي|الشهر هذا|this month)/u', $q)) {
            return $p($t->startOfMonth(), $t, 'هذا الشهر ('.$t->format('Y-m').' حتى اليوم)', 'this_month');
        }
        if (preg_match('/(?:السنه|سنه|العام|year)\s*(?:الماضيه|السابقه|الفائته|last)/u', $q)) {
            $y = $t->subYear();
            return $p($y->startOfYear(), $y->endOfYear(), 'السنة الماضية ('.$y->year.')', 'last_year');
        }
        if (preg_match('/(?:هذه السنه|هالسنه|السنه الحاليه|هذا العام|العام الحالي|this year)/u', $q)) {
            return $p($t->startOfYear(), $t, 'هذه السنة ('.$t->year.' حتى اليوم)', 'this_year');
        }
        if (preg_match('/(?:^|\s)(20\d{2})\s*(0[1-9]|1[0-2])(?:\s|$)/u', $q, $m)) {
            $f = CarbonImmutable::create((int) $m[1], (int) $m[2], 1);
            return $p($f, $f->endOfMonth(), 'شهر '.$f->format('Y-m'), 'month_'.$f->format('Y_m'));
        }
        foreach (self::MONTHS as $num => $names) {
            foreach ($names as $name) {
                if (!preg_match('/(?:^|\s)(?:في |شهر |ب)?'.preg_quote($name, '/').'(?:\s+(20\d{2}))?(?:\s|$)/u', $q, $m)) continue;
                if (mb_strlen($name) <= 3 && !preg_match('/[a-z]/', $name)) continue; // «اب» alone is too ambiguous in Arabic
                $year = isset($m[1]) && $m[1] !== '' ? (int) $m[1] : ($num > $t->month ? $t->year - 1 : $t->year);
                $f = CarbonImmutable::create($year, $num, 1);
                $to = $f->endOfMonth()->gt($t) ? $t : $f->endOfMonth();
                return $p($f, $to, 'شهر '.$f->format('Y-m'), 'month_'.$f->format('Y_m'));
            }
        }
        if (preg_match('/(?:^|\s)(20\d{2})(?:\s|$)/u', $q, $m) && (int) $m[1] <= $t->year) {
            $f = CarbonImmutable::create((int) $m[1], 1, 1);
            $to = $f->endOfYear()->gt($t) ? $t : $f->endOfYear();
            return $p($f, $to, 'سنة '.$m[1], 'year_'.$m[1]);
        }
        return null;
    }

    /** The equal-length period immediately before [from, to]. */
    public static function previous(array $period): array
    {
        $f = CarbonImmutable::parse($period['from']); $t = CarbonImmutable::parse($period['to']);
        $days = $f->diffInDays($t) + 1;
        // Month-to-date compares with the same days of the previous month (1 → same day).
        if (($period['key'] ?? '') === 'this_month' || ($f->day === 1 && $f->isSameMonth($t) && !$t->isSameDay($t->endOfMonth()))) {
            $pf = $f->subMonthNoOverflow()->startOfMonth();
            $pt = $pf->addDays(min($t->day, $pf->daysInMonth) - 1);
            return ['from' => $pf->toDateString(), 'to' => $pt->toDateString(), 'label' => 'الفترة المماثلة من الشهر السابق ('.$pf->toDateString().' ← '.$pt->toDateString().')', 'key' => 'previous'];
        }
        // Whole calendar months compare with the same number of whole months before them.
        if ($f->day === 1 && ($t->isSameDay($t->endOfMonth()) || str_starts_with($period['key'], 'last_') && str_ends_with($period['key'], '_months'))) {
            $months = ($t->year - $f->year) * 12 + $t->month - $f->month + 1;
            $pf = $f->subMonthsNoOverflow($months);
            $pt = $t->isSameDay($t->endOfMonth()) ? $f->subDay() : $pf->addMonthsNoOverflow($months - 1)->startOfMonth()->addDays(min($t->day, $pf->addMonthsNoOverflow($months - 1)->daysInMonth) - 1);
            return ['from' => $pf->toDateString(), 'to' => $pt->toDateString(), 'label' => 'الفترة السابقة المماثلة ('.$pf->toDateString().' ← '.$pt->toDateString().')', 'key' => 'previous'];
        }
        $pt = $f->subDay(); $pf = $pt->subDays($days - 1);
        return ['from' => $pf->toDateString(), 'to' => $pt->toDateString(), 'label' => 'الفترة السابقة المماثلة ('.$pf->toDateString().' ← '.$pt->toDateString().')', 'key' => 'previous'];
    }

    public static function thisMonth(): array
    {
        $t = CarbonImmutable::today();
        return ['from' => $t->startOfMonth()->toDateString(), 'to' => $t->toDateString(), 'label' => 'هذا الشهر ('.$t->format('Y-m').' حتى اليوم)', 'key' => 'this_month'];
    }

    public static function thisYear(): array
    {
        $t = CarbonImmutable::today();
        return ['from' => $t->startOfYear()->toDateString(), 'to' => $t->toDateString(), 'label' => 'هذه السنة ('.$t->year.' حتى اليوم)', 'key' => 'this_year'];
    }

    public static function today(): array
    {
        $t = CarbonImmutable::today();
        return ['from' => $t->toDateString(), 'to' => $t->toDateString(), 'label' => 'اليوم '.$t->toDateString(), 'key' => 'today'];
    }
}
