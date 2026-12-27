<?php

namespace App\Services\Analytics;

use App\Models\{BrokerageCommission, SecurityDeposit, Voucher, Worker, WorkerTask};
use App\Support\FinanceClassification;

use App\Models\{Contact, MeterReading, Payment, Unit};
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class SmartAnalyticsService
{
    public function __construct(private readonly AnalyticsContext $scope) {}

    private function company() { return \App\Support\Workspace::company(); }
    private function number(float|int $value): string { return number_format((float) $value, 0); }
    private function money(float|int $value): string { return $this->company()->money($value); }
    private function percent(float $value): string { return number_format($value, 1).'%'; }
    private function ratio(int $part, int $total): ?float { return $total > 0 ? round($part * 100 / $total, 1) : null; }

    private function metric(string $label, float|int|string|null $value, string $definition, string $url, string $kind = 'number', ?string $note = null): array
    {
        $empty = $value === null;
        $display = match (true) {
            $empty => 'لا توجد بيانات',
            $kind === 'money' => $this->money((float) $value),
            $kind === 'percent' => $this->percent((float) $value),
            $kind === 'text' => (string) $value,
            default => $this->number((float) $value),
        };
        return compact('label', 'value', 'definition', 'url', 'kind', 'note', 'empty', 'display');
    }

    private function moduleUrl(string $module, array $params = []): string
    {
        return route('modules.index', ['module' => $module] + $params);
    }

    private function unitParams(array $extra = []): array
    {
        $filters = array_filter(($extra['f'] ?? []) + array_filter(['property_id' => $this->scope->propertyId]));
        $params = $extra;
        unset($params['f']);
        if ($filters) $params['f'] = $filters;
        if ($this->scope->unitId) $params['unit_scope'] = $this->scope->unitId;
        return $params;
    }

    private function propertyUrl(?string $status = null): string
    {
        $params = array_filter(['property_scope' => $this->scope->propertyId]);
        if ($status) $params['f'] = ['status' => $status];
        return $this->moduleUrl('properties', $params);
    }

    /** @return array<int,array{title:string,note:string,metrics:array}> */
    public function groups(): array
    {
        $groups = [$this->propertyGroup(), $this->unitGroup(), $this->contactLeaseGroup()];
        if ($this->scope->financeVisible()) $groups[] = $this->financeGroup();
        $groups[] = $this->maintenanceGroup();
        $groups[] = $this->utilityGroup();
        $groups[] = $this->reservationGroup();
        $groups[] = $this->operationsGroup();
        if ($this->company()->moduleEnabled('construction')) $groups[] = $this->constructionGroup();
        return $groups;
    }

    private function propertyGroup(): array
    {
        $base = $this->scope->properties();
        $metrics = [$this->metric('إجمالي العقارات', (clone $base)->count(), 'عدد العقارات الحالية ضمن الصلاحية.', $this->propertyUrl())];
        foreach (['active' => 'العقارات النشطة', 'inactive' => 'غير النشطة', 'under_maintenance' => 'تحت الصيانة'] as $status => $label) {
            $metrics[] = $this->metric($label, (clone $base)->where('status', $status)->count(), 'الحالة الحالية المسجلة للعقار، وليست حالة تاريخية.', $this->propertyUrl($status));
        }
        return ['key' => 'properties', 'title' => 'العقارات', 'note' => 'مؤشرات حالة حالية؛ لا تتغير بفلتر الفترة.', 'metrics' => $metrics];
    }

    private function unitGroup(): array
    {
        $base = $this->scope->units();
        $total = (clone $base)->count();
        $counts = [];
        foreach (array_keys(Unit::statusLabels()) as $status) $counts[$status] = (clone $base)->occupancy($status)->count();
        $metrics = [$this->metric('إجمالي الوحدات', $total, 'جميع الوحدات الحالية ضمن نطاق الشركة والعقار والصلاحية.', $this->moduleUrl('units', $this->unitParams()))];
        $definitions = [
            'available' => 'وفق Unit::scopeOccupancy(available): لا عقد حالي أو حجز مؤكد جارٍ، مع استبعاد الصيانة وغير النشطة.',
            'occupied' => 'وفق العقود الحالية والحالة التشغيلية المعتمدة، لا العمود الخام وحده.',
            'reserved' => 'حجز مؤكد جارٍ دون عقد حالي وفق منطق scopeOccupancy.',
            'maintenance' => 'الحالة التشغيلية الحالية: صيانة دون عقد حالي.',
            'inactive' => 'الحالة التشغيلية الحالية: غير نشطة دون عقد حالي.',
            'unknown' => 'حالة خام غير معروفة ولا يوجد عقد حالي يفسّرها؛ لا تُحسب كمتاحة.',
        ];
        $metricLabels = [
            'available' => 'الوحدات المتاحة', 'occupied' => 'الوحدات المؤجرة',
            'reserved' => 'الوحدات المحجوزة', 'maintenance' => 'وحدات الصيانة',
            'inactive' => 'الوحدات غير النشطة', 'unknown' => 'الوحدات غير المحددة',
        ];
        foreach (Unit::statusLabels() as $status => $label) {
            $metrics[] = $this->metric($metricLabels[$status], $counts[$status], $definitions[$status], $this->moduleUrl('units', $this->unitParams(['f' => ['status' => $status]])));
        }
        $metrics[] = $this->metric('نسبة الإشغال', $this->ratio($counts['occupied'], $total), 'الوحدات المؤجرة حالياً ÷ إجمالي الوحدات × 100.', $this->moduleUrl('units', $this->unitParams(['f' => ['status' => 'occupied']])), 'percent');
        $metrics[] = $this->metric('نسبة التوافر', $this->ratio($counts['available'], $total), 'الوحدات المتاحة تشغيلياً ÷ إجمالي الوحدات × 100.', $this->moduleUrl('units', $this->unitParams(['f' => ['status' => 'available']])), 'percent');
        return ['key' => 'units', 'title' => 'الوحدات والإشغال', 'note' => 'حالة لحظية مبنية على occupancy_status وscopeOccupancy؛ لا تُدّعى كحالة نهاية شهر تاريخية.', 'metrics' => $metrics];
    }

    private function contactLeaseGroup(): array
    {
        $contacts = Contact::where('company_id', $this->scope->companyId)->where('type', 'tenant');
        $location = fn ($lease) => $this->scope->scopeLeaseLocation($lease);
        $active = (clone $contacts)->whereHas('activeLeases', $location)->count();
        $former = (clone $contacts)->whereDoesntHave('activeLeases', $location)->whereHas('leases', function ($lease) use ($location) {
            $location($lease);
            $lease->where(fn ($q) => $q->where('status', 'ended')->orWhere(fn ($x) => $x->where('status', 'active')->whereDate('ends_on', '<', today())));
        })->count();
        $none = (clone $contacts)->whereDoesntHave('leases', $location)->count();
        $contactParams = array_filter(['contact_property' => $this->scope->propertyId, 'contact_unit' => $this->scope->unitId]);
        $metrics = [
            $this->metric('المستأجرون الحاليون', $active, 'مستأجر لديه عقد معتمد نافذ اليوم.', $this->moduleUrl('contacts', $contactParams + ['contact_lease' => 'active'])),
            $this->metric('المستأجرون السابقون', $former, 'لديه عقد سابق أو منتهٍ ولا عقد نافذ الآن.', $this->moduleUrl('contacts', $contactParams + ['contact_lease' => 'former'])),
            $this->metric('مستأجرون بلا عقد', $none, 'جهة مستأجر لا يوجد لها عقد ضمن النطاق؛ لا تُخلط مع المستأجر السابق.', $this->moduleUrl('contacts', $contactParams + ['contact_lease' => 'none'])),
        ];
        $leases = $this->scope->leases();
        $today = today()->toDateString();
        $days = (int) $this->company()->setting('lease_alert_days', 45);
        $definitions = [
            'current' => [(clone $leases)->current()->count(), 'عقود معتمدة نافذة اليوم.', []],
            'expiring' => [(clone $leases)->where('status', 'active')->whereDate('ends_on', '>=', $today)->whereDate('ends_on', '<=', today()->addDays($days))->count(), 'عقود نافذة تنتهي خلال '.$days.' يوماً.', ['alert' => 'expiring']],
            'expired_open' => [(clone $leases)->where('status', 'active')->whereDate('ends_on', '<', $today)->count(), 'عقود انتهى تاريخها ولم تُغلق.', ['alert' => 'expired_open']],
            'upcoming' => [(clone $leases)->where('status', 'active')->whereDate('starts_on', '>', $today)->count(), 'عقود معتمدة يبدأ إشغالها لاحقاً.', ['alert' => 'upcoming']],
            'cancelled' => [(clone $leases)->where('status', 'cancelled')->count(), 'عقود بحالة ملغاة.', ['alert' => 'cancelled']],
        ];
        $labels = ['current' => 'العقود النشطة', 'expiring' => 'تنتهي قريباً', 'expired_open' => 'منتهية دون إغلاق', 'upcoming' => 'إشغال قادم', 'cancelled' => 'عقود ملغاة'];
        foreach ($definitions as $key => [$count, $definition, $params]) {
            $metrics[] = $this->metric($labels[$key], $count, $definition, route('leases.index', $params + array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId])));
        }
        $renewals = (clone $leases)->whereNotNull('renewed_from_id')->whereBetween('created_at', [$this->scope->from->startOfDay(), $this->scope->to->endOfDay()])->count();
        $metrics[] = $this->metric('التجديدات خلال الفترة', $renewals, 'عقود جديدة مرتبطة بعقد سابق أُنشئت خلال الفترة.', route('leases.index', ['alert' => 'renewals', 'from' => $this->scope->fromDate(), 'to' => $this->scope->toDate()] + array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId])));
        return ['key' => 'leases', 'title' => 'المستأجرون والعقود', 'note' => 'الحالات الحالية حسب اليوم؛ التجديدات وحدها مرتبطة بفترة الإنشاء المختارة.', 'metrics' => $metrics];
    }

    public function invoiceBalance(Builder $query): float
    {
        $balance = 0.0;
        // Clamp each invoice independently: an overpayment/import anomaly on one invoice
        // must never hide the outstanding balance of another invoice.
        (clone $query)->select('invoices.id', 'invoices.amount')
            ->withSum('payments as payments_sum_amount', 'amount')
            ->chunkById(500, function ($invoices) use (&$balance) {
                foreach ($invoices as $invoice) {
                    $balance += max(0, (float) $invoice->amount - (float) ($invoice->payments_sum_amount ?? 0));
                }
            });
        return round($balance, 3);
    }

    private function financeGroup(): array
    {
        $open = $this->scope->invoices()->whereIn('status', ['unpaid', 'partially_paid']);
        $overdue = (clone $open)->whereDate('due_on', '<', today());
        $dueSoon = (clone $open)->whereDate('due_on', '>=', today())->whereDate('due_on', '<=', today()->addDays(7));
        $payments = $this->scope->payments()->whereDate('paid_on', '>=', $this->scope->fromDate())->whereDate('paid_on', '<=', $this->scope->toDate());
        $ledger = $this->scope->ledger()->whereDate('posted_on', '>=', $this->scope->fromDate())->whereDate('posted_on', '<=', $this->scope->toDate())->whereNull('transfer_group');
        $income = (float) (clone $ledger)->where('direction', 'in')->sum('amount');
        $expense = (float) (clone $ledger)->where('direction', 'out')->sum('amount');
        // V13: same ledger, split by accounting nature (deposits / owner money are not revenue; deposit refunds are not expenses).
        $classes = FinanceClassification::totals(clone $ledger);
        $invoiceParams = array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId]);
        $financeParams = $this->scope->queryParameters(['direction' => 'in']);
        $metrics = [
            $this->metric('تحصيلات الفترة', (float) (clone $payments)->sum('amount'), 'مجموع دفعات استحقاقات الإيجار المسجلة بتاريخ الدفع خلال الفترة، بما فيها القيود العكسية.', route('analytics.collections', $this->scope->queryParameters()), 'money', 'عدد السندات: '.(clone $payments)->count()),
            $this->metric('المقبوضات النقدية والبنكية', $income, 'قيود الدفتر الواردة خلال الفترة دون التحويلات الداخلية.', route('finance.index', $financeParams), 'money'),
            $this->metric('مصروفات الفترة', $expense, 'قيود الدفتر الصادرة خلال الفترة دون التحويلات الداخلية؛ لا تشمل تقدير استهلاك العدادات.', route('finance.index', $this->scope->queryParameters(['direction' => 'out'])), 'money'),
            $this->metric('صافي التدفق', $income - $expense, 'المقبوضات ناقص المدفوعات في الدفتر؛ ليس صافي الربح المحاسبي.', route('analytics.finance', $this->scope->queryParameters()), 'money'),
            $this->metric('إيرادات تشغيلية (صافي)', $classes['revenue'], 'إيجار + سعي + رسوم + إيرادات أخرى، صافي القيود العكسية؛ لا يشمل التأمين أو أموال الملاك.', route('finance.index', $this->scope->queryParameters(['class' => 'revenue'])), 'money'),
            $this->metric('مصروفات تشغيلية (صافي)', $classes['expense'], 'مصروفات مدفوعة صافي الإلغاءات؛ لا تشمل رد التأمين أو تسليم أموال الملاك أو تقدير العدادات.', route('finance.index', $this->scope->queryParameters(['class' => 'expense'])), 'money'),
            $this->metric('تأمينات مقبوضة صافي الفترة', $classes['deposit'], 'قبض التأمين ناقص ردّه خلال الفترة — التزام قابل للاسترداد وليس إيراداً.', route('finance.index', $this->scope->queryParameters(['class' => 'deposit'])), 'money'),
            $this->metric('أموال الملاك (أمانات) صافي الفترة', $classes['owner'], 'المحصّل لحساب ملاك ناقص المسلّم لهم — ليس إيراداً للشركة.', route('finance.index', $this->scope->queryParameters(['class' => 'owner'])), 'money'),
            $this->metric('المستحقات المفتوحة', (clone $open)->count(), 'استحقاقات إيجار غير مسددة أو مسددة جزئياً حالياً.', route('invoices.index', ['status' => 'open'] + $invoiceParams)),
            $this->metric('الرصيد المفتوح', $this->invoiceBalance($open), 'قيمة الاستحقاقات المفتوحة ناقص دفعاتها، مع حد أدنى صفر.', route('invoices.index', ['status' => 'open'] + $invoiceParams), 'money'),
            $this->metric('المستحقات المتأخرة', (clone $overdue)->count(), 'استحقاق إيجار مفتوح تجاوز تاريخ استحقاقه اليوم.', route('invoices.index', ['status' => 'overdue'] + $invoiceParams)),
            $this->metric('مبلغ المتأخر', $this->invoiceBalance($overdue), 'رصيد الاستحقاقات المفتوحة المتأخرة.', route('invoices.index', ['status' => 'overdue'] + $invoiceParams), 'money'),
            $this->metric('مستحق خلال 7 أيام', (clone $dueSoon)->count(), 'استحقاقات مفتوحة يحل موعد استحقاقها خلال الأيام السبعة القادمة.', route('invoices.index', ['status' => 'due_soon'] + $invoiceParams)),
            $this->metric('متوسط تأخر الاستحقاقات المفتوحة', $this->averageOverdueDays($overdue), 'متوسط (اليوم − تاريخ الاستحقاق) للاستحقاقات المفتوحة المتأخرة.', route('invoices.index', ['status' => 'overdue'] + $invoiceParams), 'text'),
        ];
        $metrics[] = $this->collectionRateMetric();
        return ['key' => 'finance', 'title' => 'المستحقات والتحصيل والتدفق', 'note' => 'التحصيل والمصروف حسب الفترة؛ الأرصدة المفتوحة والمتأخرة حالة حالية. لا تُجمع المستوردات غير المرحلة تلقائياً.', 'metrics' => $metrics];
    }

    private function averageOverdueDays(Builder $overdue): ?string
    {
        $dates = (clone $overdue)->pluck('due_on');
        if ($dates->isEmpty()) return null;
        $days = $dates->map(fn ($date) => max(0, Carbon::parse($date)->diffInDays(today())))->avg();
        return number_format((float) $days, 1).' يوم';
    }

    private function collectionRateMetric(): array
    {
        $invoices = $this->scope->invoices()->whereNotIn('status', ['void'])->whereDate('due_on', '>=', $this->scope->fromDate())->whereDate('due_on', '<=', $this->scope->toDate());
        $due = (float) (clone $invoices)->sum('amount');
        $paid = (float) Payment::where('company_id', $this->scope->companyId)->whereIn('invoice_id', (clone $invoices)->select('invoices.id'))->whereDate('paid_on', '<=', $this->scope->toDate())->sum('amount');
        $rate = $due > 0 ? max(0, min(100, round($paid * 100 / $due, 1))) : null;
        return $this->metric('نسبة تحصيل المستحق', $rate, 'دفعات الاستحقاقات الإيجارية المستحقة خلال الفترة ÷ قيمة تلك الاستحقاقات؛ المقام لا يشمل الملغاة.', route('invoices.index', ['due_from' => $this->scope->fromDate(), 'due_to' => $this->scope->toDate(), 'status' => 'collectable'] + array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId])), 'percent');
    }

    private function maintenanceGroup(): array
    {
        $tickets = $this->scope->tickets();
        $open = (clone $tickets)->whereIn('status', \App\Models\MaintenanceTicket::OPEN_STATUSES);
        $params = array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId]);
        $resolved = (clone $tickets)->whereIn('status', ['resolved', 'closed'])->whereNotNull('closed_at')->whereBetween('closed_at', [$this->scope->from->startOfDay(), $this->scope->to->endOfDay()]);
        $durations = (clone $resolved)->get(['created_at', 'closed_at'])->map(fn ($t) => $t->created_at->diffInHours($t->closed_at));
        $metrics = [
            $this->metric('طلبات مفتوحة', (clone $open)->count(), 'طلبات جديدة أو قيد المعالجة أو بانتظار طرف آخر.', route('maintenance.index', ['status' => 'open', 'show' => 'all'] + $params)),
            $this->metric('طلبات عاجلة', (clone $open)->whereIn('priority', ['urgent', 'high'])->count(), 'طلبات مفتوحة بأولوية عالية أو عاجلة.', route('maintenance.index', ['status' => 'open', 'priority' => 'urgent_high', 'show' => 'all'] + $params)),
            $this->metric('طلبات متأخرة', (clone $open)->whereNotNull('due_on')->whereDate('due_on', '<', today())->count(), 'طلبات مفتوحة تجاوز موعدها المحدد.', route('maintenance.index', ['status' => 'overdue', 'show' => 'all'] + $params)),
            $this->metric('اكتملت خلال الفترة', (clone $resolved)->count(), 'طلبات أُغلقت أو حُلّت خلال الفترة ولها طابع إغلاق.', route('maintenance.index', ['status' => 'completed', 'show' => 'all', 'from' => $this->scope->fromDate(), 'to' => $this->scope->toDate()] + $params)),
            $this->metric('متوسط زمن الحل', $durations->isEmpty() ? null : number_format((float) $durations->avg(), 1).' ساعة', 'متوسط created_at إلى closed_at للطلبات المكتملة ذات الطوابع الصحيحة؛ العينة '.$durations->count().'.', route('maintenance.index', ['status' => 'completed', 'show' => 'all', 'from' => $this->scope->fromDate(), 'to' => $this->scope->toDate()] + $params), 'text'),
        ];
        return ['key' => 'maintenance', 'title' => 'الصيانة والخدمات', 'note' => 'تكلفة الصيانة المدفوعة تظهر في الرقابة المالية من القيود فقط؛ تقدير العدادات ليس مصروفاً.', 'metrics' => $metrics];
    }

    private function utilityGroup(): array
    {
        $meterIds = (clone $this->scope->meters())->select('id');
        $rows = MeterReading::where('meter_readings.company_id', $this->scope->companyId)
            ->join('meters', 'meters.id', '=', 'meter_readings.meter_id')
            ->whereIn('meter_readings.meter_id', $meterIds)
            ->whereDate('meter_readings.reading_date', '>=', $this->scope->fromDate())
            ->whereDate('meter_readings.reading_date', '<=', $this->scope->toDate())
            ->whereNotNull('meter_readings.consumption')
            ->selectRaw('meters.utility_type, COUNT(meter_readings.id) readings_count, SUM(meter_readings.consumption) consumption, SUM(meter_readings.consumption * meters.tariff_per_unit) estimated_cost')
            ->groupBy('meters.utility_type')->get()->keyBy('utility_type');
        $metrics = [];
        foreach (['electricity' => 'الكهرباء', 'water' => 'الماء'] as $type => $label) {
            $row = $rows->get($type);
            $unit = $type === 'electricity' ? 'ك.و.س' : 'م³';
            $params = ['utility_type' => $type] + array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId]);
            $metrics[] = $this->metric('استهلاك '.$label, $row?->consumption !== null ? number_format((float) $row->consumption, 3).' '.$unit : null, 'مجموع فروق القراءات المحسوبة خلال الفترة؛ القراءة التأسيسية وحدها لا تكفي.', route('meters.index', $params), 'text', $row ? 'عدد القراءات المحتسبة: '.$row->readings_count : null);
            if ($this->scope->financeVisible()) {
                $metrics[] = $this->metric('تكلفة '.$label.' التقديرية', $row?->estimated_cost !== null ? (float) $row->estimated_cost : null, 'الاستهلاك × التعرفة الحالية لكل قراءة؛ تقدير مستقل وليس قيداً أو فاتورة أو مصروفاً مدفوعاً.', route('meters.index', $params), 'money');
            }
        }
        return ['key' => 'utilities', 'title' => 'العدادات والاستهلاك', 'note' => 'الفترات غير المكتملة لا تُفسَّر كهدر. راجع صفحة العداد لتغطية القراءات والتصفير والاستبدال.', 'metrics' => $metrics];
    }

    private function reservationGroup(): array
    {
        $base = $this->scope->reservations();
        $today = today()->toDateString();
        $params = array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId]);
        $metrics = [
            $this->metric('حجوزات قادمة', (clone $base)->whereIn('status', ['pending', 'confirmed'])->whereDate('check_in', '>', $today)->count(), 'حجوزات مبدئية أو مؤكدة يبدأ دخولها بعد اليوم.', route('reservations.index', ['view' => 'upcoming'] + $params)),
            $this->metric('حجوزات مؤكدة', (clone $base)->where('status', 'confirmed')->whereDate('check_out', '>', $today)->count(), 'حجوزات مؤكدة لم ينتهِ تاريخ خروجها.', route('reservations.index', ['status' => 'confirmed', 'current' => 1] + $params)),
            $this->metric('إقامات منتهية خلال الفترة', (clone $base)->where('status', 'completed')->whereDate('check_out', '>=', $this->scope->fromDate())->whereDate('check_out', '<=', $this->scope->toDate())->count(), 'حجوزات مكتملة بتاريخ خروج ضمن الفترة.', route('reservations.index', ['status' => 'completed', 'from' => $this->scope->fromDate(), 'to' => $this->scope->toDate()] + $params)),
        ];
        return ['key' => 'reservations', 'title' => 'الحجوزات', 'note' => 'لا تُنشأ حالات تعارض افتراضية؛ يعتمد النظام على الحجوزات المسجلة ومنع التعارض الحالي.', 'metrics' => $metrics];
    }

    private function constructionGroup(): array
    {
        $projects = $this->scope->projects();
        $params = array_filter(['f' => array_filter(['property_id' => $this->scope->propertyId])]);
        $expenses = $this->scope->projectExpenses()->whereDate('spent_on', '>=', $this->scope->fromDate())->whereDate('spent_on', '<=', $this->scope->toDate());
        $metrics = [
            $this->metric('مشاريع نشطة', (clone $projects)->where('status', 'active')->count(), 'مشاريع المقاولات بحالة قيد التنفيذ.', $this->moduleUrl('projects', ['f' => ['status' => 'active'] + ($params['f'] ?? [])])),
            $this->metric('مشاريع متعثرة زمنياً', (clone $projects)->where('status', 'active')->whereNotNull('ends_on')->whereDate('ends_on', '<', today())->where('progress', '<', 100)->count(), 'مشروع نشط تجاوز التسليم المتوقع ولم يكتمل.', $this->moduleUrl('projects', ['f' => ['status' => 'active'] + ($params['f'] ?? []), 'project_timing' => 'overdue'])), 
            $this->metric('متوسط الإنجاز', ($avg = (clone $projects)->whereIn('status', ['active', 'planned'])->avg('progress')) !== null ? round((float) $avg, 1) : null, 'متوسط نسبة الإنجاز للمشاريع النشطة والمخططة.', $this->moduleUrl('projects', $params), 'percent'),
        ];
        if ($this->scope->financeVisible()) {
            $metrics[] = $this->metric('مصروف المشاريع خلال الفترة', (float) (clone $expenses)->sum('amount'), 'مصروفات المقاولات المسجلة في سجل المشاريع خلال الفترة؛ منفصلة عن صيانة العقارات.', $this->moduleUrl('expenses', ['date_field' => 'spent_on', 'date_from' => $this->scope->fromDate(), 'date_to' => $this->scope->toDate()] + $params), 'money');
        }
        return ['key' => 'construction', 'title' => 'المقاولات', 'note' => 'تظهر فقط عند تفعيل المقاولات. مصروف المشاريع ليس تلقائياً قيداً نقدياً في الدفتر.', 'metrics' => $metrics];
    }

    public function financialSummary(): array
    {
        $current = $this->scope->ledger()->whereDate('posted_on', '>=', $this->scope->fromDate())->whereDate('posted_on', '<=', $this->scope->toDate())->whereNull('transfer_group');
        [$previousFrom, $previousTo] = $this->scope->previousPeriod();
        $previous = $this->scope->ledger()->whereDate('posted_on', '>=', $previousFrom->toDateString())->whereDate('posted_on', '<=', $previousTo->toDateString())->whereNull('transfer_group');
        $sum = fn (Builder $query, string $direction) => (float) (clone $query)->where('direction', $direction)->sum('amount');
        $income = $sum($current, 'in'); $expense = $sum($current, 'out');
        $previousIncome = $sum($previous, 'in'); $previousExpense = $sum($previous, 'out');
        $categories = (clone $current)->where('direction', 'out')->select('category', DB::raw('SUM(amount) total'), DB::raw('COUNT(*) entries_count'))->groupBy('category')->orderByDesc('total')->get();
        $properties = (clone $current)->with('property:id,name')->select('property_id', DB::raw("SUM(CASE WHEN direction='in' THEN amount ELSE 0 END) income"), DB::raw("SUM(CASE WHEN direction='out' THEN amount ELSE 0 END) expense"))->groupBy('property_id')->orderByDesc('expense')->get();
        $overdue = $this->scope->invoices()->whereIn('status', ['unpaid', 'partially_paid'])->whereDate('due_on', '<', today());
        $unlinked = $this->scope->payments()->whereDoesntHave('ledgerEntry')->count();
        return [
            'income' => $income, 'expense' => $expense, 'net' => $income - $expense,
            'previous_income' => $previousIncome, 'previous_expense' => $previousExpense,
            'previous_from' => $previousFrom->toDateString(), 'previous_to' => $previousTo->toDateString(),
            'categories' => $categories, 'properties' => $properties,
            'overdue_count' => (clone $overdue)->count(), 'overdue_balance' => $this->invoiceBalance($overdue),
            'unlinked_payments' => $unlinked,
            // V13: accounting nature of the same entries (deposit / owner money / refunds are not operating figures).
            'classes' => FinanceClassification::totals(clone $current), 'previous_classes' => FinanceClassification::totals(clone $previous),
        ];
    }

    /** V13 — vouchers, commissions, deposits, workers and tasks. Each card links to the list with the SAME filter. */
    private function operationsGroup(): array
    {
        $c = $this->scope->companyId;
        $loc = array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId]);
        $restricted = \App\Support\PropertyAccess::restricted($this->scope->user) ? \App\Support\PropertyAccess::grantedPropertyIds($this->scope->user) : null;
        $located = function (Builder $q) use ($restricted) {
            if ($restricted !== null) $q->whereIn('property_id', $restricted);
            return $q->when($this->scope->propertyId, fn ($x, $id) => $x->where('property_id', $id))->when($this->scope->unitId, fn ($x, $id) => $x->where('unit_id', $id));
        };
        $metrics = [];
        if ($this->scope->financeVisible() && \Illuminate\Support\Facades\Schema::hasTable('vouchers')) {
            $period = ['from' => $this->scope->fromDate(), 'to' => $this->scope->toDate()];
            $v = fn () => $located(Voucher::where('company_id', $c))->whereDate('voucher_date', '>=', $this->scope->fromDate())->whereDate('voucher_date', '<=', $this->scope->toDate());
            $metrics[] = $this->metric('سندات قبض مباشرة مرحّلة', (float) $v()->where('voucher_type', 'receipt')->where('status', 'posted')->sum('amount'), 'سندات القبض غير الإيجارية (سعي، تأمين، أمانات، رسوم) المرحّلة في الفترة.', route('vouchers.index', ['type' => 'receipt', 'status' => 'posted'] + $period + $loc), 'money', 'عدد: '.$v()->where('voucher_type', 'receipt')->where('status', 'posted')->count());
            $metrics[] = $this->metric('سندات صرف مرحّلة', (float) $v()->where('voucher_type', 'disbursement')->where('status', 'posted')->sum('amount'), 'كل سندات الصرف المرحّلة (تشمل رد التأمين وتسليم أموال الملاك إن وجدت).', route('vouchers.index', ['type' => 'disbursement', 'status' => 'posted'] + $period + $loc), 'money', 'عدد: '.$v()->where('voucher_type', 'disbursement')->where('status', 'posted')->count());
            if (!$this->scope->propertyId && !$this->scope->unitId && $restricted === null) {
                $metrics[] = $this->metric('مصروفات عامة للشركة', (float) $v()->where('voucher_type', 'disbursement')->where('status', 'posted')->whereNull('property_id')->sum('amount'), 'سندات صرف مرحّلة غير مرتبطة بعقار؛ لا تُنسب لعقار اعتباطياً.', route('vouchers.index', ['type' => 'disbursement', 'status' => 'posted', 'scope' => 'general'] + $period), 'money');
            }
            $metrics[] = $this->metric('سندات بانتظار الاعتماد', $located(Voucher::where('company_id', $c))->where('status', 'pending_approval')->count(), 'سندات تجاوزت حد الاعتماد ولم تؤثر في الأرصدة بعد (حالة حالية).', route('vouchers.index', ['status' => 'pending_approval'] + $loc));
            $com = fn () => $located(BrokerageCommission::where('company_id', $c));
            $metrics[] = $this->metric('عمولات سعي غير مسددة', $com()->whereIn('status', ['due', 'partial'])->count(), 'استحقاقات سعي مستحقة أو مسددة جزئياً (حالة حالية)؛ منفصلة عن الإيجار.', route('commissions.index', ['status' => 'open'] + $loc));
            $metrics[] = $this->metric('عمولات سعي متأخرة', $com()->whereIn('status', ['due', 'partial'])->whereNotNull('due_on')->whereDate('due_on', '<', today())->count(), 'عمولات تجاوزت تاريخ استحقاقها دون سداد كامل.', route('commissions.index', ['status' => 'overdue'] + $loc));
            $dep = fn () => $located(SecurityDeposit::where('company_id', $c));
            $held = $dep()->where('holder', 'company')->whereIn('status', ['held', 'partially_refunded'])->get();
            $metrics[] = $this->metric('تأمينات قائمة لدى الشركة', round($held->sum(fn ($d) => $d->heldBalance()), 3), 'رصيد التأمينات المقبوضة ناقص المردود والخصومات المعتمدة — التزام قابل للرد.', route('deposits.index', ['status' => 'open'] + $loc), 'money', 'عدد: '.$held->count());
            $metrics[] = $this->metric('تأمينات تحتاج تسوية', $dep()->whereIn('status', ['held', 'partially_refunded'])->whereHas('lease', fn ($l) => $l->whereIn('status', ['ended', 'cancelled'])->orWhereDate('ends_on', '<', today()))->count(), 'تأمين محفوظ لعقد منتهٍ؛ يحتاج رداً أو خصماً موثقاً ومعتمداً.', route('deposits.index', ['status' => 'needs_settlement'] + $loc));
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('workers')) {
            $workers = fn () => Worker::where('company_id', $c)->when($restricted !== null || $this->scope->propertyId, fn ($q) => $q->whereHas('activeAssignments', fn ($a) => $a->when($restricted !== null, fn ($x) => $x->whereIn('property_id', $restricted))->when($this->scope->propertyId, fn ($x, $id) => $x->where('property_id', $id))));
            $wp = array_filter(['property_id' => $this->scope->propertyId]);
            $metrics[] = $this->metric('العاملون النشطون', $workers()->where('status', 'active')->count(), 'سجلات عاملين/حراس نشطة (بحساب دخول أو بدونه)'.($this->scope->propertyId ? ' مكلفين بالعقار' : '').'.', route('workers.index', ['f' => ['status' => 'active']] + $wp));
            $metrics[] = $this->metric('الحراس', $workers()->where('status', 'active')->where('job_role', 'guard')->count(), 'عاملون نشطون بوظيفة حارس/ناطور.', route('workers.index', ['f' => ['status' => 'active', 'job_role' => 'guard']] + $wp));
            $tasks = $located(WorkerTask::where('company_id', $c))->whereIn('status', ['pending', 'in_progress']);
            $tp = array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId]);
            $metrics[] = $this->metric('مهام مفتوحة للعاملين', (clone $tasks)->count(), 'مهام بانتظار التنفيذ أو قيد التنفيذ.', route('workers.tasks', ['status' => 'open'] + $tp));
            $metrics[] = $this->metric('مهام متأخرة', (clone $tasks)->whereNotNull('due_on')->whereDate('due_on', '<', today())->count(), 'مهام مفتوحة تجاوزت تاريخ استحقاقها.', route('workers.tasks', ['status' => 'overdue'] + $tp));
        }
        return ['key' => 'operations', 'title' => 'السندات والسعي والتأمين والعاملون', 'note' => 'الأرقام المالية من السندات المرحّلة فقط؛ التأمين وأموال الملاك ليست إيراداً. أرقام العاملين والمهام حالة حالية.', 'metrics' => $metrics];
    }
}
