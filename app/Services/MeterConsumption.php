<?php

namespace App\Services;

use App\Models\{Company, Contact, Lease, Meter, MeterReading, Unit};
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * V9-A: تسجيل قراءات العدادات واحتساب الاستهلاك والتكلفة التقديرية.
 *
 * مبادئ ثابتة:
 * - لا قراءة مكررة لنفس العداد في نفس التاريخ (تحقق برمجي + قيد فريد في قاعدة البيانات).
 * - لا قراءة سالبة ولا انخفاض عن القراءة السابقة إلا بمعالجة صريحة (is_reset).
 * - الاستهلاك فرق قراءتين موثوقتين؛ غياب البيانات يعني «غير معروف» ولا يُفترض صفراً.
 * - التكلفة تقديرية قابلة للمراجعة بعملة الشركة؛ ليست فاتورة ولا دفعة ولا قيداً مالياً.
 */
final class MeterConsumption
{
    /**
     * تسجيل قراءة جديدة بعد التحقق، وإرجاع السجل المحفوظ.
     *
     * @throws ValidationException عند التكرار أو الانخفاض غير المبرر
     */
    public function recordReading(Meter $meter, string $date, float $value, bool $isReset = false, ?string $notes = null, ?int $userId = null): MeterReading
    {
        if ($value < 0) {
            throw ValidationException::withMessages(['value' => 'القراءة لا يمكن أن تكون قيمة سالبة.']);
        }
        return DB::transaction(function () use ($meter, $date, $value, $isReset, $notes, $userId) {
            $locked = Meter::where('company_id', $meter->company_id)->lockForUpdate()->findOrFail($meter->id);
            if ($locked->readings()->whereDate('reading_date', $date)->exists()) {
                throw ValidationException::withMessages(['reading_date' => 'توجد قراءة مسجلة لهذا العداد في نفس التاريخ. عدّل القراءة الموجودة أو اختر تاريخاً آخر.']);
            }
            $previous = $locked->lastReadingBefore($date);
            $previousValue = $previous ? (float) $previous->value : null;
            $consumption = null;
            if ($previousValue !== null) {
                if ($isReset) {
                    // تصفير/استبدال العداد: العداد الجديد يبدأ من الصفر، فالاستهلاك هو القراءة نفسها.
                    $consumption = round($value, 3);
                } elseif ($value < $previousValue) {
                    throw ValidationException::withMessages(['value' => 'القراءة الجديدة ('.$value.') أقل من السابقة ('.$previousValue.'). إن كان السبب استبدال العداد أو تصفيره فعّل خيار «تصفير/استبدال العداد» صراحة.']);
                } else {
                    $consumption = round($value - $previousValue, 3);
                }
            }
            // قراءة بتاريخ أقدم من قراءات لاحقة مسجلة: تُقبل لكنها لا تغيّر احتساب اللاحقة؛
            // صفحة العداد تعرض التنبيه وتعيد الاحتساب عبر recalculate().
            $reading = $locked->readings()->create([
                'company_id' => $locked->company_id,
                'reading_date' => $date,
                'value' => $value,
                'previous_value' => $previousValue,
                'consumption' => $consumption,
                'is_reset' => $isReset,
                'notes' => $notes,
                'created_by' => $userId,
            ]);
            // إدراج قراءة بتاريخ سابق لقراءات موجودة: إعادة احتساب السلسلة كاملة بشفافية.
            if ($locked->readings()->whereDate('reading_date', '>', $date)->exists()) {
                $this->recalculate($locked);
            }
            return $reading;
        });
    }

    /**
     * إعادة احتساب سلسلة قراءات عداد بالكامل بعد إدراج قراءة بتاريخ سابق.
     * يحافظ على is_reset المدخل يدوياً، ويرفض التسلسل المستحيل بوضوح.
     */
    public function recalculate(Meter $meter): void
    {
        $readings = $meter->readings()->orderBy('reading_date')->orderBy('id')->get();
        $previousValue = null;
        foreach ($readings as $reading) {
            $consumption = null;
            if ($previousValue !== null) {
                $consumption = $reading->is_reset
                    ? round((float) $reading->value, 3)
                    : round((float) $reading->value - $previousValue, 3);
                if (!$reading->is_reset && $consumption < 0) {
                    // لا نصحّح صامتاً: نجعل الاستهلاك غير معروف ليراجعه المستخدم.
                    $consumption = null;
                }
            }
            $reading->update(['previous_value' => $previousValue, 'consumption' => $consumption]);
            $previousValue = (float) $reading->value;
        }
    }

