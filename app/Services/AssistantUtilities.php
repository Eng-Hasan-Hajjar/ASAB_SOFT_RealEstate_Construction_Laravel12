<?php

namespace App\Services;

use App\Models\{Company, Contact, Meter, Property, Unit, User};
use App\Support\PropertyAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * V9-A: أسئلة استهلاك الكهرباء والماء للمساعد المحلي — قراءة فقط من قاعدة البيانات المحلية.
 *
 * ضوابط ثابتة:
 * - لا اختلاق لقراءة أو تكلفة أو اسم مستأجر؛ غياب البيانات يُذكر صراحة ولا يُحسب صفراً.
 * - التكلفة التقديرية قيمة مالية: تُعرض فقط للأدوار المخولة (مدير شركة/مدير عمليات/محاسب).
 * - العزل بـ company_id واحترام صلاحيات العقارات (PropertyAccess) قبل أي مطابقة أو إجابة.
 * - يميّز تاريخ السؤال عن تاريخ القراءات، والمستأجر الحالي عن السابق، ويطلب التحديد عند الالتباس.
 */
final class AssistantUtilities
{
    private const FINANCE_ROLES = ['company_admin', 'manager', 'accountant'];

    // أسماء الشهور بعد التطبيع (ة→ه، أ→ا، إزالة التشكيل). المزدوجة قبل المفردة.
    private const MONTHS = [
        'تشرين الاول' => 10, 'تشرين الثاني' => 11, 'كانون الاول' => 12, 'كانون الثاني' => 1,
        'يناير' => 1, 'فبراير' => 2, 'مارس' => 3, 'ابريل' => 4, 'مايو' => 5, 'يونيو' => 6,
        'يوليو' => 7, 'اغسطس' => 8, 'سبتمبر' => 9, 'اكتوبر' => 10, 'نوفمبر' => 11, 'ديسمبر' => 12,
        'شباط' => 2, 'اذار' => 3, 'نيسان' => 4, 'ايار' => 5, 'حزيران' => 6, 'تموز' => 7, 'ايلول' => 9,
    ];

    private const NOISE = [
        'كم', 'ما', 'هو', 'هي', 'في', 'من', 'الي', 'علي', 'عن', 'هل', 'لم', 'لقد', 'قد', 'هذا', 'هذه',
        'الشهر', 'شهر', 'الماضي', 'السابق', 'الحالي', 'هالشهر', 'خلال', 'استهلاك', 'استهلكت', 'تستهلك',
        'كهرباء', 'كهربا', 'ماء', 'الماء', 'مياه', 'المياه', 'مويه', 'عداد', 'عدادات', 'قراءه', 'قراءات',
        'تكلفه', 'التكلفه', 'التقديريه', 'قيمه', 'سعر', 'بكم', 'وحده', 'شقه', 'شقق', 'الشقه', 'الوحده',
        'عقار', 'العقار', 'عماره', 'مبني', 'اريد', 'اعطني', 'اعطيني', 'ممكن', 'لو', 'سمحت', 'لي', 'لنا',
    ];

    public function __construct(private MeterConsumption $consumption) {}

