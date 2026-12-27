<?php
namespace App\Http\Controllers;

use App\Models\{Contact, FinancialAccount, Invoice, LedgerEntry, Lease, Payment, PropertyScope, QuickReceipt, Voucher};
use App\Services\{Audit, InvoicePaymentPoster, LocalAssistant, VoucherPoster};
use App\Support\{PropertyAccess, VoucherKinds, Workspace};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V11 Phase 1 — Quick Receipt (سند القبض السريع).
 *
 * Finds a tenant by name / phone / contract number / unit code, shows the active lease and the
 * open invoices, and records one receipt whose amount is allocated across invoices (selected
 * ones, or oldest-due first). Every allocation goes through InvoicePaymentPoster — the same
 * path as InvoiceController::pay() — inside ONE database transaction, so either the whole
 * receipt posts or nothing does. A per-form idempotency key (unique per company at DB level)
 * makes a double submit return the existing receipt instead of posting twice.
 *
 * Advance payments: money beyond the outstanding balance of open invoices is refused with a clear
 * message (issue the invoice first). Nothing is parked as an unallocated credit, so there is no
 * hidden balance to reconcile later.
 */
class QuickReceiptController extends CompanyBaseController
{
    private const ROLES = ['company_admin', 'manager', 'accountant'];

    private function guard(): void
    {
        abort_unless(in_array($this->role(), self::ROLES, true), 403, 'سند القبض متاح للمحاسب والإدارة فقط.');
    }

    /** Leases visible to the current user (property grants respected for scoped staff). */
    private function leaseScope(int $c): Builder
    {
        $q = Lease::where('company_id', $c);
        $user = auth()->user();
        if (PropertyAccess::restricted($user)) {
            $ids = PropertyAccess::grantedPropertyIds($user);
            $q->whereHas('unit', fn ($u) => $u->whereIn('property_id', $ids));
        }
        return $q;
    }

    /** Open invoices of a contact (optionally one lease), oldest due first, with live balance. */
    private function openInvoices(int $c, int $contactId, ?int $leaseId = null): Collection
    {
        $q = Invoice::where('company_id', $c)->where('contact_id', $contactId)
            ->whereIn('status', ['unpaid', 'partially_paid', 'partial'])
            ->withSum('payments as paid_sum', 'amount')->with('lease.unit.property')
            ->orderBy('due_on')->orderBy('id');
        if ($leaseId) $q->where('lease_id', $leaseId);
        $user = auth()->user();
        if (PropertyAccess::restricted($user)) {
            $ids = PropertyAccess::grantedPropertyIds($user);
            $q->whereHas('lease.unit', fn ($u) => $u->whereIn('property_id', $ids));
        }
        return $q->get()->map(function (Invoice $i) {
            $i->open_balance = max(0, round((float) $i->amount - (float) $i->paid_sum, 3));
            return $i;
        })->filter(fn ($i) => $i->open_balance > 0)->values();
    }

    private function contactVisible(int $c, Contact $contact): bool
    {
        if (!PropertyAccess::restricted(auth()->user())) return true;
        return $this->leaseScope($c)->where('contact_id', $contact->id)->exists();
    }

    /** Turn Arabic letters that have spelling variants into single-char SQL wildcards. */
    public static function likePattern(string $q): string
    {
        // User wildcards are stripped rather than escaped: ESCAPE syntax differs between MySQL and SQLite.
        $q = str_replace(['\\', '%', '_'], '', trim($q));
        $q = preg_replace('/[\x{064B}-\x{065F}\x{0670}\x{0640}]/u', '', $q);
        $q = preg_replace('/[اأإآٱ]/u', '_', $q);
        $q = preg_replace('/[ةه]/u', '_', $q);
        $q = preg_replace('/[يىئ]/u', '_', $q);
        $q = preg_replace('/[وؤ]/u', '_', $q);
        return '%'.$q.'%';
    }