    /**
     * استهلاك عداد خلال فترة [من، إلى] مع بيانات التغطية والنواقص.
     *
     * @return array{consumption:?float, readings:int, coverage_from:?string, coverage_to:?string, incomplete:bool, reset_in_period:bool, estimated_cost:?float}
     */
    public function periodConsumption(Meter $meter, string $from, string $to): array
    {
        $readings = $meter->readings()->whereDate('reading_date', '>=', $from)
            ->whereDate('reading_date', '<=', $to)
            ->orderBy('reading_date')->orderBy('id')->get();
        $measured = $readings->filter(fn ($r) => $r->consumption !== null);
        $consumption = $measured->isEmpty() ? null : round((float) $measured->sum('consumption'), 3);
        $coverageFrom = null;
        if ($first = $measured->first()) {
            // نافذة القياس تبدأ من القراءة السابقة المرتبطة بأول قراءة محتسبة.
            $anchor = $meter->lastReadingBefore($first->reading_date->toDateString());
            $coverageFrom = $anchor?->reading_date?->toDateString() ?? $first->reading_date->toDateString();
        }
        $coverageTo = $measured->last()?->reading_date?->toDateString();
        $incomplete = $consumption === null || $coverageTo === null || $coverageTo < $to || $coverageFrom > $from;
        $estimated = $consumption !== null && $meter->tariff_per_unit !== null
            ? round($consumption * (float) $meter->tariff_per_unit, 3)
            : null;
        return [
            'consumption' => $consumption,
            'readings' => $readings->count(),
            'coverage_from' => $coverageFrom,
            'coverage_to' => $coverageTo,
            'incomplete' => $incomplete,
            'reset_in_period' => $readings->contains('is_reset', true),
            'estimated_cost' => $estimated,
        ];
    }

    /**
     * المستأجر المرتبط بالوحدة عبر العقود المعتمدة (active) التي تغطي الفترة.
     * العقود التاريخية غير المعتمدة (draft) لا تُعتمد هنا ولا تتحول تلقائياً إلى نشطة.
     *
     * @return array{status:string, contact:?Contact, contacts:array, lease:?Lease, note:?string}
     */
    public function tenantsForPeriod(Unit $unit, string $from, string $to): array
    {
        $leases = Lease::where('company_id', $unit->company_id)
            ->where('unit_id', $unit->id)->where('status', 'active')
            ->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->with('contact')->orderBy('starts_on')->get();
        if ($leases->isEmpty()) {
            return ['status' => 'none', 'contact' => null, 'contacts' => [], 'lease' => null,
                'note' => 'لا يوجد عقد معتمد يغطي هذه الفترة للوحدة.'];
        }
        $contacts = $leases->pluck('contact')->filter()->unique('id')->values();
        if ($contacts->count() > 1) {
            return ['status' => 'transition', 'contact' => null, 'contacts' => $contacts->all(), 'lease' => null,
                'note' => 'تغيّر المستأجر خلال فترة القراءة؛ لا يُنسب الاستهلاك كاملاً لأي منهما تلقائياً — الفترة تحتاج تقسيماً أو مراجعة يدوية.'];
        }
        $lease = $leases->first();
        $full = $lease->starts_on <= $from && $lease->ends_on >= $to;
        return ['status' => $full ? 'single' : 'partial', 'contact' => $contacts->first(), 'contacts' => $contacts->all(),
            'lease' => $lease,
            'note' => $full ? null : 'العقد المعتمد لا يغطي كامل الفترة المطلوبة؛ النسبة خارج فترة العقد غير مؤكدة.'];
    }

    /** تنسيق التكلفة التقديرية بعملة الشركة مع وسمها كتقدير. */
    public function money(Company $company, ?float $amount): string
    {
        return $amount === null ? 'غير متاحة' : $company->money($amount);
    }
}