    /** @return array{answer:string,intent:string,confidence:float}|null */
    public function reply(string $question, int $companyId, User $actor, Company $company, string $role): ?array
    {
        $q = LocalAssistant::normalize($question);
        // كلمات الخدمة تُطابق ككلمة كاملة: «أسماء» لا تعني «ماء»، و«إعداد» لا تعني «عداد».
        if ($q === '' || !(preg_match('/(استهلاك|استهلكت|تستهلك)/u', $q)
            || $this->containsWord($q, ['كهرباء', 'كهربا', 'كيلوواط', 'تيار', 'ماء', 'مياه', 'مويه', 'عداد', 'عدادات', 'قراءه', 'قراءات']))) {
            return null;
        }
        $utility = $this->utilityType($q);
        [$from, $to, $label] = $this->period($q);
        $finance = in_array($role, self::FINANCE_ROLES, true);

        // أسئلة القراءات الناقصة لا تحتاج نوع خدمة محدداً.
        if (preg_match('/(ناقصه|ناقص|مفقوده|غير مسجله|لم تسجل|بدون قراءه)/u', $q) && str_contains($q, 'قراء')) {
            return $this->missingReadings($q, $companyId, $actor, $utility, $from, $to, $label);
        }

        $wantsCost = preg_match('/(تكلفه|كلفه|قيمه|سعر|بكم)/u', $q) === 1;

        // تحديد النطاق: وحدة برقم، ثم مستأجر بالاسم، ثم عقار بالاسم، ثم كامل الشركة.
        if (preg_match('/(?:شقه|شقت|وحده|رقم)\s*(?:رقم\s*)?([a-z0-9][a-z0-9\-]{0,19})\b/u', $q, $m)) {
            return $this->forUnitCode($m[1], $q, $companyId, $actor, $company, $utility, $from, $to, $label, $wantsCost, $finance);
        }
        if (preg_match('/(?:للمستاجر|المستاجر|مستاجر)\s+(.+)$/u', $q, $m)) {
            $name = trim((string) preg_replace('/\s+(?:في|خلال|عن|شهر|هذا|هالشهر|الشهر|الماضي|السابق|الحالي|كهرباء|كهربا|ماء|الماء|مياه|مويه|استهلاك|تكلفه|التكلفه|عداد|قراءه|قراءات|كم|بكم).*$/u', '', $m[1]));
            return $this->forTenant($name, $q, $companyId, $actor, $company, $utility, $from, $to, $label, $wantsCost, $finance);
        }
        // «الشقة/الوحدة» دون رقم: نطلب الرقم بدل تخمين وحدة غير محددة.
        if (preg_match('/(?:^|\s)(?:ال)?(?:شقه|وحده)(?=\s|$)/u', $q)) {
            return $this->result('أي وحدة تقصد؟ اكتب رقمها كما هو مسجل، مثلاً «كم استهلاك الكهرباء لشقة 101 هذا الشهر؟»، أو اذكر اسم العقار لعرض استهلاكه كاملاً.', 'utility_clarify', 0.7);
        }
        if (preg_match('/(عقار|عماره|مبني|مباني|شقق|برج)/u', $q)) {
            $visible = PropertyAccess::scopeProperties(Property::where('company_id', $companyId), $actor)->orderBy('id')->limit(2000)->get(['id', 'name']);
            $matches = $this->matchProperties($q, $visible);
            if ($matches->count() > 1) {
                return $this->result('وجدت أكثر من عقار مطابقاً: '.$matches->take(5)->pluck('name')->implode('، ').'. حدد اسماً واحداً منها.', 'utility_clarify', 0.7);
            }
            if ($matches->count() === 1) {
                $property = $matches->first();
                return $this->answerScope(
                    Meter::where('company_id', $companyId)->where('property_id', $property->id),
                    'العقار «'.$property->name.'»', $q, $actor, $company, $utility, $from, $to, $label, $wantsCost, $finance
                );
            }
            return $this->result('لم أجد عقاراً مطابقاً ضمن العقارات المسموح لك بعرضها. اسأل «ما أسماء العقارات الموجودة لدينا؟» ثم أعد السؤال باسم العقار.', 'utility_clarify', 0.7);
        }
        if ($utility === null && !$wantsCost) {
            return $this->result('حدد نوع الخدمة في سؤالك: كهرباء أم ماء؟ مثال: «كم استهلاك الكهرباء هذا الشهر؟».', 'utility_clarify', 0.6);
        }
        return $this->answerScope(Meter::where('company_id', $companyId), 'كامل مساحة العمل', $q, $actor, $company, $utility, $from, $to, $label, $wantsCost, $finance);
    }

    /** مطابقة كلمة كاملة مع السماح بأدوات التعريف والعطف والجر العربية. */
    private function containsWord(string $q, array $words): bool
    {
        foreach ($words as $w) {
            if (preg_match('/(?:^|\s)(?:وال|و|ال|لل|ل)?'.preg_quote($w, '/').'(?=\s|$)/u', $q)) return true;
        }
        return false;
    }

