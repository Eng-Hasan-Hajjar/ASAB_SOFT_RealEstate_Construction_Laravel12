<?php

namespace App\Services\Analytics;

use App\Services\MeterConsumption;
use Carbon\CarbonImmutable;

/** Explainable, deterministic rules only. No external AI, web request or automatic action. */
final class SmartInsightService
{
    public function __construct(private readonly AnalyticsContext $scope) {}

    public function analyze(): array
    {
        $insights = [];
        $this->inactiveUnits($insights);
        $this->overdueInvoices($insights);
        $this->collectionChange($insights);
        $this->expenseChange($insights);
        $this->utilityAnomalies($insights);
        $hasData = $this->scope->units()->exists()
            || $this->scope->invoices()->exists()
            || $this->scope->ledger()->exists()
            || $this->scope->meters()->whereHas('readings')->exists();
        return [
            'insights' => $insights,
            'has_data' => $hasData,
            'empty_message' => $hasData
                ? 'لا توجد تغيرات تجاوزت العتبات المضبوطة ضمن البيانات والفترة الحاليتين.'
                : 'لا تتوفر بيانات كافية لإصدار تحليل موثوق حالياً',
            'generated_at' => now(),
        ];
    }

    private function add(array &$insights, string $type, string $title, string $result, string $comparison, string $confidence, string $action, string $url, string $severity = 'info'): void
    {
        $insights[] = compact('type', 'title', 'result', 'comparison', 'confidence', 'action', 'url', 'severity');
    }

    private function inactiveUnits(array &$insights): void
    {
        $total = $this->scope->units()->count();
        if ($total < 5) return;
        $inactive = $this->scope->units()->occupancy('inactive')->count();
        $ratio = $inactive * 100 / $total;
        if ($inactive < 2 || $ratio < 20) return;
        $this->add($insights, 'inactive_units', 'كثرة الوحدات غير النشطة',
            number_format($inactive).' وحدة غير نشطة من أصل '.number_format($total).' ('.number_format($ratio, 1).'%).',
            'الحالة التشغيلية الحالية؛ الحد الأدنى للتحليل 5 وحدات ونسبة 20% ووحدتان.',
            'مرتفعة — العدد الفعلي للوحدات الحالية كافٍ لهذه القاعدة.',
            'راجع سبب التعطيل وخطط إعادة التأهيل؛ لا تغيّر الحالة جماعياً دون معاينة.',
            route('modules.index', ['module' => 'units', 'f' => ['status' => 'inactive'] + array_filter(['property_id' => $this->scope->propertyId])]), 'warning');
    }

