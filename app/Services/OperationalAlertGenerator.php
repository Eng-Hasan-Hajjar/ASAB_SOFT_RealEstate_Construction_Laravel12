<?php

namespace App\Services;

use App\Models\{Company, Invoice, Lease, MaintenanceTicket, OperationalAlert};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Idempotent in-platform alert projection. It never sends messages or changes business records.
 *
 * V13-AI: one stable alert_key per condition (dedup), refreshed — not duplicated — on every run;
 * resolved automatically when the condition disappears and re-opened (unread again) if it comes back.
 * Severity: info / warning / high / critical. Every alert carries evidence (reason + payload), a link
 * and a suggested action. Admin-only alerts (subscription) use audience = 'admin'.
 */
final class OperationalAlertGenerator
{
    private array $seen = [];
    private Company $company;

    public function generateCompany(Company $company): int
    {
        $this->company = $company;
        $this->seen = [];
        $this->invoiceAlerts();
        $this->leaseAlerts();
        $this->maintenanceAlerts();
        $this->expenseAlerts();
        $this->utilityAlerts();
        $this->v13Alerts();
        $this->voucherApprovalAlerts();
        $this->recurringMaintenanceAlerts();
        $this->dataConsistencyAlerts();
        $query = OperationalAlert::where('company_id', $company->id)->where('status', 'active');
        if ($this->seen) $query->whereNotIn('alert_key', $this->seen);
        $query->update(['status' => 'resolved', 'resolved_at' => now(), 'updated_at' => now()]);
        return OperationalAlert::where('company_id', $company->id)->where('status', 'active')->count();
    }

    /** Suggested next step per alert type (shown in the notification center and the assistant). */
    private const ACTIONS = [
        'invoice_overdue' => 'تواصل مع المستأجر وسجّل الدفعة من «سند قبض سريع» عند استلامها، أو راجع المستحق إن كان مسجلاً خطأ.',
        'lease_expiring' => 'قرر التجديد أو الإخلاء مبكراً وتواصل مع المستأجر.',
        'lease_expired' => 'جدّد العقد صراحةً أو أغلقه، ثم سوِّ التأمين إن وجد.',
        'maintenance_overdue' => 'حدّث حالة الطلب أو أعد جدولته وكلّف منفذاً.',
        'maintenance_urgent' => 'كلّف فنياً وحدد موعد التنفيذ.',
        'maintenance_recurring' => 'افحص السبب الجذري للعطل المتكرر قبل طلب إصلاح جديد.',
        'expense_spike' => 'راجع سندات الصرف للفترة وتأكد من صحة التصنيف وعدم التكرار.',
        'utility_anomaly' => 'تحقق من القراءات والعداد ثم من الاستخدام؛ ليس اتهاماً لأحد.',
        'voucher_pending' => 'راجع السند واعتمده أو ارفضه من صفحته.',
        'commission_overdue' => 'تابع الطرف الملزم بالسعي وسجّل القبض بسند مباشر عند الاستلام.',
        'deposit_settlement' => 'رُدّ التأمين بسند صرف أو اعتمد خصماً موثقاً، ثم سوِّه نهائياً.',
        'worker_task_overdue' => 'تابع المكلف أو أعد إسناد المهمة وتحديث موعدها.',
        'data_inconsistency' => 'افتح السجل وصحح البيانات أو اطلب من المحاسب المراجعة؛ لم يُعدّل النظام شيئاً.',
        'subscription_ending' => 'جدّد الاشتراك مع إدارة المنصة قبل انتهاء المهلة.',
    ];

