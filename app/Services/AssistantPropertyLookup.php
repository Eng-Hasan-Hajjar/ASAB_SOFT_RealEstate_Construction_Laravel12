<?php

namespace App\Services;

use App\Models\{Company, Property, Unit, User, AsabRentalHistory};
use App\Support\PropertyAccess;
use Illuminate\Support\Collection;

/**
 * Arabic property-name lookup, using ONLY the current company's authorized database rows.
 * No external API, no LLM, and no fabricated property availability or financial balances.
 */
final class AssistantPropertyLookup
{
    private const NOISE = [
        'هل','يوجد','توجد','موجود','موجوده','لدينا','عندنا','عندكم','عندي','في','من','الى',
        'شقق','الشقق','شقه','العقار','عقار','عقارات','العقارات','عماره','عمارات','العماره',
        'مبني','مباني','مبنى','الوحده','وحده','وحدات','الوحدات','شاغره','متاحه',
        'عدد','كم','ايش','وش','شو','ما','هي','هو','باسم','اسمه','اسم','اسماء','الاسماء',
        'قائمه','القائمه','تفاصيل','معلومات','اعطيني','ابغى','اريد','اشوف','لنا','عنا',
        'ان','اذا','ممكن','عند','كل','حاليا','حالي','عن','علي','اريد','شوفي',
    ];

    /** @return array{answer:string,intent:string,confidence:float}|null */
    public function reply(string $question, int $companyId, User $actor, Company $company): ?array
    {
        $q = LocalAssistant::normalize($question);
        if ($q === '') return null;

        // Only property questions. Existing finance, tenant, guide and portfolio intents
        // should be evaluated by LocalAssistant before this specialized module.
        if (! preg_match('/(?:عقار|عقارات|شقق|شقه|عماره|مبنى|مباني|وحده|وحدات|موجود|لدينا|عندنا)/u', $q)) {
            return null;
        }

        // The visibility constraint is applied BEFORE any match or suggestion is created.
        $visible = PropertyAccess::scopeProperties(
            Property::query()->where('company_id', $companyId), $actor
        )->orderBy('id')->limit(2000)->get(['id', 'name', 'city']);

        $exact = $this->exactMatches($q, $visible);
        if ($exact->count() === 1) {
            return $this->describe($exact->first(), $companyId, $company);
        }
        if ($exact->count() > 1) {
            $names = $exact->take(5)->pluck('name')->implode('، ');
            return $this->result('وجدت أكثر من عقار مطابق لسؤالك ضمن العقارات المسموح لك بعرضها: '.$names.'. حدّد اسمًا واحدًا.', 'property_ambiguous', 0.75);
        }

        if ($this->isListQuestion($q)) {
            if ($visible->isEmpty()) return $this->result('لا توجد عقارات مسجلة يمكنك الاطلاع عليها في هذه المساحة.', 'property_list', 1.0);
            $names = $visible->take(15)->pluck('name')->map(fn ($name) => '• '.$name)->implode("\n");
            $extra = $visible->count() > 15 ? "\n... وبقية العقارات عبر قسم «العقارات والمباني»." : '';
            return $this->result('العقارات المسجلة المتاحة لصلاحيتك ('.$visible->count()."):\n".$names.$extra, 'property_list', 1.0);
        }

        $suggestions = $this->fuzzySuggestions($q, $visible);
        if ($suggestions) {
            return $this->result('لم أجد تطابقًا مؤكدًا للاسم المكتوب. هل تقصد: '.implode('، ', $suggestions).'؟ اكتب اسم العقار كما هو مسجل لأعرض بياناته.', 'property_suggestion', 0.55);
        }

        // Specific property questions get a useful, scoped answer, not the generic fallback.
        if (preg_match('/(?:هل|وين|اين|عندنا|لدينا|عندكم|باسم|موجود|توجد|يوجد)/u', $q)) {
            return $this->result('لم أجد عقارًا مطابقًا ضمن سجلات الشركة التي تسمح صلاحيتك بعرضها. اسأل «ما أسماء العقارات الموجودة لدينا؟» لعرض الأسماء المسجلة.', 'property_not_found', 0.9);
        }
        return null;
    }

    private function exactMatches(string $question, Collection $properties): Collection
    {
        // Prioritize complete names, so 'شقق الجوهرة 1' does not also match 'شقق الجوهرة 2'.
        $full = $properties->filter(fn ($p) => $this->wholePhrase(
            $question, LocalAssistant::normalize($p->name)
        ))->values();
        if ($full->isNotEmpty()) return $full;
        $results = collect();
        foreach ($properties as $p) {
            $name = LocalAssistant::normalize($p->name);
            // Names imported from Excel often begin with a generic prefix: "شقق ...".
            // Match only distinguishing terms, never generic "شقق"/"عقار" alone.
            $terms = $this->significantWords($name);
            // When the user specifies a number, honor it for similarly named buildings.
            if (preg_match('/\b\d+\b/u', $question)) {
                $numbers = array_values(array_filter(explode(' ', $name), fn ($part) => ctype_digit($part)));
                if ($numbers && count(array_filter($numbers, fn ($part) => $this->wholePhrase($question, $part))) !== count($numbers)) continue;
            }
            if ($terms && count(array_filter($terms, fn ($t) => $this->wholePhrase($question, $t))) === count($terms)) {
                $results->push($p);
            }
        }
        return $results;
    }

