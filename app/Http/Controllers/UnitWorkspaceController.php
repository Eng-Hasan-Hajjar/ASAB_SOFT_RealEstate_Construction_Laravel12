<?php

namespace App\Http\Controllers;

use App\Models\{FinancialAccount, Invoice, Lease, MaintenanceTicket, Payment, Property, Unit, Voucher};
use App\Services\{ArabicPdf, UnitRentStatement};
use App\Support\{PropertyAccess, PropertyScope, Workspace};
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Excel-like unit grid and unified unit workspace with six tabs. Reuses existing models and document routes. */
class UnitWorkspaceController extends CompanyBaseController
{
    private const VIEW_ROLES = ['company_admin', 'manager', 'agent', 'accountant', 'viewer'];
    private const FINANCE_ROLES = ['company_admin', 'manager', 'accountant'];
    private const STATEMENT_ROLES = ['company_admin', 'manager', 'accountant', 'agent'];
    public const GRID_ACTIVE = 'property-units.*|unit-workspace.*|unit-statements.*';

    public const TABS = [
        'overview' => 'نظرة عامة', 'lease' => 'العقد الحالي', 'statement' => 'كشف التحصيل الإيجاري',
        'payments' => 'سجل المدفوعات', 'maintenance' => 'الصيانة', 'documents' => 'المستندات',
    ];

    private function guard(array $roles = self::VIEW_ROLES): void
    {
        abort_unless(in_array($this->role(), $roles, true), 403, 'لا تملك صلاحية الوصول إلى هذا القسم.');
    }

    public static function naturalSort(iterable $units): \Illuminate\Support\Collection
    {
        return collect($units)->sort(function ($a, $b) {
            $cmp = strnatcmp((string) $a->code, (string) $b->code);
            return $cmp !== 0 ? $cmp : ((int) $a->id <=> (int) $b->id);
        })->values();
    }

    private function unitScopedQuery(int $c)
    {
        $q = Unit::where('company_id', $c)->with('property');
        PropertyAccess::scopeByPropertyId($q, auth()->user());
        return $q;
    }