    private function utilityType(string $q): ?string
    {
        $electric = $this->containsWord($q, ['كهرباء', 'كهربا', 'كيلوواط', 'تيار']);
        $water = $this->containsWord($q, ['ماء', 'مياه', 'مويه']);
        if ($electric && !$water) return 'electricity';
        if ($water && !$electric) return 'water';
        return null; // الاثنان معاً أو لا شيء: يُعامل كـ«كل الخدمات» أو يُطلب التحديد حسب السياق.
    }

    /** @return array{0:string,1:string,2:string} من، إلى، وصف الفترة — تاريخ القراءات لا تاريخ السؤال. */
    private function period(string $q): array
    {
        $now = now();
        if (preg_match('/(20\d{2})\s*[\/\\\-]\s*(\d{1,2})\b/u', $q, $m) && (int) $m[2] >= 1 && (int) $m[2] <= 12) {
            return $this->monthPeriod((int) $m[2], (int) $m[1]);
        }
        if (preg_match('/\b(\d{1,2})\s*[\/\\\-]\s*(20\d{2})/u', $q, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            return $this->monthPeriod((int) $m[1], (int) $m[2]);
        }
        if (preg_match('/شهر\s+(\d{1,2})\b/u', $q, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 12) {
            $month = (int) $m[1];
            $year = preg_match('/(20\d{2})/u', $q, $y) ? (int) $y[1] : ($month > $now->month ? $now->year - 1 : $now->year);
            return $this->monthPeriod($month, $year);
        }
        foreach (self::MONTHS as $name => $num) {
            if (preg_match('/(?:^|\s)'.preg_quote($name, '/').'(?=\s|$)/u', $q)) {
                $year = preg_match('/(20\d{2})/u', $q, $y) ? (int) $y[1] : ($num > $now->month ? $now->year - 1 : $now->year);
                return $this->monthPeriod($num, $year);
            }
        }
        if (str_contains($q, 'الماضي') || str_contains($q, 'السابق')) {
            $prev = $now->copy()->subMonthNoOverflow();
            return $this->monthPeriod((int) $prev->month, (int) $prev->year);
        }
        return $this->monthPeriod((int) $now->month, (int) $now->year);
    }

    private function monthPeriod(int $month, int $year): array
    {
        $date = \Carbon\Carbon::create($year, $month, 1);
        return [$date->copy()->startOfMonth()->toDateString(), $date->copy()->endOfMonth()->toDateString(), $date->translatedFormat('F Y')];
    }

    private function forUnitCode(string $code, string $q, int $companyId, User $actor, Company $company, ?string $utility, string $from, string $to, string $label, bool $wantsCost, bool $finance): array
    {
        $units = PropertyAccess::scopeByPropertyId(
            Unit::where('company_id', $companyId)->where(DB::raw('LOWER(code)'), mb_strtolower($code))->with('property'),
            $actor
        )->get();
        if ($units->count() > 1) {
            $options = $units->take(5)->map(fn ($u) => $u->property?->name.' / '.$u->code)->implode('، ');
            return $this->result('وجدت أكثر من وحدة بالرمز «'.$code.'»: '.$options.'. حدد اسم العقار في سؤالك، مثلاً «استهلاك شقة '.$code.' في عقار ...».', 'utility_clarify', 0.75);
        }
        if ($units->isEmpty()) {
            return $this->result('لم أجد وحدة بالرمز «'.$code.'» ضمن الوحدات المسموح لك بعرضها. تحقق من الرقم كما هو مسجل.', 'utility_clarify', 0.75);
        }
        $unit = $units->first();
        return $this->answerScope(
            Meter::where('company_id', $companyId)->where('unit_id', $unit->id),
            'الوحدة '.$unit->code.' ('.$unit->property?->name.')', $q, $actor, $company, $utility, $from, $to, $label, $wantsCost, $finance, $unit
        );
    }

    private function forTenant(string $name, string $q, int $companyId, User $actor, Company $company, ?string $utility, string $from, string $to, string $label, bool $wantsCost, bool $finance): array
    {
        if (mb_strlen($name) < 3) {
            return $this->result('اكتب اسم المستأجر كاملاً، مثلاً «كم استهلاك الكهرباء للمستأجر أحمد محمد في أكتوبر 2026؟».', 'utility_clarify', 0.6);
        }
        $matches = [];
        foreach (Contact::where('company_id', $companyId)->where('type', 'tenant')->select('id', 'name')->cursor() as $row) {
            if (LocalAssistant::normalize($row->name) !== $name) continue;
            $matches[] = $row;
            if (count($matches) > 1) {
                return $this->result('وجدت أكثر من مستأجر بالاسم «'.$name.'». حدد المقصود برقم السجل أو بالوحدة، مثلاً «استهلاك شقة 101 كهرباء».', 'utility_clarify', 0.75);
            }
        }
        $contact = $matches[0] ?? null;
        if (!$contact) {
            return $this->result('لم أجد مستأجراً بهذا الاسم الكامل في مساحة العمل. تحقق من الاسم كما هو مسجل، أو اسأل برقم الوحدة.', 'utility_clarify', 0.75);
        }
        // وحدات المستأجر عبر عقود معتمدة تتقاطع مع الفترة — العقود المسودة/التاريخية غير المعتمدة لا تُحتسب.
        $units = Unit::where('company_id', $companyId)->with('property')
            ->whereHas('leases', fn ($l) => $l->where('company_id', $companyId)->where('contact_id', $contact->id)
                ->where('status', 'active')->where('starts_on', '<=', $to)->where('ends_on', '>=', $from));
        $units = PropertyAccess::scopeByPropertyId($units, $actor)->get();
        if ($units->isEmpty()) {
            $anyLease = $contact->leases()->where('company_id', $companyId)->where('status', 'active')->latest('ends_on')->first();
            if ($anyLease && $anyLease->ends_on < $from) {
                return $this->result('المستأجر '.$contact->name.' كان مرتبطاً بعقد معتمد انتهى في '.$anyLease->ends_on.'، وهو مستأجر سابق وليس حالياً؛ لا توجد له إقامة معتمدة خلال '.$label.'، فلا يمكن نسبة استهلاك تلك الفترة إليه.', 'utility_no_data', 0.9);
            }
            return $this->result('لا يوجد عقد إيجار معتمد للمستأجر '.$contact->name.' يغطي '.$label.'. المسودات والسجلات التاريخية غير المعتمدة لا تُحسب إقامة.', 'utility_no_data', 0.9);
        }
        return $this->answerScope(
            Meter::where('company_id', $companyId)->whereIn('unit_id', $units->pluck('id')),
            'المستأجر '.$contact->name.' ('.$units->map(fn ($u) => $u->property?->name.' / '.$u->code)->implode('، ').')',
            $q, $actor, $company, $utility, $from, $to, $label, $wantsCost, $finance
        );
    }

    private function missingReadings(string $q, int $companyId, User $actor, ?string $utility, string $from, string $to, string $label): array
    {
        $meters = PropertyAccess::scopeByPropertyId(
            Meter::where('company_id', $companyId)->where('status', 'active')->when($utility, fn ($x) => $x->utility($utility))->with(['unit', 'property']),
            $actor
        )->get();
        if ($meters->isEmpty()) {
            return $this->result('لا توجد عدادات نشطة مسجلة '.($utility ? 'لخدمة '.Meter::typeLabels()[$utility].' ' : '').'في نطاق صلاحيتك.', 'utility_no_data', 0.9);
        }
        $missing = $meters->filter(fn ($m) => !$m->readings()->whereDate('reading_date', '>=', $from)->whereDate('reading_date', '<=', $to)->exists());
        if ($missing->isEmpty()) {
            return $this->result('كل العدادات النشطة ('.$meters->count().') لها قراءة مسجلة واحدة على الأقل خلال '.$label.'.', 'utility_missing', 1.0);
        }
        $lines = $missing->take(10)->map(fn ($m) => '• عداد '.$m->meter_number.' — '.$m->utility_type_label.' — '.$m->property?->name.' / '.$m->unit?->code)->implode("\n");
        $extra = $missing->count() > 10 ? "\n... و".($missing->count() - 10).' عداداً آخر.' : '';
        return $this->result('العدادات النشطة دون أي قراءة مسجلة خلال '.$label.': '.$missing->count().' من أصل '.$meters->count().".\n".$lines.$extra."\nسجّل القراءات من صفحة «عدادات الكهرباء والماء».", 'utility_missing', 1.0);
    }

    /** احتساب وصياغة الإجابة لنطاق معين (وحدة/مستأجر/عقار/شركة). */
    private function answerScope($metersQuery, string $scopeLabel, string $q, User $actor, Company $company, ?string $utility, string $from, string $to, string $label, bool $wantsCost, bool $finance, ?Unit $singleUnit = null): array
    {
        $meters = PropertyAccess::scopeByPropertyId($metersQuery->with(['unit', 'property']), $actor)
            ->when($utility, fn ($x) => $x->utility($utility))
            ->orderBy('utility_type')->orderBy('id')->limit(60)->get();
        // تسمية الخدمة تُشتق من العدادات الفعلية عندما لا يحددها السؤال.
        $types = $meters->pluck('utility_type')->unique()->values();
        $singleType = $types->count() === 1 ? $types->first() : $utility;
        $utilityLabel = $utility ? Meter::typeLabels()[$utility] : ($types->count() === 1 ? Meter::typeLabels()[$types->first()] : 'الكهرباء والماء');
        if ($meters->isEmpty()) {
            return $this->result('لا توجد عدادات '.$utilityLabel.' مسجلة في نطاق '.$scopeLabel.'. سجّل العداد أولاً من صفحة «عدادات الكهرباء والماء».', 'utility_no_data', 0.9);
        }
        if ($utility === null && $meters->pluck('utility_type')->unique()->count() > 1 && $meters->count() > 1 && !str_contains($q, 'وماء') && !str_contains($q, 'والماء') && !str_contains($q, 'كهرباء')) {
            return $this->result('النطاق '.$scopeLabel.' فيه عدادات كهرباء وماء. حدد نوع الخدمة في سؤالك: «كم استهلاك الكهرباء ...؟» أو «كم استهلاك الماء ...؟».', 'utility_clarify', 0.65);
        }
        $total = 0.0;
        $anyConsumption = false;
        $anyIncomplete = false;
        $anyReset = false;
        $costTotal = 0.0;
        $anyCost = false;
        $missingTariff = false;
        $transitions = [];
        $lines = [];
        foreach ($meters as $meter) {
            $summary = $this->consumption->periodConsumption($meter, $from, $to);
            $unit = $meter->unit;
            $tenant = $unit ? $this->consumption->tenantsForPeriod($unit, $from, $to) : ['status' => 'none', 'contact' => null, 'note' => null];
            if ($tenant['status'] === 'transition') $transitions[] = $unit->code;
            if ($summary['consumption'] === null) {
                $anyIncomplete = true;
            } else {
                $anyConsumption = true;
                $total += $summary['consumption'];
                if ($summary['incomplete']) $anyIncomplete = true;
                if ($summary['reset_in_period']) $anyReset = true;
                if ($summary['estimated_cost'] !== null) {
                    $anyCost = true;
                    $costTotal += $summary['estimated_cost'];
                } elseif ($meter->tariff_per_unit === null) {
                    $missingTariff = true;
                }
            }
            if (count($lines) < 6) {
                $part = '• '.$meter->utility_type_label.' — عداد '.$meter->meter_number;
                if ($singleUnit === null && $meter->unit) $part .= ' ('.$meter->unit->code.')';
                $part .= ': '.($summary['consumption'] === null ? 'لا بيانات كافية' : rtrim(rtrim(number_format($summary['consumption'], 3), '0'), '.').' '.$meter->unit_label);
                if ($tenant['status'] === 'transition') $part .= ' — أكثر من مستأجر بالفترة';
                elseif ($tenant['contact']) $part .= ' — المستأجر: '.$tenant['contact']->name;
                $lines[] = $part;
            }
        }
        $more = $meters->count() > 6 ? "\n... و".($meters->count() - 6).' عداداً آخر ضمن النطاق.' : '';
        if (!$anyConsumption) {
            return $this->result('استهلاك '.$utilityLabel.' — '.$scopeLabel.' — '.$label.": لا توجد قراءات مسجلة تسمح باحتساب الاستهلاك لهذه الفترة، والاستهلاك غير معروف ولا يُحسب صفراً. سجّل القراءات من صفحة «عدادات الكهرباء والماء».", 'utility_no_data', 0.95);
        }
        $answer = 'استهلاك '.$utilityLabel.' — '.$scopeLabel.' — '.$label.':'."\n".implode("\n", $lines).$more;
        $answer .= "\n".'الإجمالي المحتسب: '.rtrim(rtrim(number_format($total, 3), '0'), '.').($singleType ? ' '.Meter::unitLabels()[$singleType] : ' وحدة قياس (مجموع خدمات)');
        if ($wantsCost || $anyCost) {
            if (!$finance) {
                $answer .= "\n".'التكلفة التقديرية قيمة مالية وعرضها متاح للأدوار المخولة (مدير/محاسب). يمكنك طلبها من إدارة العقار.';
            } elseif ($anyCost) {
                $answer .= "\n".'التكلفة التقديرية: '.$company->money($costTotal).' (الاستهلاك × التعرفة المسجلة) — تقدير قابل للمراجعة، وليس فاتورة ولا دفعة محصلة.';
                if ($missingTariff) $answer .= ' بعض العدادات بلا تعرفة مسجلة فلم تدخل في التكلفة.';
            } else {
                $answer .= "\n".'التكلفة التقديرية غير متاحة: لا توجد تعرفة مسجلة على العدادات في هذا النطاق.';
            }
        }
        $warnings = [];
        if ($anyIncomplete) $warnings[] = 'بعض الفترات غير مغطاة بالقراءات؛ الأرقام تخص فترة القياس الفعلية فقط (تاريخ القراءات لا تاريخ السؤال)، ولا يُفترض صفر للفترات الناقصة';
        if ($transitions) $warnings[] = 'تغيّر المستأجر خلال الفترة في الوحدة/الوحدات ('.implode('، ', array_unique($transitions)).')؛ لا يُنسب الاستهلاك كاملاً لأي منهما تلقائياً — تحتاج الفترة تقسيماً أو مراجعة';
        if ($anyReset) $warnings[] = 'يوجد تصفير/استبدال عداد ضمن الفترة؛ راجع القراءات قبل الاعتماد';
        if ($warnings) $answer .= "\n".'تنبيه: '.implode('؛ ', $warnings).'.';
        return $this->result($answer, $wantsCost ? 'utility_cost' : 'utility_consumption', 1.0);
    }

    private function matchProperties(string $q, Collection $visible): Collection
    {
        $full = $visible->filter(fn ($p) => $this->wholePhrase($q, LocalAssistant::normalize($p->name)))->values();
        if ($full->isNotEmpty()) return $full;
        return $visible->filter(function ($p) use ($q) {
            $terms = $this->significantWords(LocalAssistant::normalize($p->name));
            return $terms && count(array_filter($terms, fn ($t) => $this->wholePhrase($q, $t))) === count($terms);
        })->values();
    }

    private function significantWords(string $normalized): array
    {
        return array_values(array_unique(array_filter(explode(' ', $normalized),
            fn ($w) => mb_strlen($w) >= 3 && !in_array($w, self::NOISE, true))));
    }

    private function wholePhrase(string $haystack, string $needle): bool
    {
        return $needle !== '' && (bool) preg_match('/(?:^|\s)'.preg_quote($needle, '/').'(?=\s|$)/u', $haystack);
    }

    private function result(string $answer, string $intent, float $confidence): array
    {
        return compact('answer', 'intent', 'confidence');
    }
}
