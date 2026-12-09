<?php

namespace App\Services;

use App\Models\{Company, Invoice, Lease, MaintenanceTicket, OperationalAlert};
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Idempotent in-platform alert projection. It never sends messages or changes business records. */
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
        $query = OperationalAlert::where('company_id', $company->id)->where('status', 'active');
        if ($this->seen) $query->whereNotIn('alert_key', $this->seen);
        $query->update(['status' => 'resolved', 'resolved_at' => now(), 'updated_at' => now()]);
        return OperationalAlert::where('company_id', $company->id)->where('status', 'active')->count();
    }

    private function put(string $key, string $type, string $severity, string $title, string $reason, string $route, array $params = [], ?int $propertyId = null, ?int $unitId = null, bool $financial = false, array $payload = []): void
    {
        $this->seen[] = $key;
        $alert = OperationalAlert::firstOrNew(['company_id' => $this->company->id, 'alert_key' => $key]);
        if (!$alert->exists) $alert->detected_at = now();
        $alert->fill([
            'type' => $type, 'severity' => $severity, 'title' => $title, 'reason' => $reason,
            'route_name' => $route, 'route_params' => $params, 'property_id' => $propertyId, 'unit_id' => $unitId,
            'financial' => $financial, 'status' => 'active', 'resolved_at' => null, 'payload' => $payload,
        ])->save();
    }

    private function invoiceAlerts(): void
    {
        Invoice::where('company_id', $this->company->id)->whereIn('status', ['unpaid', 'partially_paid'])
            ->whereDate('due_on', '<', today())->with('lease.unit')->chunkById(200, function ($invoices) {
                foreach ($invoices as $invoice) {
                    $unit = $invoice->lease?->unit;
                    $balance = max(0, (float) $invoice->amount - (float) $invoice->payments()->sum('amount'));
                    if ($balance <= 0) continue;
                    $this->put('invoice_overdue:'.$invoice->id.':'.$invoice->due_on, 'invoice_overdue', 'critical',
                        'فاتورة متأخرة '.$invoice->number,
                        'استحقت في '.$invoice->due_on.' والرصيد المتبقي '.$this->company->money($balance).'. راجع الدفعات قبل المتابعة.',
                        'invoices.show', ['invoice' => $invoice->id], $unit?->property_id, $unit?->id, true,
                        ['invoice_id' => $invoice->id, 'balance' => $balance]);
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
                    $this->put(($expired ? 'lease_expired:' : 'lease_expiring:').$lease->id.':'.$lease->ends_on,
                        $expired ? 'lease_expired' : 'lease_expiring', $expired ? 'critical' : 'warning',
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
                    $this->put('maintenance:'.($overdue ? 'overdue:' : 'urgent:').$ticket->id,
                        $overdue ? 'maintenance_overdue' : 'maintenance_urgent', $overdue ? 'critical' : 'warning',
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
            $this->put('expense_spike:'.($propertyId ?? 0).':'.$from->format('Y-m'), 'expense_spike', 'warning',
                'زيادة مصروفات تحتاج مراجعة',
                'مصروف الشهر الحالي حتى اليوم '.$this->company->money($amount).' مقابل '.$this->company->money($base).' في الفترة السابقة المتساوية ('.$previousFrom->toDateString().' — '.$previousTo->toDateString().')؛ الزيادة '.number_format($change, 1).'% وتجاوزت عتبة '.number_format($percent, 1).'%.',
                'finance.index', array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'direction' => 'out', 'property_id' => $propertyId]),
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
                        $this->put('deposit_settlement:'.$d->id, 'deposit_settlement', 'info', 'تأمين يحتاج تسوية — '.$d->number,
                            'العقد '.($d->lease?->contract_number ?? '').' انتهى في '.$d->lease?->ends_on.' ولا يزال '.$this->company->money($held).' محفوظاً. الرد أو الخصم يحتاج مستنداً وقراراً معتمداً.',
                            'deposits.show', ['deposit' => $d->id], $d->property_id, $d->unit_id, true, ['held' => $held]);
                    }
                });
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('worker_tasks')) {
            \App\Models\WorkerTask::where('company_id', $c)->whereIn('status', ['pending', 'in_progress'])->whereNotNull('due_on')->whereDate('due_on', '<', today())
                ->with('worker:id,name')->chunkById(200, function ($rows) {
                    foreach ($rows as $t) {
                        $this->put('worker_task_overdue:'.$t->id, 'worker_task_overdue', 'warning', 'مهمة متأخرة — '.$t->title,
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
                'dashboard', [], null, null, false, ['state' => $state['state']]);
        }
    }
}