    private function put(string $key, string $type, string $severity, string $title, string $reason, string $route, array $params = [], ?int $propertyId = null, ?int $unitId = null, bool $financial = false, array $payload = [], ?string $audience = null, ?string $action = null): void
    {
        $this->seen[] = $key;
        $alert = OperationalAlert::firstOrNew(['company_id' => $this->company->id, 'alert_key' => $key]);
        $reopened = $alert->exists && $alert->status !== 'active';
        if (!$alert->exists || $reopened) { $alert->detected_at = now(); $alert->occurrences = 1; }
        elseif ($alert->exists) $alert->occurrences = (int) $alert->occurrences + 1;
        $alert->fill([
            'type' => $type, 'severity' => $severity, 'title' => mb_substr($title, 0, 250), 'reason' => mb_substr($reason, 0, 1000),
            'route_name' => $route, 'route_params' => $params, 'property_id' => $propertyId, 'unit_id' => $unitId,
            'financial' => $financial, 'status' => 'active', 'resolved_at' => null, 'payload' => $payload,
            'audience' => $audience, 'suggested_action' => $action ?? (self::ACTIONS[$type] ?? null), 'last_detected_at' => now(),
        ])->save();
        // A condition that disappeared and came back is news again: clear per-user read/archive marks.
        if ($reopened) $alert->states()->delete();
    }

    private function invoiceAlerts(): void
    {
        Invoice::where('company_id', $this->company->id)->whereIn('status', ['unpaid', 'partially_paid'])
            ->whereDate('due_on', '<', today())->with('lease.unit')
            ->withSum(['payments as paid_sum' => fn ($q) => $q->where('company_id', $this->company->id)], 'amount')
            ->chunkById(200, function ($invoices) {
                foreach ($invoices as $invoice) {
                    $unit = $invoice->lease?->unit;
                    $balance = max(0, round((float) $invoice->amount - (float) $invoice->paid_sum, 3));
                    if ($balance <= 0) continue;
                    $days = (int) \Carbon\Carbon::parse($invoice->due_on)->diffInDays(today());
                    $severity = $days > 60 ? 'critical' : ($days > 15 ? 'high' : 'warning');
                    $this->put('invoice_overdue:'.$invoice->id.':'.$invoice->due_on, 'invoice_overdue', $severity,
                        'دفعة إيجار متأخرة '.$invoice->number,
                        'استحقت في '.$invoice->due_on.' (منذ '.$days.' يوماً) والرصيد المتبقي '.$this->company->money($balance).' بعد الدفعات المرحّلة.',
                        'invoices.show', ['invoice' => $invoice->id], $unit?->property_id, $unit?->id, true,
                        ['invoice_id' => $invoice->id, 'balance' => $balance, 'days_overdue' => $days]);
                }
            });
    }

    private function leaseAlerts(): void
    {
        $days = (int) $this->company->setting('lease_alert_days', 45);
        Lease::where('company_id', $this->company->id)->where('status', 'active')->with('unit')
            ->where(function ($query) use ($days) {
                $query->whereDate('ends_on', '<', today())->orWhereDate('ends_on', '<=', today()->addDays($days));
            })->chunkById(200, function ($leases) use ($days) {
                foreach ($leases as $lease) {
                    $expired = $lease->ends_on < today()->toDateString();
                    if (!$expired && $lease->ends_on < today()->toDateString()) continue;
                    $left = (int) today()->diffInDays(\Carbon\Carbon::parse($lease->ends_on), false);
                    $this->put(($expired ? 'lease_expired:' : 'lease_expiring:').$lease->id.':'.$lease->ends_on,
                        $expired ? 'lease_expired' : 'lease_expiring', $expired ? 'high' : ($left <= 7 ? 'high' : ($left <= 30 ? 'warning' : 'info')),
                        ($expired ? 'عقد منتهٍ دون إغلاق ' : 'عقد يقترب انتهاؤه ').$lease->contract_number,
                        $expired ? 'انتهى في '.$lease->ends_on.' وما زال بحالة معتمدة. جدده صراحة أو أغلقه.' : 'ينتهي في '.$lease->ends_on.' ضمن عتبة '.$days.' يوماً.',
                        'leases.show', ['lease' => $lease->id], $lease->unit?->property_id, $lease->unit_id, false,
                        ['lease_id' => $lease->id, 'ends_on' => $lease->ends_on]);
                }
            });
    }

