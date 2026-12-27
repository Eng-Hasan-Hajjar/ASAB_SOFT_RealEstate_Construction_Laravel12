<?php
namespace App\Http\Controllers;

use App\Models\{BrokerageCommission, Contact, FinancialAccount, Lease, MaintenanceTicket, Property, SecurityDeposit, Unit, Voucher, Worker};
use App\Services\{Audit, VoucherPoster};
use App\Support\{PaymentMethods, PropertyScope, VoucherKinds, Workspace};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V13 — direct receipt vouchers (no invoice / no lease required) and disbursement vouchers.
 * Finance roles only; property-scoped staff only see and create vouchers of their granted properties.
 */
class VoucherController extends CompanyBaseController
{
    private const FINANCE = ['company_admin', 'manager', 'accountant'];
    private const MANAGERS = ['company_admin', 'manager'];

    private function guard(): void
    {
        abort_unless(in_array($this->role(), self::FINANCE, true), 403, 'السندات متاحة للمحاسب والإدارة فقط.');
    }

    private function scoped(): Builder
    {
        $q = Voucher::where('company_id', $this->companyId());
        if (($ids = $this->restrictedPropertyIds()) !== null) $q->whereIn('property_id', $ids);
        return $q;
    }

    /** Shared filter set — analytics cards link here with the same parameters (V12 drill-down rule). */
    public static function filterRules(int $c): array
    {
        return [
            'type' => ['nullable', Rule::in(['receipt', 'disbursement'])],
            'kind' => ['nullable', 'string', 'max:60'],
            'treatment' => ['nullable', Rule::in(['revenue', 'liability_deposit', 'owner_trust', 'liability_advance', 'expense', 'deposit_settlement', 'owner_payout', 'refund'])],
            'status' => ['nullable', Rule::in(array_keys(Voucher::STATUS_LABELS))],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'scope' => ['nullable', Rule::in(['general', 'property_common', 'unit'])],
            'maintenance_ticket_id' => ['nullable', 'integer', Rule::exists('maintenance_tickets', 'id')->where('company_id', $c)],
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('company_id', $c)],
            'lease_id' => ['nullable', 'integer', Rule::exists('leases', 'id')->where('company_id', $c)],
            'q' => ['nullable', 'string', 'max:100'],
            'min' => ['nullable', 'numeric', 'min:0'], 'max' => ['nullable', 'numeric', 'min:0'],
            'method' => ['nullable', 'string', 'max:30'],
        ];
    }

    public static function applyFilters(Builder $q, array $f): Builder
    {
        foreach (['kind', 'treatment', 'status', 'property_id', 'unit_id', 'maintenance_ticket_id', 'worker_id', 'contact_id', 'lease_id', 'method'] as $k) {
            if (!empty($f[$k])) $q->where($k, $f[$k]);
        }
        if (!empty($f['type'])) $q->where('voucher_type', $f['type']);
        if (!empty($f['from'])) $q->whereDate('voucher_date', '>=', $f['from']);
        if (!empty($f['to'])) $q->whereDate('voucher_date', '<=', $f['to']);
        if (isset($f['min']) && $f['min'] !== null && $f['min'] !== '') $q->where('amount', '>=', $f['min']);
        if (isset($f['max']) && $f['max'] !== null && $f['max'] !== '') $q->where('amount', '<=', $f['max']);
        match ($f['scope'] ?? null) {
            'general' => $q->whereNull('property_id'),
            'property_common' => $q->whereNotNull('property_id')->whereNull('unit_id'),
            'unit' => $q->whereNotNull('unit_id'),
            default => null,
        };
        if (!empty($f['q'])) {
            $like = QuickReceiptController::likePattern($f['q']);
            $q->where(fn ($w) => $w->where('number', 'like', $like)->orWhere('party_name', 'like', $like)->orWhere('party_phone', 'like', $like)
                ->orWhere('reference', 'like', $like)->orWhere('external_ref', 'like', $like)->orWhere('description', 'like', $like));
        }
        return $q;
    }

    public function index(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $f = $request->validate(self::filterRules($c));
        if (!empty($f['property_id'])) $this->assertPropertyVisible((int) $f['property_id']);
        $q = self::applyFilters($this->scoped(), $f);
        $posted = (clone $q)->where('status', 'posted');
        $totals = [
            'receipts' => (float) (clone $posted)->where('voucher_type', 'receipt')->sum('amount'),
            'disbursements' => (float) (clone $posted)->where('voucher_type', 'disbursement')->sum('amount'),
            'pending' => (clone $q)->where('status', 'pending_approval')->count(),
        ];
        $vouchers = $q->with(['property:id,name', 'unit:id,code', 'account:id,name', 'creator:id,name'])
            ->orderByDesc('voucher_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $properties = PropertyScope::properties($c);
        return view('vouchers.index', compact('vouchers', 'f', 'totals', 'properties'));
    }

    public function create(Request $request, string $type)
    {
        $this->guard();
        abort_unless(in_array($type, ['receipt', 'disbursement'], true), 404);
        $c = $this->companyId();
        $prefill = $request->validate([
            'kind' => ['nullable', 'string', 'max:60'],
            'property_id' => ['nullable', 'integer'], 'unit_id' => ['nullable', 'integer'], 'lease_id' => ['nullable', 'integer'],
            'maintenance_ticket_id' => ['nullable', 'integer'], 'brokerage_commission_id' => ['nullable', 'integer'],
            'security_deposit_id' => ['nullable', 'integer'], 'contact_id' => ['nullable', 'integer'], 'worker_id' => ['nullable', 'integer'],
        ]);
        $prefill = $this->hydratePrefill($c, $prefill);
        $kinds = VoucherKinds::all($type, $c);
        $accounts = FinancialAccount::where('company_id', $c)->where('is_active', true)->orderBy('type')->orderBy('name')->get();
        $methods = PaymentMethods::labels($c);
        $properties = PropertyScope::properties($c);
        $units = PropertyScope::units($c);
        $workers = Worker::where('company_id', $c)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'job_role', 'phone']);
        $commissions = BrokerageCommission::where('company_id', $c)->whereIn('status', ['due', 'partial'])->orderByDesc('id')->limit(200)->get();
        $deposits = SecurityDeposit::where('company_id', $c)->where('holder', 'company')->whereNotIn('status', ['cancelled', 'settled'])->orderByDesc('id')->limit(200)->get();
        $tickets = MaintenanceTicket::where('company_id', $c)->whereNotIn('status', ['cancelled'])->orderByDesc('id')->limit(200)->get(['id', 'reference', 'title', 'property_id', 'unit_id']);
        if (($ids = $this->restrictedPropertyIds()) !== null) {
            $tickets = $tickets->whereIn('property_id', $ids)->values();
            $commissions = $commissions->filter(fn ($x) => in_array((int) $x->property_id, $ids, true))->values();
            $deposits = $deposits->filter(fn ($x) => in_array((int) $x->property_id, $ids, true))->values();
        }
        $company = Workspace::company();
        $idempotencyKey = (string) Str::uuid();
        return view('vouchers.form', compact('type', 'kinds', 'accounts', 'methods', 'properties', 'units', 'workers', 'commissions', 'deposits', 'tickets', 'prefill', 'idempotencyKey', 'company'));
    }

    /** Pre-fill from a linked record (lease page, ticket page, commission, deposit) — all company-checked. */
    private function hydratePrefill(int $c, array $p): array
    {
        if (!empty($p['lease_id']) && ($l = Lease::where('company_id', $c)->with('unit', 'contact')->find($p['lease_id']))) {
            $p['unit_id'] ??= $l->unit_id; $p['property_id'] ??= $l->unit?->property_id; $p['contact_id'] ??= $l->contact_id;
            $p['party_name'] ??= $l->contact?->name; $p['party_phone'] ??= $l->contact?->phone;
        }
        if (!empty($p['maintenance_ticket_id']) && ($t = MaintenanceTicket::where('company_id', $c)->find($p['maintenance_ticket_id']))) {
            $p['property_id'] = $t->property_id; $p['unit_id'] = $t->unit_id; $p['kind'] ??= 'maintenance';
            if ($t->worker_id) $p['worker_id'] ??= $t->worker_id;
        }
        foreach (['brokerage_commission_id' => BrokerageCommission::class, 'security_deposit_id' => SecurityDeposit::class] as $key => $model) {
            if (!empty($p[$key]) && ($r = $model::where('company_id', $c)->find($p[$key]))) {
                $p['party_name'] ??= $r->payer_name; $p['party_phone'] ??= $r->payer_phone; $p['contact_id'] ??= $r->contact_id;
                $p['property_id'] ??= $r->property_id; $p['unit_id'] ??= $r->unit_id; $p['lease_id'] ??= $r->lease_id;
            }
        }
        if (!empty($p['worker_id']) && ($w = Worker::where('company_id', $c)->find($p['worker_id']))) {
            $p['party_name'] ??= $w->name; $p['party_phone'] ??= $w->phone;
        }
        if (!empty($p['contact_id']) && empty($p['party_name']) && ($ct = Contact::where('company_id', $c)->find($p['contact_id']))) {
            $p['party_name'] = $ct->name; $p['party_phone'] = $ct->phone;
        }
        if (!empty($p['property_id']) && ($ids = $this->restrictedPropertyIds()) !== null && !in_array((int) $p['property_id'], $ids, true)) {
            unset($p['property_id'], $p['unit_id']);
        }
        return $p;
    }

    public function store(Request $request, string $type)
    {
        [$voucher, $wasExisting] = $this->postVoucher($request, $type);
        if ($wasExisting) {
            return redirect()->route('vouchers.show', $voucher->id)->with('success', 'هذا السند مسجل مسبقاً — لم يُكرر.');
        }
        $msg = $voucher->status === 'pending_approval' ? 'حُفظ السند '.$voucher->number.' بانتظار اعتماد المدير لتجاوزه حد الاعتماد؛ لم يؤثر على الأرصدة بعد.' : 'تم ترحيل السند '.$voucher->number.'.';
        return redirect()->route('vouchers.show', $voucher->id)->with('success', $msg);
    }

    /** Shared validation + posting path used by both VoucherController::store and unified QuickReceipt independent mode. */
    public function postVoucher(Request $request, string $type): array
    {
        $this->guard();
        abort_unless(in_array($type, ['receipt', 'disbursement'], true), 404);
        $c = $this->companyId();
        $kinds = array_keys(VoucherKinds::all($type, $c));
        $exists = fn (string $table) => Rule::exists($table, 'id')->where('company_id', $c);
        $data = $request->validate([
            'idempotency_key' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-]+$/'],
            'kind' => ['required', Rule::in($kinds)],
            'party_name' => ['required_without:contact_id', 'nullable', 'string', 'max:160'],
            'party_phone' => ['nullable', 'string', 'max:40'],
            'contact_id' => ['nullable', 'integer', $exists('contacts')],
            'property_id' => ['nullable', 'integer', $exists('properties')],
            'unit_id' => ['nullable', 'integer', $exists('units')],
            'lease_id' => ['nullable', 'integer', $exists('leases')],
            'maintenance_ticket_id' => ['nullable', 'integer', $exists('maintenance_tickets')],
            'worker_id' => ['nullable', 'integer', $exists('workers')],
            'brokerage_commission_id' => ['nullable', 'integer', $exists('brokerage_commissions')],
            'security_deposit_id' => ['nullable', 'integer', $exists('security_deposits')],
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('company_id', $c)->where('is_active', true)],
            'method' => ['required', Rule::in(PaymentMethods::activeCodes($c))],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'voucher_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today()->addDay()->toDateString()],
            'coverage_from' => ['nullable', 'date_format:Y-m-d'],
            'coverage_to' => ['nullable', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:120'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'description' => ['required', 'string', 'min:3', 'max:2000'],
            'cost_bearer' => ['nullable', Rule::in(array_keys(MaintenanceTicket::COST_BEARERS))],
            'confirm_general' => ['nullable', 'boolean'],
            'deposit_holder_confirmed' => ['nullable', 'boolean'],
            'attachment' => ['nullable', 'file', 'max:5120', 'mimes:jpg,jpeg,png,webp,pdf'],
        ]);
        if (!empty($data['coverage_from']) && !empty($data['coverage_to']) && $data['coverage_to'] < $data['coverage_from']) {
            throw ValidationException::withMessages(['coverage_to' => 'نهاية فترة التغطية يجب أن تكون بعد بدايتها أو مساوية لها.']);
        }
        $def = VoucherKinds::get($type, $data['kind'], $c);
        $needs = $def[3];

        // Hierarchy: lease → unit → property; ticket → property/unit; every link must be in this company.
        if (!empty($data['lease_id'])) {
            $lease = Lease::where('company_id', $c)->with('unit')->findOrFail($data['lease_id']);
            if (!empty($data['unit_id']) && (int) $data['unit_id'] !== (int) $lease->unit_id) throw ValidationException::withMessages(['lease_id' => 'العقد لا يخص الوحدة المحددة.']);
            $data['unit_id'] = $lease->unit_id; $data['contact_id'] ??= $lease->contact_id;
        }
        if (!empty($data['maintenance_ticket_id'])) {
            abort_unless($type === 'disbursement', 422);
            $ticket = MaintenanceTicket::where('company_id', $c)->findOrFail($data['maintenance_ticket_id']);
            if (!empty($data['unit_id']) && $ticket->unit_id && (int) $data['unit_id'] !== (int) $ticket->unit_id) throw ValidationException::withMessages(['maintenance_ticket_id' => 'طلب الصيانة يخص وحدة أخرى.']);
            if (!empty($data['property_id']) && (int) $data['property_id'] !== (int) $ticket->property_id) throw ValidationException::withMessages(['maintenance_ticket_id' => 'طلب الصيانة يخص عقاراً آخر.']);
            $data['property_id'] = $ticket->property_id; $data['unit_id'] = $data['unit_id'] ?? $ticket->unit_id;
        }
        if (!empty($data['unit_id'])) {
            $unit = Unit::where('company_id', $c)->findOrFail($data['unit_id']);
            if (!empty($data['property_id']) && (int) $unit->property_id !== (int) $data['property_id']) throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع العقار المحدد.']);
            $data['property_id'] = $unit->property_id;
        }
        foreach (['brokerage_commission_id' => BrokerageCommission::class, 'security_deposit_id' => SecurityDeposit::class] as $key => $model) {
            if (empty($data[$key])) continue;
            $rec = $model::where('company_id', $c)->findOrFail($data[$key]);
            $data['contact_id'] ??= $rec->contact_id; $data['property_id'] ??= $rec->property_id; $data['unit_id'] ??= $rec->unit_id; $data['lease_id'] ??= $rec->lease_id;
            $data['party_name'] = $data['party_name'] ?? $rec->payer_name;
        }
        if (!empty($data['brokerage_commission_id']) && $data['kind'] !== 'commission') throw ValidationException::withMessages(['brokerage_commission_id' => 'ربط العمولة متاح لسند قبض السعي فقط.']);
        if (!empty($data['security_deposit_id']) && !in_array($data['kind'], ['security_deposit', 'deposit_refund'], true)) throw ValidationException::withMessages(['security_deposit_id' => 'ربط التأمين متاح لقبض التأمين أو رده فقط.']);
        if (in_array('security_deposit', $needs, true) && $data['kind'] === 'deposit_refund' && empty($data['security_deposit_id'])) {
            throw ValidationException::withMessages(['security_deposit_id' => 'اختر سجل التأمين المراد رده؛ رد التأمين تسوية التزام وليس مصروفاً.']);
        }
        if (in_array('owner', $needs, true) && empty($data['contact_id'])) throw ValidationException::withMessages(['contact_id' => 'حدد المالك المعني (جهة الاتصال) لهذه الأمانة.']);
        if (!empty($data['contact_id']) && (empty($data['party_name']) || empty($data['party_phone']))) {
            $ct = Contact::where('company_id', $c)->find($data['contact_id']);
            $data['party_name'] = ($data['party_name'] ?? null) ?: $ct?->name;
            $data['party_phone'] = ($data['party_phone'] ?? null) ?: $ct?->phone;
        }
        if (in_array('location_expected', $needs, true) && empty($data['property_id']) && empty($data['confirm_general'])) {
            throw ValidationException::withMessages(['property_id' => 'هذا التصنيف يرتبط غالباً بعقار. حدد العقار/الوحدة، أو أكّد أنه مصروف عام للشركة.']);
        }
        if ($type === 'receipt') unset($data['maintenance_ticket_id'], $data['worker_id'], $data['cost_bearer']);

        // Property-scoped staff cannot post company-wide vouchers or touch other properties.
        if (($ids = $this->restrictedPropertyIds()) !== null) {
            if (empty($data['property_id']) || !in_array((int) $data['property_id'], $ids, true)) throw ValidationException::withMessages(['property_id' => 'صلاحيتك محصورة بعقارات محددة؛ اختر أحدها.']);
        }
        $account = FinancialAccount::where('company_id', $c)->findOrFail($data['financial_account_id']);
        \App\Services\InvoicePaymentPoster::assertAccountMatchesMethod($account, $data['method']);

        if ($existing = Voucher::where('company_id', $c)->where('idempotency_key', $data['idempotency_key'])->first()) {
            return [$existing, true];
        }
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $data['attachment_path'] = Storage::disk('local')->putFile('companies/'.$c.'/vouchers', $file);
            $data['attachment_name'] = mb_substr($file->getClientOriginalName(), 0, 190);
        }
        // A deposit receipt with no deposit record opens one (holder = company) inside the same request,
        // so the liability is tracked even when the deposit is collected before/without a lease.
        if ($data['kind'] === 'security_deposit' && empty($data['security_deposit_id'])) {
            $data['security_deposit_id'] = $this->openDeposit($c, $data)->id;
        }
        try {
            $voucher = VoucherPoster::create($c, $type, $data, auth()->user(), $this->role());
        } catch (QueryException $e) {
            if ($existing = Voucher::where('company_id', $c)->where('idempotency_key', $data['idempotency_key'])->first()) {
                return [$existing, true];
            }
            throw $e;
        } catch (ValidationException $e) {
            if (!empty($data['attachment_path'])) Storage::disk('local')->delete($data['attachment_path']);
            throw $e;
        }
        Audit::record('created', 'vouchers', $voucher->id, ($type === 'receipt' ? 'سند قبض ' : 'سند صرف ').$voucher->number.' — '.$voucher->kindLabel().' بمبلغ '.number_format((float) $voucher->amount, 3));
        return [$voucher->fresh(), false];
    }

    private function openDeposit(int $c, array $data): SecurityDeposit
    {
        // Idempotency: a re-submitted form must not open a second deposit record.
        $existing = SecurityDeposit::where('company_id', $c)->where('notes', 'like', '%['.$data['idempotency_key'].']%')->first();
        if ($existing) return $existing;
        $n = SecurityDeposit::where('company_id', $c)->count() + 1;
        do { $number = 'DEP-'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while (SecurityDeposit::where('company_id', $c)->where('number', $number)->exists());
        $d = SecurityDeposit::create([
            'company_id' => $c, 'number' => $number, 'contact_id' => $data['contact_id'] ?? null, 'payer_name' => $data['party_name'],
            'payer_phone' => $data['party_phone'] ?? null, 'property_id' => $data['property_id'] ?? null, 'unit_id' => $data['unit_id'] ?? null,
            'lease_id' => $data['lease_id'] ?? null, 'amount' => $data['amount'], 'holder' => 'company', 'status' => 'pending',
            'notes' => 'فُتح تلقائياً من سند قبض تأمين ['.$data['idempotency_key'].']', 'created_by' => auth()->id(),
        ]);
        Audit::record('created', 'security_deposits', $d->id, 'فتح سجل تأمين '.$d->number.' من سند قبض');
        return $d;
    }

    private function find(int $voucher): Voucher
    {
        return $this->scoped()->with(['account', 'contact', 'property', 'unit', 'lease', 'ticket', 'worker', 'commission', 'deposit', 'creator', 'approver', 'voider'])->findOrFail($voucher);
    }

    public function show(Request $request, int $voucher)
    {
        $this->guard();
        $record = $this->find($voucher);
        $title = ($record->voucher_type === 'receipt' ? 'سند قبض ' : 'سند صرف ').$record->number;
        $company = Workspace::company();
        $data = [
            'company' => $company, 'voucher' => $record, 'pdfMode' => $request->boolean('pdf'),
            'title' => $title,
            'shareText' => ($record->voucher_type === 'receipt' ? 'سند قبض' : 'سند صرف').' رقم '.$record->number.' — '.$record->kindLabel()."\n"
                .'الشركة: '.$company?->name."\n".'الجهة: '.$record->party_name."\n".'التاريخ: '.$record->voucher_date?->format('Y-m-d')."\n"
                .'المبلغ: '.$company?->money($record->amount),
        ];
        if ($data['pdfMode']) {
            return \App\Services\ArabicPdf::download(view('documents.voucher-direct', $data)->render(), $record->number.'.pdf', $title);
        }
        return response()->view('documents.voucher-direct', $data)->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function attachment(int $voucher)
    {
        $this->guard();
        $record = $this->find($voucher);
        abort_unless($record->attachment_path && Storage::disk('local')->exists($record->attachment_path), 404);
        abort_unless(str_starts_with($record->attachment_path, 'companies/'.$this->companyId().'/'), 404);
        $response = Storage::disk('local')->download($record->attachment_path, $record->attachment_name ?: basename($record->attachment_path));
        $response->headers->set('Cache-Control', 'private, no-store, max-age=0');
        return $response;
    }

    public function approve(int $voucher)
    {
        abort_unless(in_array($this->role(), self::MANAGERS, true), 403, 'اعتماد السندات للمدير فقط.');
        $this->find($voucher);
        $v = VoucherPoster::approve($this->companyId(), $voucher, auth()->user());
        Audit::record('approved', 'vouchers', $v->id, 'اعتماد وترحيل السند '.$v->number);
        return redirect()->route('vouchers.show', $v->id)->with('success', 'تم اعتماد السند وترحيله.');
    }

    public function reject(Request $request, int $voucher)
    {
        abort_unless(in_array($this->role(), self::MANAGERS, true), 403);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->find($voucher);
        $v = VoucherPoster::reject($this->companyId(), $voucher, auth()->user(), $data['reason']);
        Audit::record('rejected', 'vouchers', $v->id, 'رفض السند '.$v->number.': '.$data['reason']);
        return redirect()->route('vouchers.show', $v->id)->with('success', 'تم رفض السند دون أي أثر مالي.');
    }

    public function void(Request $request, int $voucher)
    {
        abort_unless(in_array($this->role(), self::MANAGERS, true), 403, 'إلغاء السندات متاح لمدير الشركة والمدير فقط.');
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $this->find($voucher);
        $v = VoucherPoster::void($this->companyId(), $voucher, auth()->user(), $data['reason']);
        Audit::record('voided', 'vouchers', $v->id, 'إلغاء السند '.$v->number.' بقيد عكسي: '.$data['reason']);
        return redirect()->route('vouchers.show', $v->id)->with('success', 'تم إلغاء السند بقيد عكسي. القيد الأصلي محفوظ.');
    }
}