    private function describe(Property $property, int $companyId, Company $company): array
    {
        $q = Unit::query()->where('company_id', $companyId)->where('property_id', $property->id);
        $total = (clone $q)->count();
        $available = (clone $q)->occupancy('available')->count();
        $occupied = (clone $q)->occupancy('occupied')->count();
        $reserved = (clone $q)->occupancy('reserved')->count();
        $inactive = (clone $q)->occupancy('inactive')->count();
        $maintenance = (clone $q)->occupancy('maintenance')->count();
        $unknown = (clone $q)->occupancy('unknown')->count();
        $city = trim((string) $property->city);
        $location = $city !== '' ? ' في '.$city : '';
        $answer = 'نعم، «'.$property->name.'» مسجّل ضمن «'.$company->name.'»'.$location.'.'."\n";
        $answer .= 'عدد الوحدات: '.$total.'؛ المتاحة المؤكدة: '.$available.'؛ المؤجرة: '.$occupied.'؛ المحجوزة: '.$reserved.'؛ غير النشطة/بانتظار المراجعة: '.$inactive.'؛ تحت الصيانة: '.$maintenance.'؛ غير محددة: '.$unknown.'.';
        if ($inactive > 0 || $unknown > 0) {
            $answer .= "\n".'تنبيه: البيانات المستوردة من Excel لا تكفي وحدها لتأكيد الإشغال الحالي أو الأسعار؛ راجع حالة الوحدات قبل عرضها للعملاء.';
        }
        $historyCount = AsabRentalHistory::query()->where('company_id', $companyId)->where('property_id', $property->id)->count();
        if ($historyCount > 0) {
            $answer .= "\n".'السجلات الإيجارية التاريخية المرتبطة بالعقار: '.$historyCount.' (للمراجعة وليست عقودًا نشطة مثبتة).';
        }
        return $this->result($answer, 'property_lookup', 1.0);
    }

    private function isListQuestion(string $q): bool
    {
        foreach ([
            'اسماء العقارات', 'قائمه العقارات', 'العقارات الموجوده', 'العقارات المسجله',
            'ما هي العقارات', 'شو العقارات', 'ايش العقارات', 'عقاراتنا', 'عقارات عندنا',
            'كل العقارات', 'عرض العقارات', 'اذكر العقارات',
        ] as $phrase) {
            if (str_contains($q, LocalAssistant::normalize($phrase))) return true;
        }
        return false;
    }

    /** Suggestions only: a typo must never be treated as a confirmed match. */
    private function fuzzySuggestions(string $question, Collection $properties): array
    {
        $words = $this->significantWords($question);
        if (! $words) return [];
        $found = [];
        foreach ($properties as $p) {
            foreach ($this->significantWords(LocalAssistant::normalize($p->name)) as $nameWord) {
                if (mb_strlen($nameWord) < 4) continue;
                $threshold = mb_strlen($nameWord) <= 5 ? 1 : 2;
                foreach ($words as $word) {
                    if (abs(mb_strlen($word) - mb_strlen($nameWord)) > $threshold) continue;
                    if ($this->unicodeDistance($word, $nameWord) <= $threshold) {
                        $found[$p->id] = $p->name;
                        break 2;
                    }
                }
            }
        }
        return array_slice(array_values($found), 0, 3);
    }

    private function significantWords(string $normalized): array
    {
        $words = explode(' ', LocalAssistant::normalize($normalized));
        return array_values(array_unique(array_filter($words,
            fn ($w) => mb_strlen($w) >= 3 && ! in_array($w, self::NOISE, true)
        )));
    }

    private function wholePhrase(string $haystack, string $needle): bool
    {
        return (bool) preg_match('/(?:^|\s)'.preg_quote($needle, '/').'(?=\s|$)/u', $haystack);
    }

    /** Unicode-aware, bounded edit distance for short Arabic tokens. */
    private function unicodeDistance(string $a, string $b): int
    {
        $x = preg_split('//u', $a, -1, PREG_SPLIT_NO_EMPTY);
        $y = preg_split('//u', $b, -1, PREG_SPLIT_NO_EMPTY);
        $n = count($x);
        $m = count($y);
        if ($n > 40 || $m > 40) return 100;
        $previous = range(0, $m);
        for ($i = 1; $i <= $n; $i++) {
            $current = [$i];
            for ($j = 1; $j <= $m; $j++) {
                $current[$j] = min(
                    $current[$j - 1] + 1,
                    $previous[$j] + 1,
                    $previous[$j - 1] + ($x[$i - 1] === $y[$j - 1] ? 0 : 1)
                );
            }
            $previous = $current;
        }
        return $previous[$m];
    }

    private function result(string $answer, string $intent, float $confidence): array
    {
        return compact('answer', 'intent', 'confidence');
    }
}