    private function maintenanceAlerts(): void
    {
        MaintenanceTicket::where('company_id', $this->company->id)->whereIn('status', MaintenanceTicket::OPEN_STATUSES)
            ->where(function ($query) {
                $query->whereIn('priority', ['urgent', 'high'])->orWhere(fn ($q) => $q->whereNotNull('due_on')->whereDate('due_on', '<', today()));
            })->chunkById(200, function ($tickets) {
                foreach ($tickets as $ticket) {
                    $overdue = $ticket->due_on && $ticket->due_on < today()->toDateString();
                    $severity = $overdue ? ($ticket->priority === 'urgent' ? 'critical' : 'high') : ($ticket->priority === 'urgent' ? 'high' : 'warning');
                    $this->put('maintenance:'.($overdue ? 'overdue:' : 'urgent:').$ticket->id,
                        $overdue ? 'maintenance_overdue' : 'maintenance_urgent', $severity,
                        ($overdue ? 'طلب صيانة متأخر' : 'طلب صيانة عاجل').' — '.$ticket->title,
                        $overdue ? 'موعد الطلب '.$ticket->due_on.' وما زال مفتوحاً.' : 'الأولوية '.$ticket->priority.' والطلب ما زال مفتوحاً.',
                        'maintenance.show', ['ticket' => $ticket->id], $ticket->property_id, $ticket->unit_id, false,
                        ['ticket_id' => $ticket->id]);
                }
            });
    }