    public function grid(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $f = $request->validate([
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'occupancy' => ['nullable', Rule::in(['occupied', 'available', 'vacant', 'maintenance', 'inactive'])],
            'q' => ['nullable', 'string', 'max:100'],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $q = $this->unitScopedQuery($c)->withOccupancy();
        if (!empty($f['property_id'])) { $this->assertPropertyVisible((int) $f['property_id']); $q->where('property_id', (int) $f['property_id']); }
        if (!empty($f['occupancy'])) {
            $occ = $f['occupancy'] === 'vacant' ? 'available' : $f['occupancy'];
            $q->occupancy($occ);
        }
        if (!empty($f['q'])) {
            $like = QuickReceiptController::likePattern($f['q']);
            $q->where(fn ($w) => $w->where('code', 'like', $like)->orWhereHas('leases', fn ($l) => $l->whereHas('contact', fn ($ct) => $ct->where('name', 'like', $like))));
        }
        if (!empty($f['from']) || !empty($f['to'])) {
            $from = $f['from'] ?? '1900-01-01'; $to = $f['to'] ?? '9999-12-31';
            $q->whereHas('leases', fn ($l) => $l->where('starts_on', '<=', $to)->where('ends_on', '>=', $from));
        }
        $sorted = self::naturalSort($q->get());
        $summary = ['total' => $sorted->count(), 'occupied' => $sorted->filter(fn ($u) => $u->occupancy_status === 'occupied')->count(),
            'available' => $sorted->filter(fn ($u) => $u->occupancy_status === 'available')->count()];

        if ($request->query('export') === 'csv') return $this->gridCsv($sorted);

        $page = LengthAwarePaginator::resolveCurrentPage();
        $perPage = 30;
        $paginator = new LengthAwarePaginator($sorted->forPage($page, $perPage)->values(), $sorted->count(), $perPage, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(), 'query' => $request->query(),
        ]);
        $currentLeases = \App\Models\Lease::where('company_id', $c)->whereIn('unit_id', $paginator->pluck('id')->all() ?: [0])
            ->current()->with('contact:id,name')->get()->groupBy('unit_id');
        $properties = PropertyScope::properties($c);
        return view('unit-workspace.grid', compact('paginator', 'properties', 'f', 'summary', 'currentLeases'));
    }

    private function gridCsv($sorted)
    {
        $user = auth()->user();
        return response()->streamDownload(function () use ($sorted, $user) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['رمز الوحدة', 'المبنى / العقار', 'الطابق', 'النوع', 'حالة الإشغال', 'الإيجار الشهري']);
            foreach ($sorted as $u) {
                $price = PropertyAccess::priceLabel($user, (int) $u->property_id, 'rent', $u->monthly_rent, Workspace::company());
                fputcsv($f, [$u->code, $u->property?->name, $u->floor_label, $u->type, Unit::statusLabels()[$u->occupancy_status] ?? $u->occupancy_status, $price]);
            }
            fclose($f);
        }, 'units-grid.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function unit(Request $request, int $unit)
    {
        $this->guard();
        $c = $this->companyId();
        $f = $request->validate([
            'tab' => ['nullable', Rule::in(array_keys(self::TABS))],
            'lease_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in(array_keys(UnitRentStatement::STATUS_LABELS))],
        ]);
        $u = $this->unitScopedQuery($c)->with('property')->findOrFail($unit);
        $tab = $f['tab'] ?? 'overview';
        if ($tab === 'statement') $this->guard(self::STATEMENT_ROLES);

        $unitNav = self::naturalSort(PropertyScope::units($c));
        $data = ['unit' => $u, 'tab' => $tab, 'tabs' => self::TABS, 'f' => $f, 'properties' => PropertyScope::properties($c), 'unitNav' => $unitNav];

        if ($tab === 'overview') {
            $data['stats'] = [
                'leases' => $u->leases()->where('company_id', $c)->count(),
                'open_tickets' => MaintenanceTicket::where('company_id', $c)->where('unit_id', $u->id)->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->count(),
                'meters' => $u->meters()->count(),
            ];
            $data['currentLease'] = $u->leases()->where('company_id', $c)->current()->with('contact')->first();
        } elseif ($tab === 'lease') {
            $data['leases'] = $u->leases()->where('company_id', $c)->with(['contact', 'contractSnapshot'])->orderByDesc('starts_on')->orderByDesc('id')->limit(30)->get();
            $data['currentLeaseIds'] = $u->leases()->where('company_id', $c)->current()->pluck('id')->all();
        } elseif ($tab === 'statement') {
            if (!empty($f['lease_id'])) {
                abort_unless(\App\Models\Lease::where('company_id', $c)->where('unit_id', $u->id)->whereKey((int) $f['lease_id'])->exists(), 404);
            }
            $st = UnitRentStatement::forUnit($c, $u->id, $f);
            $grouped = [];
            foreach ($st['rows'] as $r) $grouped[$r['lease_id']]['rows'][] = $r;
            foreach ($grouped as $lid => &$grp) $grp['lease'] = $st['leases']->firstWhere('id', $lid);
            unset($grp);
            $st['grouped'] = array_values($grouped);

            if ($request->query('export') === 'csv') return $this->statementCsv($st, $u);
            if ($request->query('export') === 'pdf') {
                $html = view('unit-workspace.statement-pdf', ['st' => $st, 'unit' => $u, 'company' => $st['company']])->render();
                return ArabicPdf::download($html, 'statement-'.$u->code.'.pdf', 'كشف التحصيل — وحدة '.$u->code);
            }
            $data['st'] = $st;
        } elseif ($tab === 'payments') {
            $leaseIds = $u->leases()->where('company_id', $c)->pluck('id')->all();
            $pq = Payment::where('company_id', $c)->whereHas('invoice', fn ($iq) => $iq->whereIn('lease_id', $leaseIds ?: [0]))
                ->with(['invoice:id,number,due_on,amount,period_start,period_end', 'quickReceipt:id,number,external_ref,voided_at', 'ledgerEntry:id,voucher_number', 'reversal:id,reverses_payment_id'])
                ->orderByDesc('paid_on')->orderByDesc('id');
            if (!empty($f['from'])) $pq->whereDate('paid_on', '>=', $f['from']);
            if (!empty($f['to'])) $pq->whereDate('paid_on', '<=', $f['to']);
            $netTotal = round((float) (clone $pq)->sum('amount'), 3);
            $data['payments'] = $pq->paginate(30)->withQueryString();
            $data['paymentsNet'] = $netTotal;
        } elseif ($tab === 'maintenance') {
            $tickets = MaintenanceTicket::where('company_id', $c)->where('unit_id', $u->id)
                ->with(['worker:id,name', 'vouchers' => fn ($vq) => $vq->where('voucher_type', 'disbursement')])
                ->orderByDesc('id')->limit(60)->get();
            foreach ($tickets as $t) {
                $t->setAttribute('posted_disbursement_total', round((float) $t->vouchers->where('status', 'posted')->sum('amount'), 3));
            }
            $data['tickets'] = $tickets;
        } elseif ($tab === 'documents') {
            $data['invoices'] = Invoice::where('company_id', $c)->whereHas('lease', fn ($lq) => $lq->where('unit_id', $u->id))->orderByDesc('id')->limit(30)->get();
            $data['vouchers'] = Voucher::where('company_id', $c)->where('unit_id', $u->id)->orderByDesc('voucher_date')->orderByDesc('id')->limit(30)->get();
        }
        return view('unit-workspace.show', $data);
    }

    private function statementCsv(array $st, Unit $u)
    {
        return response()->streamDownload(function () use ($st, $u) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['المبنى', 'الوحدة', 'العقد', 'المستأجر', 'الفترة من', 'الفترة إلى', 'تاريخ الاستحقاق', 'المبلغ المستحق', 'المسدد المخصص', 'المتبقي', 'تاريخ (أو تواريخ) الدفع الفعلي', 'أرقام السندات', 'المراجع الخارجية', 'الحالة']);
            foreach ($st['rows'] as $r) {
                $active = array_values(array_filter($r['receipts'], fn ($x) => !$x['voided']));
                fputcsv($f, [$u->property?->name, $u->code, $r['contract_number'], $r['tenant_name'], $r['from'], $r['to'], $r['due_on'],
                    $r['due'], $r['paid'], $r['remaining'], implode('، ', $r['payment_dates']),
                    implode('، ', array_column($r['receipts'], 'number')), implode('، ', array_filter(array_column($r['receipts'], 'external_ref'))) ?: '—',
                    UnitRentStatement::STATUS_LABELS[$r['status']] ?? $r['status']]);
            }
            fputcsv($f, ['الإجمالي', '', '', '', '', '', '', $st['totals']['due'], $st['totals']['paid'], $st['totals']['remaining'], '', '', '', '']);
            fputcsv($f, ['سندات/دفعات مقبوضة غير مخصصة على دفعات الجدول (تُعرض منفصلة ولا تُضاف للمجموع أعلاه)', '', '', '', '', '', '', $st['unallocated_total']]);
            foreach ($st['unallocated'] as $v) fputcsv($f, ['سند مباشر', $v->kindLabel(), $v->number, $v->external_ref, '', '', $v->voucher_date?->format('Y-m-d'), '', $v->amount, '', '', '', '', $v->description]);
            fclose($f);
        }, 'rent-statement-'.$u->code.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
