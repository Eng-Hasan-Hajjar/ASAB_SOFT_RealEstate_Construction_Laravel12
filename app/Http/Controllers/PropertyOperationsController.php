<?php
namespace App\Http\Controllers;

use App\Models\{LedgerEntry, MaintenanceTicket, Property, Unit, Voucher, WorkerAssignment, WorkerTask};
use App\Support\{FinanceClassification, PropertyAccess};
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V13 — one operations file per property / unit: maintenance, vouchers, operating costs, guards,
 * tasks — for one selectable period. Money comes ONLY from the ledger (each voucher owns one ledger
 * entry), so a voucher linked to a ticket and a unit is still counted once. Meter consumption
 * estimates are shown apart and never added to paid expenses.
 */
class PropertyOperationsController extends CompanyBaseController
{
    public const PERIODS = ['30d' => '30 يوماً', '60d' => '60 يوماً', '90d' => '90 يوماً', 'month' => 'الشهر الحالي', 'two_months' => 'شهران', 'year' => 'السنة الحالية', '12m' => 'آخر 12 شهراً', 'custom' => 'مدى مخصص'];

    public static function period(array $f): array
    {
        $today = CarbonImmutable::today();
        return match ($f['period'] ?? 'month') {
            '30d' => [$today->subDays(29), $today], '60d' => [$today->subDays(59), $today], '90d' => [$today->subDays(89), $today],
            'two_months' => [$today->subMonthNoOverflow()->startOfMonth(), $today], 'year' => [$today->startOfYear(), $today],
            '12m' => [$today->subMonthsNoOverflow(12)->addDay(), $today],
            'custom' => [CarbonImmutable::parse($f['from'] ?? $today->startOfMonth()), CarbonImmutable::parse($f['to'] ?? $today)],
            default => [$today->startOfMonth(), $today],
        };
    }

    private function filters(Request $request): array
    {
        return $request->validate(['period' => ['nullable', Rule::in(array_keys(self::PERIODS))], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
    }

    public function property(Request $request, int $property)
    {
        $c = $this->companyId();
        $f = $this->filters($request);
        $q = Property::where('company_id', $c);
        PropertyAccess::scopeProperties($q, auth()->user());
        $record = $q->with(['units' => fn ($u) => $u->withOccupancy()->orderBy('code'), 'owner'])->findOrFail($property);
        return view('operations.show', $this->build($c, $record, null, $f));
    }

    public function unit(Request $request, int $unit)
    {
        $c = $this->companyId();
        $f = $this->filters($request);
        $q = Unit::where('company_id', $c)->withOccupancy();
        PropertyAccess::scopeByPropertyId($q, auth()->user());
        $u = $q->with('property')->findOrFail($unit);
        return view('operations.show', $this->build($c, $u->property, $u, $f));
    }

    private function build(int $c, Property $property, ?Unit $unit, array $f): array
    {
        [$from, $to] = self::period($f);
        $fromS = $from->toDateString(); $toS = $to->toDateString();
        $finance = in_array($this->role(), ['company_admin', 'manager', 'accountant'], true);
        $loc = fn ($q) => $unit ? $q->where('unit_id', $unit->id) : $q->where('property_id', $property->id);

        // Maintenance
        $tickets = $loc(MaintenanceTicket::where('company_id', $c))->with(['unit:id,code', 'worker:id,name', 'responsibleWorker:id,name', 'assignee:id,name'])
            ->where(fn ($w) => $w->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->orWhereBetween('created_at', [$fromS.' 00:00:00', $toS.' 23:59:59'])->orWhereBetween('closed_at', [$fromS.' 00:00:00', $toS.' 23:59:59']))
            ->orderByRaw("case when status in ('open','under_review','assigned','in_progress','waiting') then 0 else 1 end")->orderByDesc('id')->limit(100)->get();
        $closed = $loc(MaintenanceTicket::where('company_id', $c))->whereNotNull('closed_at')->whereBetween('closed_at', [$fromS.' 00:00:00', $toS.' 23:59:59'])->get(['created_at', 'closed_at', 'category']);
        $avgClose = $closed->isNotEmpty() ? round($closed->avg(fn ($t) => $t->created_at->diffInHours($t->closed_at) / 24), 1) : null;
        $recurring = $loc(MaintenanceTicket::where('company_id', $c))->whereNotNull('category')->where('created_at', '>=', $to->subDays(179)->toDateString())
            ->selectRaw('category, count(*) c')->groupBy('category')->having('c', '>=', 3)->pluck('c', 'category');

        // Money: ledger only (single source). Transfers excluded.
        $money = null;
        if ($finance) {
            $ledger = $loc(LedgerEntry::where('company_id', $c))->whereBetween('posted_on', [$fromS, $toS]);
            [$pf, $pt] = [$from->subDays($from->diffInDays($to) + 1), $from->subDay()];
            $prev = $loc(LedgerEntry::where('company_id', $c))->whereBetween('posted_on', [$pf->toDateString(), $pt->toDateString()]);
            $byCategory = (clone $ledger)->whereNull('transfer_group')->selectRaw('category, direction, SUM(amount) total, COUNT(*) n')->groupBy('category', 'direction')->get();
            $money = [
                'totals' => FinanceClassification::totals($ledger), 'previous' => FinanceClassification::totals($prev),
                'previous_from' => $pf->toDateString(), 'previous_to' => $pt->toDateString(),
                'by_category' => $byCategory,
                'common' => $unit ? null : FinanceClassification::totals((clone $ledger)->whereNull('unit_id')),
                'vouchers' => $loc(Voucher::where('company_id', $c))->whereBetween('voucher_date', [$fromS, $toS])->with('unit:id,code')->orderByDesc('voucher_date')->orderByDesc('id')->limit(60)->get(),
                'property_totals' => $unit ? FinanceClassification::totals(LedgerEntry::where('company_id', $c)->where('property_id', $property->id)->whereBetween('posted_on', [$fromS, $toS])) : null,
            ];
        }

        // Meters: consumption estimate (never an expense).
        $meters = $loc(\App\Models\Meter::where('company_id', $c))->where('status', 'active')->get();
        $consumption = app(\App\Services\MeterConsumption::class);
        $meterRows = $meters->map(function ($m) use ($consumption, $fromS, $toS) {
            $s = $consumption->periodConsumption($m, $fromS, $toS);
            return ['meter' => $m, 'summary' => $s];
        });

        $guards = WorkerAssignment::where('company_id', $c)->where('property_id', $property->id)->with('worker:id,name,phone,whatsapp,job_role,status', 'unit:id,code')
            ->orderByRaw('case when ends_on is null then 0 else 1 end')->orderByDesc('starts_on')->limit(30)->get();
        $tasks = $loc(WorkerTask::where('company_id', $c))->with('worker:id,name')->where(fn ($w) => $w->whereIn('status', ['pending', 'in_progress'])->orWhereBetween('due_on', [$fromS, $toS]))->orderBy('due_on')->limit(50)->get();
        $leases = $unit ? $unit->leases()->where('company_id', $c)->with('contact:id,name')->orderByDesc('starts_on')->limit(15)->get() : collect();

        return ['property' => $property, 'unit' => $unit, 'f' => $f + ['period' => $f['period'] ?? 'month'], 'from' => $fromS, 'to' => $toS, 'finance' => $finance,
            'tickets' => $tickets, 'avgClose' => $avgClose, 'closedCount' => $closed->count(), 'recurring' => $recurring,
            'money' => $money, 'meterRows' => $meterRows, 'guards' => $guards, 'tasks' => $tasks, 'leases' => $leases];
    }
}