    private function expenseAlerts(): void
    {
        $from = CarbonImmutable::today()->startOfMonth(); $to = CarbonImmutable::today();
        $previousTo = $from->subDay();
        $previousFrom = $previousTo->subDays($from->diffInDays($to));
        // V13: operating expenses only — a deposit refund or owner payout is not an "expense spike".
        $current = \App\Support\FinanceClassification::scopeOperatingExpense(DB::table('ledger_entries')->where('company_id', $this->company->id))
            ->whereDate('posted_on', '>=', $from->toDateString())->whereDate('posted_on', '<=', $to->toDateString())
            ->selectRaw("COALESCE(property_id,0) property_id, SUM(amount) total")->groupByRaw('COALESCE(property_id,0)')->pluck('total', 'property_id');
        $previous = \App\Support\FinanceClassification::scopeOperatingExpense(DB::table('ledger_entries')->where('company_id', $this->company->id))
            ->whereDate('posted_on', '>=', $previousFrom->toDateString())->whereDate('posted_on', '<=', $previousTo->toDateString())
            ->selectRaw("COALESCE(property_id,0) property_id, SUM(amount) total")->groupByRaw('COALESCE(property_id,0)')->pluck('total', 'property_id');
        $percent = (float) $this->company->setting('analytics.expense_increase_percent', 30);
        $minimum = (float) $this->company->setting('analytics.expense_increase_minimum', 1000);
        foreach ($current as $propertyId => $amount) {
            $base = (float) ($previous[$propertyId] ?? 0); $amount = (float) $amount;
            if ($base <= 0 || $amount - $base < $minimum || $amount < $base * (1 + $percent / 100)) continue;
            $change = ($amount - $base) * 100 / $base;
            $propertyId = (int) $propertyId ?: null;
            $this->put('expense_spike:'.($propertyId ?? 0).':'.$from->format('Y-m'), 'expense_spike', $change >= 2 * $percent ? 'high' : 'warning',
                'زيادة مصروفات تحتاج مراجعة',
                'مصروف الشهر الحالي حتى اليوم '.$this->company->money($amount).' مقابل '.$this->company->money($base).' في الفترة السابقة المتساوية ('.$previousFrom->toDateString().' — '.$previousTo->toDateString().')؛ الزيادة '.number_format($change, 1).'% وتجاوزت عتبة '.number_format($percent, 1).'%.',
                'finance.index', array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'class' => 'expense', 'property_id' => $propertyId]),
                $propertyId, null, true, ['current' => $amount, 'previous' => $base]);
        }
    }

    private function utilityAlerts(): void
    {
        $percentage = (float) $this->company->setting('analytics.utility_increase_percent', 50);
        $absolute = (float) $this->company->setting('analytics.utility_increase_absolute', 100);
        $consumption = app(MeterConsumption::class);
        $target = CarbonImmutable::today()->startOfMonth()->subMonthNoOverflow();
        $meters = $this->company->id ? \App\Models\Meter::where('company_id', $this->company->id)->where('status', 'active')->limit(200)->get() : collect();
        foreach ($meters as $meter) {
            $values = [];
            foreach (range(0, 3) as $offset) {
                $month = $target->subMonthsNoOverflow($offset);
                $summary = $consumption->periodConsumption($meter, $month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString());
                if ($summary['incomplete'] || $summary['reset_in_period'] || $summary['consumption'] === null) { $values = []; break; }
                $values[] = (float) $summary['consumption'];
            }
            if (count($values) !== 4) continue;
            $current = $values[0]; $baseline = array_sum(array_slice($values, 1)) / 3;
            if ($baseline <= 0 || $current - $baseline < $absolute || $current < $baseline * (1 + $percentage / 100)) continue;
            $change = ($current - $baseline) * 100 / $baseline;
            $this->put('utility_anomaly:'.$meter->id.':'.$target->format('Y-m'), 'utility_anomaly', 'warning',
                'تفاوت استهلاك يحتاج مراجعة — '.$meter->meter_number,
                'استهلاك '.$target->format('Y-m').' '.number_format($current, 3).' '.$meter->unit_label.' مقابل متوسط 3 أشهر '.number_format($baseline, 3).'؛ الزيادة '.number_format($change, 1).'%. ليس اتهاماً بسوء استخدام.',
                'meters.show', ['meter' => $meter->id], $meter->property_id, $meter->unit_id, false,
                ['meter_id' => $meter->id, 'sample_months' => 4]);
        }
    }

    /** V13 — commissions overdue, deposits needing settlement, overdue worker tasks, subscription ending. Evidence + link, no blame. */
    private function v13Alerts(): void
    {
        $c = $this->company->id;
        if (\Illuminate\Support\Facades\Schema::hasTable('brokerage_commissions')) {
            \App\Models\BrokerageCommission::where('company_id', $c)->whereIn('status', ['due', 'partial'])->whereNotNull('due_on')->whereDate('due_on', '<', today())
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $r) {
                        $this->put('commission_overdue:'.$r->id, 'commission_overdue', 'warning', 'عمولة سعي متأخرة — '.$r->number,
                            'استحقاق '.$this->company->money($r->amount).' بتاريخ '.$r->due_on->format('Y-m-d').'، المتبقي '.$this->company->money($r->remaining()).'. العمولة منفصلة عن الإيجار.',
                            'commissions.show', ['commission' => $r->id], $r->property_id, $r->unit_id, true, ['amount' => (float) $r->amount, 'remaining' => $r->remaining()]);
                    }
                });
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('security_deposits')) {
            \App\Models\SecurityDeposit::where('company_id', $c)->where('holder', 'company')->whereIn('status', ['held', 'partially_refunded'])
                ->whereHas('lease', fn ($l) => $l->whereIn('status', ['ended', 'cancelled'])->orWhereDate('ends_on', '<', today()))
                ->with('lease:id,contract_number,ends_on')->chunkById(200, function ($rows) {
                    foreach ($rows as $d) {
                        $held = $d->heldBalance();
                        if ($held <= 0) continue;
                        $this->put('deposit_settlement:'.$d->id, 'deposit_settlement', 'warning', 'تأمين يحتاج تسوية — '.$d->number,
                            'العقد '.($d->lease?->contract_number ?? '').' انتهى في '.$d->lease?->ends_on.' ولا يزال '.$this->company->money($held).' محفوظاً. الرد أو الخصم يحتاج مستنداً وقراراً معتمداً.',
                            'deposits.show', ['deposit' => $d->id], $d->property_id, $d->unit_id, true, ['held' => $held]);
                    }
                });
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('worker_tasks')) {
            \App\Models\WorkerTask::where('company_id', $c)->whereIn('status', ['pending', 'in_progress'])->whereNotNull('due_on')->whereDate('due_on', '<', today())
                ->with('worker:id,name')->chunkById(200, function ($rows) {
                    foreach ($rows as $t) {
                        $this->put('worker_task_overdue:'.$t->id, 'worker_task_overdue', $t->due_on->lt(today()->subDays(7)) ? 'high' : 'warning', 'مهمة متأخرة — '.$t->title,
                            'الاستحقاق '.$t->due_on->format('Y-m-d').' · المكلف: '.($t->worker?->name ?? 'غير مسندة').'. تحتاج متابعة — ليست حكماً على الأداء.',
                            'workers.tasks', ['status' => 'overdue', 'property_id' => $t->property_id], $t->property_id, $t->unit_id, false, ['due_on' => $t->due_on->format('Y-m-d')]);
                    }
                });
        }
        $state = \App\Support\Subscriptions::state($this->company);
        if (in_array($state['state'] ?? null, ['expiring', 'grace'], true) && isset($state['sub'])) {
            $this->put('subscription_ending:'.$state['sub']->id.':'.\Carbon\Carbon::parse($state['sub']->ends_on)->format('Y-m-d'), 'subscription_ending', $state['state'] === 'grace' ? 'critical' : 'warning',
                'اشتراك الشركة قارب على الانتهاء',
                $state['state'] === 'grace' ? 'انتهى الاشتراك والشركة في فترة السماح حتى '.($state['grace_until'] ?? '').'.' : 'ينتهي الاشتراك خلال '.($state['days_left'] ?? '?').' يوماً.',
                'dashboard', [], null, null, false, ['state' => $state['state']], 'admin');
        }
    }

    /** V13-AI — vouchers waiting for a manager's approval (no balance effect yet). */
    private function voucherApprovalAlerts(): void
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('vouchers')) return;
        \App\Models\Voucher::where('company_id', $this->company->id)->where('status', 'pending_approval')->chunkById(200, function ($rows) {
            foreach ($rows as $v) {
                $age = (int) $v->created_at->diffInDays(now());
                $this->put('voucher_pending:'.$v->id, 'voucher_pending', $age >= 3 ? 'high' : 'warning', 'سند بانتظار الاعتماد — '.$v->number,
                    $v->kindLabel().' بمبلغ '.$this->company->money($v->amount).' أُنشئ منذ '.$age.' يوماً ولم يؤثر في الأرصدة بعد.',
                    'vouchers.show', ['voucher' => $v->id], $v->property_id, $v->unit_id, true, ['voucher_id' => $v->id, 'amount' => (float) $v->amount, 'age_days' => $age]);
            }
        });
    }

    /** V13-AI — the same problem type reported 3+ times for the same unit (or common parts) within 90 days. */
    private function recurringMaintenanceAlerts(): void
    {
        $rows = MaintenanceTicket::where('company_id', $this->company->id)->whereNotNull('category')->where('created_at', '>=', today()->subDays(89))
            ->selectRaw('property_id, unit_id, category, COUNT(*) AS n, MAX(id) AS last_id')->groupBy('property_id', 'unit_id', 'category')->having('n', '>=', 3)->limit(200)->get();
        foreach ($rows as $r) {
            $label = MaintenanceTicket::CATEGORIES[$r->category] ?? $r->category;
            $this->put('maintenance_recurring:'.$r->property_id.':'.($r->unit_id ?? 0).':'.$r->category, 'maintenance_recurring', $r->n >= 5 ? 'high' : 'warning',
                'عطل متكرر ('.$label.')', $r->n.' بلاغات «'.$label.'» '.($r->unit_id ? 'للوحدة نفسها' : 'للأجزاء المشتركة').' خلال 90 يوماً. مؤشر للمراجعة.',
                'maintenance.show', ['ticket' => $r->last_id], (int) $r->property_id, $r->unit_id ? (int) $r->unit_id : null, false, ['count' => (int) $r->n, 'category' => $r->category]);
        }
    }

    /**
     * V13-AI — data that does not add up. Read-only checks; nothing is corrected automatically.
     *  1) a payment with no ledger entry; 2) an invoice marked paid whose payments do not cover it, or unpaid although covered;
     *  3) a posted voucher without its ledger entry; 4) an approved lease with no payment schedule.
     */
    private function dataConsistencyAlerts(): void
    {
        $c = $this->company->id;
        $unlinked = \App\Models\Payment::where('company_id', $c)->whereDoesntHave('ledgerEntry')->count();
        if ($unlinked > 0) $this->put('data:payments_without_ledger', 'data_inconsistency', 'high', 'دفعات غير مرحّلة في الدفتر',
            $unlinked.' دفعة مسجلة دون قيد في الحركات المالية؛ أرصدة الصندوق/البنك قد لا تطابق التحصيل.', 'reports.index', [], null, null, true, ['count' => $unlinked]);

        $paid = DB::table('payments')->where('company_id', $c)->selectRaw('invoice_id, SUM(amount) AS paid')->groupBy('invoice_id');
        $mismatch = DB::table('invoices')->where('invoices.company_id', $c)->leftJoinSub($paid, 'p', 'p.invoice_id', '=', 'invoices.id')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('invoices.status', 'paid')->whereRaw('COALESCE(p.paid,0) + 0.0004 < invoices.amount'))
                ->orWhere(fn ($w) => $w->whereIn('invoices.status', ['unpaid', 'partially_paid'])->whereRaw('COALESCE(p.paid,0) >= invoices.amount - 0.0004')->where('invoices.amount', '>', 0)))
            ->limit(50)->pluck('invoices.id');
        foreach ($mismatch as $id) {
            $this->put('data:invoice_status:'.$id, 'data_inconsistency', 'warning', 'حالة مستحق لا تطابق الدفعات',
                'حالة المستحق #'.$id.' لا تتفق مع مجموع الدفعات المرحّلة عليه؛ راجع الدفعات والحالة.', 'invoices.show', ['invoice' => $id], null, null, true, ['invoice_id' => $id]);
        }

        if (\Illuminate\Support\Facades\Schema::hasTable('vouchers')) {
            $orphans = \App\Models\Voucher::where('company_id', $c)->where('status', 'posted')->whereNull('ledger_entry_id')->limit(50)->get(['id', 'number', 'property_id']);
            foreach ($orphans as $v) $this->put('data:voucher_without_ledger:'.$v->id, 'data_inconsistency', 'critical', 'سند مرحّل بلا قيد — '.$v->number,
                'السند بحالة مرحّل لكن لا يوجد قيد مالي مرتبط به.', 'vouchers.show', ['voucher' => $v->id], $v->property_id, null, true, ['voucher_id' => $v->id]);
        }

        $noSchedule = Lease::where('company_id', $c)->where('status', 'active')->whereDate('ends_on', '>=', today())->whereDoesntHave('installments')->whereDoesntHave('invoices')->with('unit:id,property_id')->limit(50)->get(['id', 'contract_number', 'unit_id']);
        foreach ($noSchedule as $l) $this->put('data:lease_without_schedule:'.$l->id, 'data_inconsistency', 'info', 'عقد ساري بلا جدول دفعات ولا مستحقات — '.$l->contract_number,
            'لا يمكن إصدار المستحقات تلقائياً لهذا العقد قبل توليد جدول الدفعات.', 'leases.show', ['lease' => $l->id], $l->unit?->property_id, $l->unit_id, false, ['lease_id' => $l->id],
            null, 'افتح العقد واضغط «توليد جدول الدفعات».');
    }
}
