<?php
namespace App\Http\Controllers;

use App\Models\{BrokerageCommission, DepositDeduction, Lease, MaintenanceTicket, SecurityDeposit, Unit};
use App\Services\Audit;
use App\Support\{PropertyScope, Workspace};
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V13 — brokerage commissions (السعي) and refundable security deposits (التأمين).
 * Both are kept OUT of lease rent and invoices. Paid / received / refunded amounts are read from
 * posted vouchers only; deposit deductions need an explicit, documented management decision.
 */
class CommissionDepositController extends CompanyBaseController
{
    private function guard(): void
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager', 'accountant'], true), 403, 'متاح للمحاسب والإدارة فقط.');
    }

    private function manager(): void
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'هذا القرار للإدارة فقط.');
    }

    private function scope(string $model): Builder
    {
        $q = $model::where('company_id', $this->companyId());
        if (($ids = $this->restrictedPropertyIds()) !== null) $q->whereIn('property_id', $ids);
        return $q;
    }

    /** Validates and resolves property/unit/lease links consistently (unit ⊂ property, lease ⊂ unit). */
    private function links(array $data): array
    {
        $c = $this->companyId();
        if (!empty($data['lease_id'])) {
            $lease = Lease::where('company_id', $c)->with('unit')->findOrFail($data['lease_id']);
            if (!empty($data['unit_id']) && (int) $data['unit_id'] !== (int) $lease->unit_id) throw ValidationException::withMessages(['lease_id' => 'العقد لا يخص الوحدة المحددة.']);
            $data['unit_id'] = $lease->unit_id; $data['contact_id'] = $data['contact_id'] ?? $lease->contact_id;
        }
        if (!empty($data['unit_id'])) {
            $unit = Unit::where('company_id', $c)->findOrFail($data['unit_id']);
            if (!empty($data['property_id']) && (int) $unit->property_id !== (int) $data['property_id']) throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع العقار المحدد.']);
            $data['property_id'] = $unit->property_id;
        }
        if (($ids = $this->restrictedPropertyIds()) !== null && (empty($data['property_id']) || !in_array((int) $data['property_id'], $ids, true))) {
            throw ValidationException::withMessages(['property_id' => 'اختر عقاراً ضمن صلاحيتك.']);
        }
        return $data;
    }

    private function nextNumber(string $model, string $prefix): string
    {
        $c = $this->companyId();
        $n = $model::where('company_id', $c)->count() + 1;
        do { $number = $prefix.'-'.str_pad((string) $n++, 5, '0', STR_PAD_LEFT); } while ($model::where('company_id', $c)->where('number', $number)->exists());
        return $number;
    }

    private function common(int $c): array
    {
        return [
            'contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('company_id', $c)],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'lease_id' => ['nullable', 'integer', Rule::exists('leases', 'id')->where('company_id', $c)],
            'payer_name' => ['required', 'string', 'max:160'], 'payer_phone' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    // ------------------------------------------------------------------ Commissions
    public function commissions(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $f = $request->validate(['status' => ['nullable', Rule::in([...array_keys(BrokerageCommission::STATUS_LABELS), 'open', 'overdue'])],
            'property_id' => ['nullable', 'integer'], 'unit_id' => ['nullable', 'integer'], 'lease_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $q = $this->scope(BrokerageCommission::class)->with(['property:id,name', 'unit:id,code', 'lease:id,contract_number'])
            ->withSum(['vouchers as paid_sum' => fn ($v) => $v->where('voucher_type', 'receipt')->where('status', 'posted')], 'amount');
        match ($f['status'] ?? null) {
            'open' => $q->whereIn('status', ['due', 'partial']),
            'overdue' => $q->whereIn('status', ['due', 'partial'])->whereNotNull('due_on')->whereDate('due_on', '<', today()),
            null => null,
            default => $q->where('status', $f['status']),
        };
        foreach (['property_id', 'unit_id', 'lease_id'] as $k) if (!empty($f[$k])) $q->where($k, $f[$k]);
        if (!empty($f['from'])) $q->whereDate('due_on', '>=', $f['from']);
        if (!empty($f['to'])) $q->whereDate('due_on', '<=', $f['to']);
        $rows = $q->orderByDesc('id')->paginate(25)->withQueryString();
        // Commission receipts posted without a commission record still count as commission revenue.
        $unlinked = (float) \App\Models\Voucher::where('company_id', $c)->where('kind', 'commission')->where('status', 'posted')->whereNull('brokerage_commission_id')
            ->when(($ids = $this->restrictedPropertyIds()) !== null, fn ($q) => $q->whereIn('property_id', $ids))->sum('amount');
        return view('leasing.commissions', compact('rows', 'f', 'unlinked'));
    }

    public function createCommission(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $prefill = $request->validate(['lease_id' => ['nullable', 'integer']]);
        $lease = !empty($prefill['lease_id']) ? Lease::where('company_id', $c)->with('unit', 'contact')->find($prefill['lease_id']) : null;
        return view('leasing.commission-form', ['lease' => $lease, 'properties' => PropertyScope::properties($c), 'units' => PropertyScope::units($c)]);
    }

    public function storeCommission(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $data = $request->validate($this->common($c) + [
            'payer_role' => ['required', Rule::in(array_keys(BrokerageCommission::PAYER_ROLES))],
            'basis' => ['required', Rule::in(['fixed', 'percent'])],
            'percent' => ['nullable', 'required_if:basis,percent', 'numeric', 'gt:0', 'max:100'],
            'base_amount' => ['nullable', 'required_if:basis,percent', 'numeric', 'gt:0', 'decimal:0,3'],
            'amount' => ['nullable', 'required_if:basis,fixed', 'numeric', 'gt:0', 'decimal:0,3'],
            'due_on' => ['nullable', 'date_format:Y-m-d'], 'agreement_reference' => ['nullable', 'string', 'max:190'],
        ]);
        $data = $this->links($data);
        // Percent is applied to a base amount the user states; nothing is assumed (no fixed rate).
        if ($data['basis'] === 'percent') $data['amount'] = round((float) $data['base_amount'] * (float) $data['percent'] / 100, 3);
        $record = BrokerageCommission::create($data + ['company_id' => $c, 'number' => $this->nextNumber(BrokerageCommission::class, 'COM'), 'status' => 'due', 'created_by' => auth()->id()]);
        Audit::record('created', 'brokerage_commissions', $record->id, 'تسجيل سعي '.$record->number.' بمبلغ '.number_format((float) $record->amount, 3));
        return redirect()->route('commissions.show', $record->id)->with('success', 'سُجل استحقاق السعي منفصلاً عن الإيجار. سجّل القبض بسند قبض مباشر.');
    }

    public function showCommission(int $commission)
    {
        $this->guard();
        $record = $this->scope(BrokerageCommission::class)->with(['property', 'unit', 'lease', 'contact', 'vouchers' => fn ($q) => $q->orderBy('id')])->findOrFail($commission);
        return view('leasing.commission-show', compact('record'));
    }

    public function cancelCommission(Request $request, int $commission)
    {
        $this->manager();
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $record = DB::transaction(function () use ($commission, $data) {
            $r = $this->scope(BrokerageCommission::class)->lockForUpdate()->findOrFail($commission);
            if ($r->paidAmount() > 0) throw ValidationException::withMessages(['reason' => 'على العمولة سندات قبض مرحّلة؛ ألغِ السندات بقيد عكسي أولاً.']);
            $r->update(['status' => 'cancelled', 'cancelled_by' => auth()->id(), 'cancelled_at' => now(), 'cancel_reason' => $data['reason']]);
            return $r;
        });
        Audit::record('cancelled', 'brokerage_commissions', $record->id, 'إلغاء استحقاق سعي '.$record->number.': '.$data['reason']);
        return back()->with('success', 'أُلغي استحقاق العمولة.');
    }

    // ------------------------------------------------------------------ Security deposits
    public function deposits(Request $request)
    {
        $this->guard();
        $f = $request->validate(['status' => ['nullable', Rule::in([...array_keys(SecurityDeposit::STATUS_LABELS), 'open', 'needs_settlement'])],
            'property_id' => ['nullable', 'integer'], 'unit_id' => ['nullable', 'integer'], 'lease_id' => ['nullable', 'integer'], 'holder' => ['nullable', Rule::in(array_keys(SecurityDeposit::HOLDERS))]]);
        $q = $this->scope(SecurityDeposit::class)->with(['property:id,name', 'unit:id,code', 'lease:id,contract_number,status,ends_on']);
        match ($f['status'] ?? null) {
            'open' => $q->whereIn('status', ['held', 'partially_refunded']),
            // Held by the company while its lease is no longer running → needs a documented settlement.
            'needs_settlement' => $q->whereIn('status', ['held', 'partially_refunded'])->whereHas('lease', fn ($l) => $l->whereIn('status', ['ended', 'cancelled'])->orWhereDate('ends_on', '<', today())),
            null => null,
            default => $q->where('status', $f['status']),
        };
        foreach (['property_id', 'unit_id', 'lease_id', 'holder'] as $k) if (!empty($f[$k])) $q->where($k, $f[$k]);
        $rows = $q->orderByDesc('id')->paginate(25)->withQueryString();
        return view('leasing.deposits', compact('rows', 'f'));
    }

    public function createDeposit(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $prefill = $request->validate(['lease_id' => ['nullable', 'integer']]);
        $lease = !empty($prefill['lease_id']) ? Lease::where('company_id', $c)->with('unit', 'contact')->find($prefill['lease_id']) : null;
        return view('leasing.deposit-form', ['lease' => $lease, 'properties' => PropertyScope::properties($c), 'units' => PropertyScope::units($c)]);
    }

    public function storeDeposit(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $data = $request->validate($this->common($c) + [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'holder' => ['required', Rule::in(array_keys(SecurityDeposit::HOLDERS))],
            'holder_name' => ['nullable', 'required_unless:holder,company', 'string', 'max:160'],
            'external_reference' => ['nullable', 'string', 'max:190'], 'refundable_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $data = $this->links($data);
        $record = SecurityDeposit::create($data + ['company_id' => $c, 'number' => $this->nextNumber(SecurityDeposit::class, 'DEP'),
            'status' => $data['holder'] === 'company' ? 'pending' : 'external', 'created_by' => auth()->id()]);
        Audit::record('created', 'security_deposits', $record->id, 'تسجيل تأمين '.$record->number.' ('.SecurityDeposit::HOLDERS[$record->holder].')');
        return redirect()->route('deposits.show', $record->id)->with('success', $record->holder === 'company'
            ? 'سُجل التأمين. سجّل استلامه بسند قبض «تأمين» ليظهر كالتزام في الحساب.'
            : 'سُجل التأمين كمرجع محفوظ لدى جهة أخرى؛ لا يدخل أرصدة الشركة.');
    }

    public function showDeposit(int $deposit)
    {
        $this->guard();
        $record = $this->scope(SecurityDeposit::class)->with(['property', 'unit', 'lease', 'contact', 'vouchers' => fn ($q) => $q->orderBy('id'), 'deductions.ticket', 'deductions.proposer', 'deductions.decider'])->findOrFail($deposit);
        $tickets = MaintenanceTicket::where('company_id', $this->companyId())->when($record->property_id, fn ($q) => $q->where('property_id', $record->property_id))->orderByDesc('id')->limit(50)->get(['id', 'reference', 'title']);
        return view('leasing.deposit-show', compact('record', 'tickets'));
    }

    public function proposeDeduction(Request $request, int $deposit)
    {
        $this->guard();
        $c = $this->companyId();
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'decimal:0,3'], 'reason' => ['required', 'string', 'min:5', 'max:500'],
            'document_reference' => ['required', 'string', 'max:190'],
            'maintenance_ticket_id' => ['nullable', 'integer', Rule::exists('maintenance_tickets', 'id')->where('company_id', $c)]]);
        $record = $this->scope(SecurityDeposit::class)->findOrFail($deposit);
        if ($record->holder !== 'company') throw ValidationException::withMessages(['amount' => 'التأمين ليس محفوظاً لدى الشركة؛ الخصم يتم لدى جهة الحفظ.']);
        $d = DepositDeduction::create($data + ['company_id' => $c, 'security_deposit_id' => $record->id, 'status' => 'proposed', 'proposed_by' => auth()->id()]);
        Audit::record('created', 'deposit_deductions', $d->id, 'اقتراح خصم من التأمين '.$record->number.' بمبلغ '.number_format((float) $d->amount, 3));
        return back()->with('success', 'سُجل اقتراح الخصم بانتظار قرار الإدارة؛ لا أثر له قبل الاعتماد.');
    }

    public function decideDeduction(Request $request, int $deposit, int $deduction)
    {
        $this->manager();
        $data = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected'])], 'decision_note' => ['required', 'string', 'min:3', 'max:500']]);
        DB::transaction(function () use ($deposit, $deduction, $data) {
            $record = $this->scope(SecurityDeposit::class)->lockForUpdate()->findOrFail($deposit);
            $d = DepositDeduction::where('company_id', $record->company_id)->where('security_deposit_id', $record->id)->lockForUpdate()->findOrFail($deduction);
            if ($d->status !== 'proposed') throw ValidationException::withMessages(['decision' => 'تم البت في هذا الخصم مسبقاً.']);
            if ((int) $d->proposed_by === (int) auth()->id()) throw ValidationException::withMessages(['decision' => 'لا يعتمد مقترح الخصم اقتراحه بنفسه.']);
            if ($data['decision'] === 'approved' && (float) $d->amount > $record->heldBalance() + 0.0004) throw ValidationException::withMessages(['decision' => 'الخصم يتجاوز رصيد التأمين المحفوظ.']);
            $d->update(['status' => $data['decision'], 'decided_by' => auth()->id(), 'decided_at' => now(), 'decision_note' => $data['decision_note']]);
            $record->refreshStatus();
        });
        Audit::record($data['decision'], 'deposit_deductions', $deduction, 'قرار خصم التأمين: '.$data['decision'].' — '.$data['decision_note']);
        return back()->with('success', 'تم تسجيل القرار. الخصم المعتمد يخفض رصيد الالتزام ولا يُسجل إيراداً أو مصروفاً تلقائياً (قرار محاسبي معلّق).');
    }

    public function settleDeposit(Request $request, int $deposit)
    {
        $this->manager();
        $data = $request->validate(['note' => ['required', 'string', 'min:5', 'max:500']]);
        $record = DB::transaction(function () use ($deposit, $data) {
            $r = $this->scope(SecurityDeposit::class)->lockForUpdate()->findOrFail($deposit);
            if ($r->holder === 'company' && $r->heldBalance() > 0.0004) throw ValidationException::withMessages(['note' => 'لا يزال رصيد محفوظ ('.number_format($r->heldBalance(), 3).'). رُدّه بسند صرف أو اعتمد خصماً موثقاً قبل التسوية النهائية.']);
            $r->update(['status' => 'settled', 'notes' => trim(($r->notes ? $r->notes."\n" : '').'تسوية نهائية: '.$data['note'])]);
            return $r;
        });
        Audit::record('settled', 'security_deposits', $record->id, 'تسوية نهائية للتأمين '.$record->number);
        return back()->with('success', 'تمت التسوية النهائية للتأمين.');
    }
}
