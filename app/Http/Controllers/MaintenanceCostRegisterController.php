<?php

namespace App\Http\Controllers;

use App\Models\{MaintenanceCostLine, MaintenanceTicket, Property, Unit, Voucher, Worker};
use App\Services\Audit;
use App\Support\{PropertyAccess, PropertyScope};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Spreadsheet-like operational maintenance cost register. Never creates vouchers or ledger postings. */
class MaintenanceCostRegisterController extends CompanyBaseController
{
    private const VIEW = ['company_admin', 'manager', 'agent', 'accountant'];
    private const WRITE = ['company_admin', 'manager', 'agent'];

    private function guard(array $roles = self::VIEW): void
    {
        abort_unless(in_array($this->role(), $roles, true), 403, 'سجل تكلفة الصيانة متاح لموظفي التشغيل المخولين فقط.');
    }

    private function filteredLines(int $c, array $f)
    {
        $q = MaintenanceCostLine::where('company_id', $c)->with([
            'ticket:id,company_id,property_id,unit_id,reference,title,status,scheduled_on', 'property:id,name', 'unit:id,code',
            'worker:id,name', 'voucher:id,number,external_ref,status', 'ticket.vouchers' => fn ($vq) => $vq->where('voucher_type', 'disbursement'),
        ]);
        PropertyAccess::scopeByPropertyId($q, auth()->user());
        if (!empty($f['property_id'])) { $this->assertPropertyVisible((int) $f['property_id']); $q->where('property_id', (int) $f['property_id']); }
        if (!empty($f['unit_id'])) $q->where('unit_id', (int) $f['unit_id']);
        if (($f['scope'] ?? '') === 'common') $q->whereNull('unit_id');
        elseif (($f['scope'] ?? '') === 'unit') $q->whereNotNull('unit_id');
        if (!empty($f['from'])) $q->whereDate('work_date', '>=', $f['from']);
        if (!empty($f['to'])) $q->whereDate('work_date', '<=', $f['to']);
        if (!empty($f['status'])) $q->whereHas('ticket', fn ($t) => $t->where('status', $f['status']));
        if (!empty($f['worker_id'])) $q->where('worker_id', (int) $f['worker_id']);
        if (!empty($f['q'])) $q->where('description', 'like', QuickReceiptController::likePattern($f['q']));
        return $q;
    }