    private static function digitsOnly(string $s): string
    {
        $s = strtr($s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
        return (string) preg_replace('/\D+/', '', $s);
    }

    /** Contacts matching name / phone (any common format) / contract number / unit code (company + grants scoped). */
    private function searchContacts(int $c, string $term, int $limit = 15): Collection
    {
        $term = trim($term);
        $grantedContacts = fn () => PropertyAccess::restricted(auth()->user())
            ? $this->leaseScope($c)->pluck('contact_id') : null;

        if ($term === '') {
            $q = Contact::where('company_id', $c)->when($grantedContacts(), fn ($q, $ids) => $q->whereIn('id', $ids));
            $activeIds = $this->leaseScope($c)->whereIn('status', ['active', 'ended'])->pluck('contact_id')->unique()->values();
            if ($activeIds->isNotEmpty()) $q->whereIn('id', $activeIds);
            return $q->orderBy('name')->limit($limit)->get();
        }

        $like = self::likePattern($term);
        $digits = self::digitsOnly($term);
        $leaseHits = $this->leaseScope($c)
            ->where(fn ($q) => $q->where('contract_number', 'like', $like)
                ->orWhereHas('unit', fn ($u) => $u->where('code', 'like', $like)))
            ->pluck('contact_id');
        $q = Contact::where('company_id', $c)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('phone', 'like', $like)->orWhereIn('id', $leaseHits)
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.substr($digits, -7).'%')));
        if ($ids = $grantedContacts()) $q->whereIn('id', $ids);
        $needle = LocalAssistant::normalize($term);
        $termIsPhone = strlen($digits) >= 4 && preg_match('/^[\d\s+\-().٠-٩]+$/u', $term);
        return $q->orderBy('name')->limit($limit * 4)->get()
            ->filter(function (Contact $ct) use ($needle, $digits, $leaseHits, $termIsPhone) {
                if ($leaseHits->contains($ct->id)) return true;
                if ($termIsPhone) {
                    $pd = self::digitsOnly((string) $ct->phone);
                    if ($pd === '') return false;
                    if (str_contains($pd, $digits)) return true;
                    $tail = min(9, strlen($pd), strlen($digits));
                    return $tail >= 7 && substr($pd, -$tail) === substr($digits, -$tail);
                }
                return str_contains(LocalAssistant::normalize($ct->name.' '.$ct->phone), $needle);
            })->take($limit)->values();
    }

    public function index(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $contact = null; $leases = collect(); $invoices = collect(); $results = collect(); $issuable = collect();
        $term = trim((string) $request->query('q', ''));
        $selectedLeaseId = null;
        if (!$request->filled('contact') && $request->filled('lease_id')) {
            $preLease = $this->leaseScope($c)->whereIn('status', ['active', 'ended'])->findOrFail((int) $request->query('lease_id'));
            $request->query->set('contact', (string) $preLease->contact_id);
        }
        if ($request->filled('contact')) {
            $contact = Contact::where('company_id', $c)->findOrFail((int) $request->query('contact'));
            abort_unless($this->contactVisible($c, $contact), 404);
            $leases = $this->leaseScope($c)->where('contact_id', $contact->id)->whereIn('status', ['active', 'ended'])
                ->with('unit.property')->orderByDesc('starts_on')->get();
            if ($request->filled('lease_id')) {
                $leaseId = (int) $request->query('lease_id');
                abort_unless($leases->contains('id', $leaseId), 404);
                $selectedLeaseId = $leaseId;
            }
            $invoices = $this->openInvoices($c, $contact->id, $selectedLeaseId);
            $issuable = $this->issuableInstallments($c, $leases)->when($selectedLeaseId, fn ($rows) => $rows->where('lease_id', $selectedLeaseId)->values());
        } elseif ($term !== '') {
            $results = $this->searchContacts($c, $term);
            if ($results->count() === 1) {
                return redirect()->route('quick-receipt.index', ['contact' => $results->first()->id]);
            }
        }
        $accounts = FinancialAccount::where('company_id', $c)->where('is_active', true)->orderBy('type')->orderBy('name')->get();
        $today = $this->todayLog($c);
        $idempotencyKey = (string) Str::uuid();
        $horizon = self::issueHorizon($c);
        $properties = \App\Support\PropertyScope::properties($c);
        $units = \App\Support\PropertyScope::units($c);
        $receiptKinds = VoucherKinds::all('receipt', $c);
        $receiptMode = in_array(old('receipt_mode', $request->query('mode')), ['rent', 'independent'], true)
            ? old('receipt_mode', $request->query('mode')) : 'rent';
        return view('quick-receipt.index', compact('contact', 'leases', 'invoices', 'results', 'term', 'accounts', 'today', 'idempotencyKey', 'issuable', 'horizon', 'selectedLeaseId', 'properties', 'units', 'receiptKinds', 'receiptMode'));
    }

    /** JSON open rent dues for the unified form: selecting a payer loads dues inline without a redirect page. */
    public function openDues(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $data = $request->validate([
            'contact_id' => ['required', 'integer', Rule::exists('contacts', 'id')->where('company_id', $c)->whereNull('deleted_at')],
            'lease_id' => ['nullable', 'integer', Rule::exists('leases', 'id')->where('company_id', $c)],
        ]);
        $contact = Contact::where('company_id', $c)->findOrFail((int) $data['contact_id']);
        abort_unless($this->contactVisible($c, $contact), 404);
        $leases = $this->leaseScope($c)->where('contact_id', $contact->id)->whereIn('status', ['active', 'ended'])->with('unit.property')->orderByDesc('starts_on')->get();
        if (!empty($data['lease_id'])) {
            abort_unless($leases->contains('id', (int) $data['lease_id']), 404);
        }
        $leaseId = !empty($data['lease_id']) ? (int) $data['lease_id'] : null;
        $invoices = $this->openInvoices($c, $contact->id, $leaseId);
        $issuable = $this->issuableInstallments($c, $leases)->when($leaseId, fn ($rows) => $rows->where('lease_id', $leaseId)->values());
        return response()->json([
            'contact' => ['id' => (int) $contact->id, 'name' => $contact->name, 'phone' => (string) ($contact->phone ?? '')],
            'leases' => $leases->map(fn ($l) => ['id' => (int) $l->id, 'label' => $l->contract_number.' — '.($l->unit?->property?->name ?? '').' / '.($l->unit?->code ?? ''), 'property_id' => (int) ($l->unit?->property_id ?? 0), 'unit_id' => (int) ($l->unit_id ?? 0)])->values(),
            'invoices' => $invoices->map(fn ($i) => [
                'id' => (int) $i->id, 'number' => (string) $i->number, 'lease_id' => (int) $i->lease_id,
                'label' => (string) ($i->lease?->contract_number ?? '—').($i->lease?->unit ? ' / '.$i->lease->unit->code : ''),
                'due_on' => \Illuminate\Support\Carbon::parse($i->due_on)->toDateString(),
                'amount' => (float) $i->amount, 'open_balance' => (float) $i->open_balance,
                'overdue' => (string) $i->due_on < today()->toDateString(),
            ])->values(),
            'outstanding' => round($invoices->sum('open_balance'), 3),
            'issuable' => $issuable->map(fn ($x) => ['id' => (int) $x->id, 'lease_id' => (int) $x->lease_id, 'sequence' => (int) $x->sequence, 'due_on' => $x->due_on->format('Y-m-d'), 'amount' => (float) $x->amount])->values(),
            'issuable_total' => round($issuable->sum('amount'), 3),
            'horizon' => self::issueHorizon($c),
        ]);
    }

    /** V13: how far ahead a rent receipt may issue scheduled dues automatically (company setting, default 31 days). */
    public static function issueHorizon(int $c): int
    {
        return max(0, min(366, (int) \App\Models\Company::find($c)?->setting('rent.issue_horizon_days', 31)));
    }

    /**
     * V13: scheduled (not yet issued) installments of the tenant's approved leases that fall due within the horizon.
     * Paying them issues the due from the lease schedule (LeaseSchedule::issueInvoice — the single, de-duplicated path),
     * so the user never creates an invoice by hand and the rent balance moves exactly once.
     */
    private function issuableInstallments(int $c, Collection $leases): Collection
    {
        $ids = $leases->whereIn('status', ['active', 'ended'])->pluck('id');
        if ($ids->isEmpty()) return collect();
        return \App\Models\LeaseInstallment::where('company_id', $c)->whereIn('lease_id', $ids)->where('status', 'scheduled')
            ->whereDate('due_on', '<=', today()->addDays(self::issueHorizon($c))->toDateString())
            ->with('lease:id,contract_number,unit_id')->orderBy('due_on')->orderBy('sequence')->get();
    }

    /** JSON search used by the searchable dropdown (remote mode). */
    public function search(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $request->validate(['q' => ['nullable', 'string', 'max:100']]);
        $rows = $this->searchContacts($c, (string) $request->query('q', ''));
        $current = $this->leaseScope($c)->current()->whereIn('contact_id', $rows->pluck('id'))->with('unit.property')->get()->groupBy('contact_id');
        return response()->json(['results' => $rows->map(function (Contact $ct) use ($current) {
            $list = $current->get($ct->id);
            $lease = $list?->first();
            $leaseHint = $lease ? 'عقد '.$lease->contract_number.' · '.trim(($lease->unit?->property?->name ?? '').' / '.($lease->unit?->code ?? ''), ' /') : '';
            if ($list && $list->count() > 1) $leaseHint .= ' (+'.($list->count() - 1).')';
            return ['id' => $ct->id, 'text' => $ct->name,
                'hint' => trim(($ct->phone ? $ct->phone.' · ' : '').$leaseHint, ' ·')];
        })->values()]);
    }

    private function todayLog(int $c): Collection
    {
        $q = Payment::where('company_id', $c)->whereDate('paid_on', today()->toDateString())
            ->with(['invoice.contact', 'invoice.lease.unit', 'quickReceipt', 'ledgerEntry.account'])->orderByDesc('id');
        $user = auth()->user();
        if (PropertyAccess::restricted($user)) {
            $ids = PropertyAccess::grantedPropertyIds($user);
            $q->whereHas('invoice.lease.unit', fn ($u) => $u->whereIn('property_id', $ids));
        }
        return $q->limit(100)->get();
    }

    /**
     * V13 — rent receipt without a manual invoice. Issues, in due order, the scheduled installments of ONE approved lease
     * (within the issue horizon) until the open dues cover the amount. Runs inside the receipt transaction, so a failure
     * rolls the issued dues back too. Anything beyond the horizon is refused: advance rent needs an approved policy.
     * @return string[] numbers of the dues issued
     */
    private function issueDuesFor(int $c, Contact $contact, array $data): array
    {
        $open = $this->openInvoices($c, $contact->id, $data['lease_id'] ?? null);
        $need = round((float) $data['amount'] - $open->sum('open_balance'), 3);
        if ($need <= 0.0004) return [];   // existing dues already cover the amount — nothing to issue
        $leaseQ = $this->leaseScope($c)->where('contact_id', $contact->id)->whereIn('status', ['active', 'ended']);
        if (!empty($data['lease_id'])) $lease = (clone $leaseQ)->find($data['lease_id']);
        else {
            $cands = (clone $leaseQ)->whereHas('installments', fn ($i) => $i->where('status', 'scheduled'))->get();
            if ($cands->count() > 1) throw ValidationException::withMessages(['lease_id' => 'للمستأجر أكثر من عقد بجدول دفعات: حدّد العقد لإصدار مستحقه.']);
            $lease = $cands->first();
        }
        if (!$lease) throw ValidationException::withMessages(['lease_id' => 'لا يوجد عقد معتمد بجدول دفعات لإصدار المستحق منه. ولّد جدول الدفعات من صفحة العقد.']);
        $issued = [];
        $limit = today()->addDays(self::issueHorizon($c))->toDateString();
        $rows = \App\Models\LeaseInstallment::where('company_id', $c)->where('lease_id', $lease->id)->where('status', 'scheduled')
            ->whereDate('due_on', '<=', $limit)->orderBy('due_on')->orderBy('sequence')->lockForUpdate()->get();
        foreach ($rows as $inst) {
            if ($need <= 0.0004) break;
            $invoice = \App\Services\LeaseSchedule::issueInvoice($lease, $inst);
            $issued[] = $invoice->number;
            $need = round($need - (float) $invoice->amount, 3);
            Audit::record('created', 'invoices', $invoice->id, 'إصدار مستحق من جدول العقد عند القبض '.$invoice->number);
        }
        if ($need > 0.0004) {
            throw ValidationException::withMessages(['amount' => 'المبلغ يتجاوز المستحقات الحالّة حتى '.$limit.' بمقدار '.number_format($need, 3).'. الدفعات المقدمة لفترات لاحقة تحتاج سياسة محاسبية معتمدة؛ لم يُسجل شيء.']);
        }
        return $issued;
    }

    public function store(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $data = $request->validate([
            'receipt_mode' => ['nullable', Rule::in(['rent', 'independent'])],
            'form_action' => ['nullable', Rule::in(['save', 'save_print'])],
            'idempotency_key' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z0-9\-]+$/'],
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('company_id', $c)->whereNull('deleted_at')],
            'lease_id' => ['nullable', 'integer', Rule::exists('leases', 'id')->where('company_id', $c)],
            'invoice_ids' => ['nullable', 'array', 'max:60'],
            'invoice_ids.*' => ['integer', 'distinct', Rule::exists('invoices', 'id')->where('company_id', $c)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999999.999', 'decimal:0,3'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today()->addDay()->toDateString()],
            'coverage_from' => ['nullable', 'date_format:Y-m-d'],
            'coverage_to' => ['nullable', 'date_format:Y-m-d'],
            'method' => ['required', Rule::in(\App\Support\PaymentMethods::activeCodes($c))],
            'financial_account_id' => ['required', 'integer', Rule::exists('financial_accounts', 'id')->where('company_id', $c)->where('is_active', true)],
            'reference' => ['nullable', 'string', 'max:120'],
            'external_ref' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'allocate_oldest' => ['nullable', 'boolean'],
            'issue_dues' => ['nullable', 'boolean'],
        ]);
        $formAction = $data['form_action'] ?? 'save';
        if (!empty($data['coverage_from']) && !empty($data['coverage_to']) && $data['coverage_to'] < $data['coverage_from']) {
            throw ValidationException::withMessages(['coverage_to' => 'نهاية فترة التغطية يجب أن تكون بعد بدايتها أو مساوية لها.']);
        }

        if (($data['receipt_mode'] ?? 'rent') === 'independent') {
            return $this->storeIndependent($request, $c, $formAction);
        }
        if (empty($data['contact_id'])) {
            throw ValidationException::withMessages(['contact_id' => 'اختر الدافع / المستأجر لسند القبض الإيجاري.']);
        }

        // Idempotency: a repeated submit of the same form returns the receipt already posted.
        if ($existing = QuickReceipt::where('company_id', $c)->where('idempotency_key', $data['idempotency_key'])->first()) {
            return redirect()->to($this->receiptRedirectUrl('quick', $existing->id, $formAction))->with('success', 'هذا السند مسجل مسبقاً — لم تُكرر الدفعة.');
        }

        $contact = Contact::where('company_id', $c)->findOrFail($data['contact_id']);
        abort_unless($this->contactVisible($c, $contact), 404);
        if (!empty($data['lease_id'])) {
            $lease = $this->leaseScope($c)->findOrFail($data['lease_id']);
            if ((int) $lease->contact_id !== (int) $contact->id) {
                throw ValidationException::withMessages(['lease_id' => 'العقد لا يخص هذا المستأجر.']);
            }
        }
        $account = FinancialAccount::where('company_id', $c)->findOrFail($data['financial_account_id']);
        InvoicePaymentPoster::assertAccountMatchesMethod($account, $data['method']);

        try {
            $receipt = DB::transaction(function () use ($c, $data, $contact) {
                // Serialise receipts of the same tenant BEFORE any read in this transaction, so the
                // REPEATABLE READ snapshot is taken after the previous receipt has committed.
                Contact::where('company_id', $c)->whereKey($contact->id)->lockForUpdate()->first();
                $issued = !empty($data['issue_dues']) ? $this->issueDuesFor($c, $contact, $data) : [];
                if ($issued) { $data['allocate_oldest'] = true; $data['invoice_ids'] = []; }
                $open = $this->openInvoices($c, $contact->id, $data['lease_id'] ?? null);
                if (!empty($data['invoice_ids'])) {
                    $chosen = collect($data['invoice_ids'])->map(fn ($v) => (int) $v);
                    $foreign = $chosen->diff($open->pluck('id'));
                    if ($foreign->isNotEmpty()) {
                        throw ValidationException::withMessages(['invoice_ids' => 'أحد الاستحقاقات المختارة مسدد أو لا يخص هذا المستأجر.']);
                    }
                    $open = $open->whereIn('id', $chosen->all())->values();
                }
                // V11-F13: never guess the allocation. With several open invoices the user either picks
                // them or explicitly asks for oldest-due-first allocation.
                elseif ($open->count() > 1 && empty($data['allocate_oldest'])) {
                    throw ValidationException::withMessages(['invoice_ids' => 'للمستأجر أكثر من استحقاق إيجار مفتوح: حدّد الاستحقاقات المراد سدادها، أو اختر «التوزيع على الأقدم استحقاقاً» صراحةً.']);
                }
                if ($open->isEmpty()) {
                    throw ValidationException::withMessages(['amount' => 'لا توجد مستحقات إيجارية مفتوحة لهذا المستأجر. أصدر استحقاقاً من جدول العقد أو فعّل إصدار المستحق الحالّ أولاً.']);
                }
                $amount = round((float) $data['amount'], 3);
                // Re-read balances under row locks so two concurrent receipts cannot over-allocate.
                $locked = Invoice::where('company_id', $c)->whereIn('id', $open->pluck('id'))->lockForUpdate()->get()->keyBy('id');
                $outstanding = round($open->sum(fn ($i) => InvoicePaymentPoster::remaining($locked[$i->id])), 3);
                if ($amount > $outstanding) {
                    throw ValidationException::withMessages(['amount' => 'المبلغ ('.number_format($amount, 3).') يتجاوز المتبقي على الاستحقاقات المحددة ('.number_format($outstanding, 3).'). الدفعات المقدمة تحتاج سياسة اعتماد أو استحقاقاً أولاً.']);
                }

                $receipt = QuickReceipt::create([
                    'company_id' => $c, 'number' => 'TMP-'.Str::uuid(), 'idempotency_key' => $data['idempotency_key'],
                    'contact_id' => $contact->id, 'lease_id' => $data['lease_id'] ?? null,
                    'financial_account_id' => $data['financial_account_id'], 'amount' => $amount, 'paid_on' => $data['paid_on'],
                    'method' => $data['method'], 'reference' => $data['reference'] ?? null, 'external_ref' => $data['external_ref'] ?? null,
                    'coverage_from' => $data['coverage_from'] ?? null, 'coverage_to' => $data['coverage_to'] ?? null,
                    'notes' => trim(($data['notes'] ?? '').($issued ? ' [مستحقات صدرت من جدول العقد: '.implode('، ', $issued).']' : '')) ?: null,
                    'created_by' => auth()->id(),
                ]);
                $receipt->update(['number' => 'QR-'.$c.'-'.str_pad((string) $receipt->id, 6, '0', STR_PAD_LEFT)]);

                $left = $amount;
                foreach ($open as $invoice) {
                    if ($left <= 0.0004) break;
                    $part = round(min($left, InvoicePaymentPoster::remaining($locked[$invoice->id])), 3);
                    if ($part <= 0) continue;
                    InvoicePaymentPoster::post($c, $invoice->id, [
                        'amount' => $part, 'paid_on' => $data['paid_on'], 'method' => $data['method'],
                        'reference' => $data['reference'] ?? null,
                        'notes' => trim('سند قبض '.$receipt->number.' '.($data['notes'] ?? '')),
                        'financial_account_id' => $data['financial_account_id'],
                    ], $receipt->id);
                    $left = round($left - $part, 3);
                }
                if ($left > 0.0004) {
                    throw ValidationException::withMessages(['amount' => 'تعذر توزيع كامل المبلغ على الاستحقاقات المحددة.']);
                }
                return $receipt;
            });
        } catch (QueryException $e) {
            // Two simultaneous submits with the same key: the unique index rejects the second one.
            $existing = QuickReceipt::where('company_id', $c)->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing) {
                return redirect()->to($this->receiptRedirectUrl('quick', $existing->id, $formAction))->with('success', 'هذا السند مسجل مسبقاً — لم تُكرر الدفعة.');
            }
            throw $e;
        }

        Audit::record('payment', 'quick_receipts', $receipt->id, 'سند قبض سريع '.$receipt->number.' بمبلغ '.number_format((float) $receipt->amount, 3));
        return redirect()->to($this->receiptRedirectUrl('quick', $receipt->id, $formAction))->with('success', 'تم تسجيل سند القبض '.$receipt->number.' والتحقق منه في قاعدة البيانات.');
    }

    private function receiptRedirectUrl(string $kind, int $id, string $formAction): string
    {
        $params = $kind === 'quick' ? ['receipt' => $id] : ['voucher' => $id];
        if ($formAction === 'save_print') $params['print'] = 1;
        return route($kind === 'quick' ? 'quick-receipt.show' : 'vouchers.show', $params);
    }

    /** Independent receipt branch: delegates to the exact shared VoucherController posting rules and VoucherPoster. */
    private function storeIndependent(Request $request, int $c, string $formAction)
    {
        if (empty($request->input('contact_id')) && !trim((string) $request->input('party_name'))) {
            throw ValidationException::withMessages(['party_name' => 'اكتب اسم الدافع أو اختره من جهات الاتصال.']);
        }
        $request->merge([
            'voucher_date' => (string) $request->input('paid_on'),
            'description' => trim((string) ($request->input('description') ?: $request->input('notes'))),
        ]);
        [$voucher, $wasExisting] = app(VoucherController::class)->postVoucher($request, 'receipt');
        $msg = $wasExisting ? 'هذا السند مسجل مسبقاً — لم تُكرر القيمة أو القيد.'
            : ($voucher->status === 'pending_approval' ? 'حُفظ السند '.$voucher->number.' بانتظار الاعتماد — لم يؤثر على الأرصدة بعد.' : 'تم حفظ سند القبض '.$voucher->number.' وترحيله والتحقق منه.');
        return redirect()->to($this->receiptRedirectUrl('voucher', (int) $voucher->id, $formAction))->with('success', $msg);
    }

    /**
     * V11-P3 privacy: a property-scoped user may see a receipt only if EVERY invoice it paid belongs to a
     * granted property — even when the tenant also rents on a granted property. Otherwise 404.
     */
    private function assertReceiptVisible(QuickReceipt $r): void
    {
        $ids = $this->restrictedPropertyIds();
        if ($ids === null) return;
        $r->loadMissing('payments.invoice.lease.unit', 'lease.unit');
        $visible = fn (?int $pid) => $pid !== null && in_array($pid, $ids, true);
        abort_unless($r->payments->isNotEmpty(), 404);
        foreach ($r->payments as $p) abort_unless($visible($p->invoice?->lease?->unit?->property_id), 404);
        if ($r->lease_id) abort_unless($visible($r->lease?->unit?->property_id), 404);
    }

    /** Printable receipt (read-only — re-printing never posts anything). */
    public function show(Request $request, int $receipt)
    {
        $this->guard();
        $c = $this->companyId();
        $record = QuickReceipt::where('company_id', $c)
            ->with(['payments.invoice.lease.unit.property', 'contact', 'lease.unit.property', 'account', 'creator'])
            ->findOrFail($receipt);
        abort_unless($record->contact && $this->contactVisible($c, $record->contact), 404);
        $this->assertReceiptVisible($record);
        $company = Workspace::company();
        $data = [
            'company' => $company, 'receipt' => $record, 'pdfMode' => $request->boolean('pdf'), 'title' => 'سند قبض '.$record->number,
            'shareText' => 'سند قبض رقم '.$record->number."\n".'الشركة: '.$company?->name."\n".'المستأجر: '.$record->contact?->name."\n"
                .'التاريخ: '.$record->paid_on?->format('Y-m-d')."\n".'المبلغ: '.$company?->money($record->amount),
        ];
        if ($data['pdfMode']) {
            return \App\Services\ArabicPdf::download(view('documents.quick-receipt', $data)->render(), 'receipt-'.$record->number.'.pdf', 'سند قبض '.$record->number);
        }
        return response()->view('documents.quick-receipt', $data)->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /**
     * V11-F15 — void a receipt by REVERSAL, never by deletion: each payment of the receipt gets a
     * negative counter-payment (reverses_payment_id) and a reversing ledger entry (direction "out",
     * category "reversal") on the same cash/bank account. All existing sums (invoice balance,
     * dashboard, reports, statements) therefore net out without any query change, and the audit
     * trail keeps both sides. Correcting a receipt = void it, then issue a new one.
     */
    public function void(Request $request, int $receipt)
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'إلغاء السندات متاح لمدير الشركة والمدير فقط.');
        $c = $this->companyId();
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $record = DB::transaction(function () use ($c, $receipt, $data) {
            $r = QuickReceipt::where('company_id', $c)->lockForUpdate()->findOrFail($receipt);
            abort_unless($r->contact && $this->contactVisible($c, $r->contact), 404);
            $this->assertReceiptVisible($r);
            if ($r->voided_at) throw ValidationException::withMessages(['reason' => 'هذا السند ملغى مسبقاً.']);
            $originals = Payment::where('company_id', $c)->where('quick_receipt_id', $r->id)->whereNull('reverses_payment_id')->with('ledgerEntry')->get();
            foreach ($originals as $p) {
                if (Payment::where('reverses_payment_id', $p->id)->exists()) continue;
                $invoice = Invoice::where('company_id', $c)->lockForUpdate()->findOrFail($p->invoice_id);
                $rev = Payment::create(['company_id' => $c, 'invoice_id' => $invoice->id, 'amount' => -1 * (float) $p->amount,
                    'paid_on' => today()->toDateString(), 'method' => $p->method, 'reference' => $p->reference,
                    'notes' => 'عكس دفعة السند '.$r->number.': '.$data['reason'], 'created_by' => auth()->id(),
                    'quick_receipt_id' => $r->id, 'reverses_payment_id' => $p->id]);
                $orig = $p->ledgerEntry;
                if ($orig) {
                    LedgerEntry::create(['company_id' => $c, 'financial_account_id' => $orig->financial_account_id, 'property_id' => $orig->property_id,
                        'unit_id' => $orig->unit_id, 'contact_id' => $orig->contact_id, 'invoice_id' => $invoice->id, 'source_payment_id' => $rev->id,
                        'created_by' => auth()->id(), 'posted_on' => today()->toDateString(), 'direction' => 'out', 'category' => 'reversal',
                        'amount' => $orig->amount, 'bank_reference' => $orig->bank_reference, 'description' => 'إلغاء السند '.$r->number.' — '.$data['reason']]);
                }
                $remaining = InvoicePaymentPoster::remaining($invoice);
                $invoice->update(['status' => $remaining >= (float) $invoice->amount - 0.0001 ? 'unpaid' : ($remaining <= 0.0001 ? 'paid' : 'partially_paid')]);
            }
            $r->update(['voided_at' => now(), 'voided_by' => auth()->id(), 'void_reason' => $data['reason']]);
            return $r;
        });
        Audit::record('voided', 'quick_receipts', $record->id, 'إلغاء سند القبض '.$record->number.' بالعكس المحاسبي: '.$data['reason']);
        return redirect()->route('quick-receipt.show', $record->id)->with('success', 'تم إلغاء السند بقيود عكسية. الدفعات الأصلية محفوظة في السجل.');
    }
}