    private function overdueInvoices(array &$insights): void
    {
        if (!$this->scope->financeVisible()) return;
        $query = $this->scope->invoices()->whereIn('status', ['unpaid', 'partially_paid'])->whereDate('due_on', '<', today());
        $count = (clone $query)->count();
        if (!$count) return;
        $amount = (new SmartAnalyticsService($this->scope))->invoiceBalance($query);
        $this->add($insights, 'overdue', 'متأخرات تحتاج متابعة',
            number_format($count).' استحقاق إيجار مفتوح متأخر برصيد '.$this->money($amount).'.',
            'تاريخ اليوم '.today()->toDateString().' مقارنة بتاريخ استحقاق كل مطالبة إيجارية مفتوحة.',
            'مرتفعة — مبني على '.$count.' استحقاق إيجار ودفعاته.',
            'راجع المستحقات الإيجارية والدفعات وتواصل مع مسؤول التحصيل؛ لا يُتخذ إجراء مالي آلي.',
            route('invoices.index', ['status' => 'overdue'] + array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId])), 'critical');
    }

    private function sums(string $direction, CarbonImmutable $from, CarbonImmutable $to): float
    {
        // V13: compare OPERATING figures only — deposits, owner money and deposit refunds would distort the comparison.
        $q = $this->scope->ledger()->whereDate('posted_on', '>=', $from->toDateString())->whereDate('posted_on', '<=', $to->toDateString());
        $direction === 'in' ? \App\Support\FinanceClassification::scopeOperatingRevenue($q) : \App\Support\FinanceClassification::scopeOperatingExpense($q);
        return (float) $q->sum('amount');
    }

    private function collectionChange(array &$insights): void
    {
        if (!$this->scope->financeVisible()) return;
        [$previousFrom, $previousTo] = $this->scope->previousPeriod();
        $current = $this->sums('in', $this->scope->from, $this->scope->to);
        $previous = $this->sums('in', $previousFrom, $previousTo);
        if ($previous <= 0 || $current >= $previous * 0.8) return;
        $change = ($current - $previous) * 100 / $previous;
        $this->add($insights, 'collection_drop', 'انخفاض المقبوضات عن الفترة السابقة',
            'المقبوضات التشغيلية '.$this->money($current).' مقابل '.$this->money($previous).' سابقاً ('.number_format($change, 1).'%).',
            $this->scope->label().' مقارنة بـ '.$previousFrom->toDateString().' — '.$previousTo->toDateString().'، مع استبعاد التحويلات.',
            'متوسطة — فترتان متساويتان؛ راجع موسمية النشاط واكتمال الترحيل.',
            'راجع الاستحقاقات المستحقة والحركات غير المرحلة قبل تفسير الانخفاض.',
            route('finance.index', ['from' => $this->scope->fromDate(), 'to' => $this->scope->toDate(), 'direction' => 'in'] + array_filter(['property_id' => $this->scope->propertyId, 'unit_id' => $this->scope->unitId])), 'warning');
    }

    private function expenseChange(array &$insights): void
    {
        if (!$this->scope->financeVisible()) return;
        [$previousFrom, $previousTo] = $this->scope->previousPeriod();
        $current = $this->sums('out', $this->scope->from, $this->scope->to);
        $previous = $this->sums('out', $previousFrom, $previousTo);
        $threshold = (float) \App\Support\Workspace::company()->setting('analytics.expense_increase_percent', 30);
        $minimum = (float) \App\Support\Workspace::company()->setting('analytics.expense_increase_minimum', 1000);
        if ($previous <= 0 || $current - $previous < $minimum || $current < $previous * (1 + $threshold / 100)) return;
        $change = ($current - $previous) * 100 / $previous;
        $this->add($insights, 'expense_spike', 'زيادة مصروفات تستحق المراجعة',
            'المصروف التشغيلي '.$this->money($current).' بزيادة '.$this->money($current - $previous).' ('.number_format($change, 1).'%).',
            'الفترة السابقة '.$this->money($previous).'؛ عتبة الشركة '.number_format($threshold, 1).'% وحد الفرق '.$this->money($minimum).'.',
            'متوسطة — فترتان متساويتان من القيود المرحلة، ولا يشمل التقدير أو التحويل الداخلي.',
            'راجع التصنيفات والسندات وحدد ما إذا كانت الزيادة موسمية أو قابلة للخفض.',
            route('analytics.finance', $this->scope->queryParameters()), 'warning');
    }

    private function utilityAnomalies(array &$insights): void
    {
        $meters = $this->scope->meters()->where('status', 'active')->with('unit:id,code')->limit(100)->get();
        if ($meters->isEmpty()) return;
        $percentage = (float) \App\Support\Workspace::company()->setting('analytics.utility_increase_percent', 50);
        $absolute = (float) \App\Support\Workspace::company()->setting('analytics.utility_increase_absolute', 100);
        $service = app(MeterConsumption::class);
        $targetMonth = CarbonImmutable::today()->startOfMonth()->subMonthNoOverflow();
        foreach ($meters as $meter) {
            $values = [];
            $complete = true;
            for ($i = 0; $i < 4; $i++) {
                $month = $targetMonth->subMonthsNoOverflow($i);
                $from = $month->startOfMonth()->toDateString(); $to = $month->endOfMonth()->toDateString();
                $summary = $service->periodConsumption($meter, $from, $to);
                if ($summary['incomplete'] || $summary['consumption'] === null || $summary['reset_in_period']) { $complete = false; break; }
                $values[] = (float) $summary['consumption'];
            }
            if (!$complete || count($values) < 4) continue;
            $current = $values[0]; $baselineValues = array_slice($values, 1);
            $baseline = array_sum($baselineValues) / 3;
            if ($baseline <= 0 || $current - $baseline < $absolute || $current < $baseline * (1 + $percentage / 100)) continue;
            $change = ($current - $baseline) * 100 / $baseline;
            $this->add($insights, 'utility_'.$meter->id, 'تفاوت استهلاك غير معتاد — '.$meter->utility_type_label.' '.$meter->meter_number,
                'استهلاك '.$targetMonth->format('Y-m').' بلغ '.number_format($current, 3).' '.$meter->unit_label.' مقابل خط أساس '.number_format($baseline, 3).' ('.number_format($change, 1).'%).',
                'متوسط 3 أشهر كاملة سابقة، مع قراءات مكتملة ودون تصفير؛ العينة 4 أشهر كاملة.',
                'متوسطة — كفاية العينة متحققة، لكن يلزم استبعاد تغير الإشغال والطقس والتعرفة.',
                'راجع القراءات والعداد والإشغال؛ هذا تفاوت يحتاج مراجعة وليس اتهاماً بسوء استخدام.',
                route('meters.show', $meter), 'warning');
        }
    }

    private function money(float $amount): string { return \App\Support\Workspace::company()->money($amount); }
}