    public function index(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $f = $request->validate([
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'scope' => ['nullable', Rule::in(['all', 'common', 'unit'])], 'status' => ['nullable', Rule::in(array_keys(MaintenanceTicket::statusLabels()))],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)], 'q' => ['nullable', 'string', 'max:100'],
        ]);
        if (!empty($f['unit_id'])) {
            $u = Unit::where('company_id', $c)->findOrFail((int) $f['unit_id']);
            $this->assertPropertyVisible((int) $u->property_id);
            if (!empty($f['property_id']) && (int) $u->property_id !== (int) $f['property_id']) {
                throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع العقار المحدد.']);
            }
        }

        $base = $this->filteredLines($c, $f);
        if ($request->query('export') === 'csv') return $this->exportCsv((clone $base)->orderBy('work_date')->orderBy('id')->limit(5000)->get());

        $sums = (clone $base)->reorder()->selectRaw('COALESCE(SUM(material_cost),0) m, COALESCE(SUM(labor_cost),0) l, COALESCE(SUM(total_cost),0) t')->first();
        $totals = ['material' => round((float) ($sums->m ?? 0), 3), 'labor' => round((float) ($sums->l ?? 0), 3), 'total' => round((float) ($sums->t ?? 0), 3)];

        $lines = (clone $base)->orderByDesc('work_date')->orderByDesc('id')->paginate(40)->withQueryString();
        $tids = $lines->getCollection()->pluck('maintenance_ticket_id')->unique()->all();
        $ticketLineTotals = MaintenanceCostLine::where('company_id', $c)->whereIn('maintenance_ticket_id', $tids ?: [0])
            ->selectRaw('maintenance_ticket_id, SUM(total_cost) as lt')->groupBy('maintenance_ticket_id')->pluck('lt', 'maintenance_ticket_id');
        foreach ($lines->getCollection() as $line) {
            $posted = round((float) ($line->ticket?->vouchers?->where('status', 'posted')->sum('amount') ?? 0), 3);
            $lineTotal = round((float) ($ticketLineTotals[$line->maintenance_ticket_id] ?? 0), 3);
            $payState = $posted <= 0.0004 ? 'غير مسدد محاسبياً' : ($posted + 0.0004 >= $lineTotal ? 'مسدد بسند صرف' : 'مسدد جزئياً بسند صرف');
            $line->setAttribute('payment_state_label', $payState);
            $line->setAttribute('posted_voucher_total', $posted);
        }

        $postedDisbursements = round((float) Voucher::where('company_id', $c)->where('voucher_type', 'disbursement')->where('status', 'posted')
            ->when(!empty($f['property_id']), fn ($q) => $q->where('property_id', (int) $f['property_id']))
            ->when(!empty($f['unit_id']), fn ($q) => $q->where('unit_id', (int) $f['unit_id']))
            ->when(!empty($f['from']), fn ($q) => $q->whereDate('voucher_date', '>=', $f['from']))
            ->when(!empty($f['to']), fn ($q) => $q->whereDate('voucher_date', '<=', $f['to']))->sum('amount'), 3);

        $properties = PropertyScope::properties($c);
        $units = PropertyScope::units($c)->sort(fn ($a, $b) => strnatcmp($a->code, $b->code))->values();
        $workers = Worker::where('company_id', $c)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'job_role']);
        $tickets = MaintenanceTicket::where('company_id', $c)
            ->where(fn ($t) => $t->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->orWhere('created_at', '>=', now()->subYear()))
            ->with(['unit:id,code,property_id', 'worker:id,name'])->orderByDesc('id')->limit(300)->get();
        $tickets = $tickets->filter(fn ($t) => PropertyAccess::canViewProperty(auth()->user(), (int) $t->property_id))->values();
        $expenseVouchers = Voucher::where('company_id', $c)->where('voucher_type', 'disbursement')->where('status', 'posted')->orderByDesc('id')->limit(150)->get(['id', 'number', 'external_ref']);

        return view('maintenance-costs.index', compact('lines', 'totals', 'postedDisbursements', 'f', 'properties', 'units', 'workers', 'tickets', 'expenseVouchers'));
    }

    public function store(Request $request)
    {
        $this->guard(self::WRITE);
        $c = $this->companyId();
        $data = $request->validate([
            'maintenance_ticket_id' => ['required', 'integer', Rule::exists('maintenance_tickets', 'id')->where('company_id', $c)],
            'work_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:500'],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'is_common' => ['nullable', 'boolean'],
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)],
            'voucher_id' => ['nullable', 'integer', Rule::exists('vouchers', 'id')->where('company_id', $c)->where('voucher_type', 'disbursement')],
            'material_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'labor_cost' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'quantity' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);

        $ticket = MaintenanceTicket::where('company_id', $c)->findOrFail((int) $data['maintenance_ticket_id']);
        $this->assertPropertyVisible((int) $ticket->property_id);
        if (!empty($data['unit_id'])) {
            $u = Unit::where('company_id', $c)->findOrFail((int) $data['unit_id']);
            $this->assertPropertyVisible((int) $u->property_id);
            if ((int) $u->property_id !== (int) $ticket->property_id) throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع عقار طلب الصيانة.']);
        }
        if (!empty($data['voucher_id'])) {
            $v = Voucher::where('company_id', $c)->findOrFail((int) $data['voucher_id']);
            if ($v->property_id !== null && (int) $v->property_id !== (int) $ticket->property_id) {
                throw ValidationException::withMessages(['voucher_id' => 'سند الصرف لا يتبع نفس العقار.']);
            }
        }

        $mat = round((float) ($data['material_cost'] ?? 0), 3);
        if ($mat <= 0.0 && isset($data['quantity'], $data['unit_price']) && $data['quantity'] !== '' && $data['unit_price'] !== '') {
            $mat = round((float) $data['quantity'] * (float) $data['unit_price'], 3);
        }
        $lab = round((float) ($data['labor_cost'] ?? 0), 3);
        $total = round($mat + $lab, 3);

        $unitId = $request->boolean('is_common') ? null : (($data['unit_id'] ?? null) !== null ? (int) $data['unit_id'] : $ticket->unit_id);
        $line = DB::transaction(function () use ($c, $ticket, $data, $mat, $lab, $total, $unitId) {
            // Locks ticket for consistency; creates ONLY an operational cost line (no Voucher, no LedgerEntry, no balance change).
            MaintenanceTicket::where('company_id', $c)->lockForUpdate()->findOrFail($ticket->id);
            return MaintenanceCostLine::create([
                'company_id' => $c, 'maintenance_ticket_id' => $ticket->id, 'property_id' => $ticket->property_id,
                'unit_id' => $unitId, 'work_date' => $data['work_date'], 'description' => $data['description'],
                'worker_id' => $data['worker_id'] ?? null, 'voucher_id' => $data['voucher_id'] ?? null,
                'material_cost' => $mat, 'labor_cost' => $lab, 'quantity' => $data['quantity'] ?? null,
                'unit_price' => $data['unit_price'] ?? null, 'total_cost' => $total, 'created_by' => auth()->id(),
            ]);
        });
        Audit::record('created', 'maintenance_cost_lines', $line->id, 'إضافة بند سجل تكلفة صيانة ('.$line->description.') دون ترحيل مالي');
        return redirect()->route('maintenance-costs.index', array_filter(['property_id' => $line->property_id, 'unit_id' => $line->unit_id]))
            ->with('success', 'تم حفظ بند التكلفة في سجل الصيانة. لم يُنشأ سند صرف أو قيد مالي تلقائياً.');
    }

    private function exportCsv($lines)
    {
        return response()->streamDownload(function () use ($lines) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['تاريخ الصيانة', 'المبنى', 'الوحدة / نطاق', 'البيان / العمل', 'الفني / العامل', 'تكلفة المواد', 'تكلفة الأجور', 'الكمية', 'سعر الوحدة', 'الإجمالي', 'حالة العمل', 'مرجع سند الصرف', 'المرجع الخارجي للسند']);
            foreach ($lines as $l) {
                $v = $l->voucher;
                fputcsv($f, [$l->work_date?->format('Y-m-d'), $l->property?->name, $l->unit?->code ?: 'أجزاء مشتركة / عام', $l->description,
                    $l->worker?->name, $l->material_cost, $l->labor_cost, $l->quantity, $l->unit_price, $l->total_cost,
                    MaintenanceTicket::statusLabels()[$l->ticket?->status] ?? $l->ticket?->status, $v?->number, $v?->external_ref]);
            }
            fclose($f);
        }, 'maintenance-costs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
