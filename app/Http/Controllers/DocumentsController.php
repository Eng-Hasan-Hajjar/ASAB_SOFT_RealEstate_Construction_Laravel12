<?php

namespace App\Http\Controllers;

use App\Models\{Contact, Invoice, LedgerEntry, Meter, Payment, Property, Unit, Lease};
use App\Services\ArabicPdf;
use App\Support\PropertyAccess;
use Illuminate\Http\Request;

/**
 * V10-F03 — Professional documents & reporting.
 *
 * Every document is a read-only projection of records that already exist:
 * printing, previewing or re-downloading a receipt NEVER creates a payment,
 * a posting or any other financial side effect. All lookups are scoped to the
 * caller's company (and to property grants where applicable), so a document of
 * another tenant is a plain 404.
 */
class DocumentsController extends CompanyBaseController
{
    private const FINANCE_ROLES = ['company_admin', 'manager', 'accountant'];

    private function financeOnly(): void
    {
        abort_unless(in_array($this->role(), self::FINANCE_ROLES, true), 403, 'هذا المستند مالي ومتاح لذوي الصلاحية فقط.');
    }

    /** Render a document view as a print page, or stream/download it as PDF. */
    private function document(Request $request, string $view, array $data, string $title, string $filename)
    {
        $data['pdfMode'] = $request->boolean('pdf');
        $data['title'] = $title;
        if (empty($data['shareText']) && !empty($data['company'])) {
            $data['shareText'] = $title."\n".'الشركة: '.$data['company']->name;
        }
        if ($data['pdfMode']) {
            $html = view($view, $data)->render();
            return ArabicPdf::download($html, $filename.'.pdf', $title);
        }
        return response()->view($view, $data)->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** سند قبض — Receipt voucher for a recorded invoice payment. */
    public function receipt(Request $request, int $payment)
    {
        $this->financeOnly();
        $companyId = $this->companyId();
        $record = Payment::where('company_id', $companyId)
            ->with(['invoice.contact', 'invoice.lease.unit.property', 'ledgerEntry.account', 'quickReceipt'])
            ->findOrFail($payment);
        $this->assertPropertyVisible($record->invoice?->lease?->unit?->property_id); // V11-P3 privacy
        $lease = $record->invoice?->lease;
        $data = [
            'company' => \App\Support\Workspace::company(),
            'payment' => $record,
            'invoice' => $record->invoice,
            'lease' => $lease,
            'unit' => $lease?->unit,
            'property' => $lease?->unit?->property,
            'contact' => $record->invoice?->contact,
            'account' => $record->ledgerEntry?->account,
            'externalRef' => $record->quickReceipt?->external_ref,
            'number' => 'RC-'.$companyId.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
            'receiver' => $record->ledgerEntry?->created_by ? \App\Models\User::find($record->ledgerEntry->created_by)?->name : null,
        ];
        $data['shareText'] = 'سند قبض رقم '.$data['number']."\n".'الشركة: '.$data['company']?->name."\n".'المستأجر: '.$data['contact']?->name."\n"
            .'التاريخ: '.$record->paid_on."\n".'المبلغ: '.$data['company']?->money($record->amount);
        return $this->document($request, 'documents.receipt', $data, 'سند قبض '.$data['number'], 'receipt-'.$record->id);
    }

    /** سند صرف — Payment voucher for an outgoing ledger entry. */
    public function voucher(Request $request, int $entry)
    {
        $this->financeOnly();
        $companyId = $this->companyId();
        $record = LedgerEntry::where('company_id', $companyId)->where('direction', 'out')
            ->with(['account', 'property', 'unit', 'contact'])->findOrFail($entry);
        $this->assertPropertyVisible($record->property_id); // V11-P3 privacy
        $data = [
            'company' => \App\Support\Workspace::company(),
            'entry' => $record,
            'account' => $record->account,
            'property' => $record->property,
            'unit' => $record->unit,
            'contact' => $record->contact,
            'number' => 'PV-'.$companyId.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
            'externalRef' => $record->voucher_number,
        ];
        $data['shareText'] = 'سند صرف رقم '.$data['number']."\n".'الشركة: '.$data['company']?->name."\n"
            .'التاريخ: '.$record->posted_on?->toDateString()."\n".'المبلغ: '.$data['company']?->money($record->amount);
        return $this->document($request, 'documents.voucher', $data, 'سند صرف '.$data['number'], 'voucher-'.$record->id);
    }

    /** كشف حساب مستأجر — Tenant statement of account for a period. */
    public function statement(Request $request, int $contact)
    {
        $this->financeOnly();
        $companyId = $this->companyId();
        $record = Contact::where('company_id', $companyId)->findOrFail($contact);
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $data['from'] ?? now()->startOfYear()->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        $invoices = Invoice::where('company_id', $companyId)->where('contact_id', $record->id)
            ->whereBetween('issued_on', [$from, $to])
            ->with(['payments', 'lease.unit.property'])->orderBy('issued_on')->orderBy('id')->get();
        // V11-P3 privacy: a property-scoped user sees only lines of granted properties, and nothing at all otherwise.
        if (($ids = $this->restrictedPropertyIds()) !== null) {
            $invoices = $invoices->filter(fn ($i) => in_array((int) $i->lease?->unit?->property_id, $ids, true))->values();
            abort_if($invoices->isEmpty() && !Lease::where('company_id', $companyId)->where('contact_id', $record->id)->whereHas('unit', fn ($u) => $u->whereIn('property_id', $ids))->exists(), 404);
        }
        $payments = Payment::where('company_id', $companyId)
            ->whereIn('invoice_id', $invoices->pluck('id'))
            ->whereBetween('paid_on', [$from, $to])->orderBy('paid_on')->orderBy('id')->get();

        $data = [
            'company' => \App\Support\Workspace::company(),
            'contact' => $record,
            'from' => $from,
            'to' => $to,
            'invoices' => $invoices,
            'payments' => $payments,
            'totalInvoiced' => (float) $invoices->sum('amount'),
            'totalPaid' => (float) $invoices->sum(fn ($i) => $i->payments->sum('amount')),
            'number' => 'ST-'.$companyId.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
        ];
        $data['balance'] = max(0, round($data['totalInvoiced'] - $data['totalPaid'], 3));
        return $this->document($request, 'documents.statement', $data, 'كشف حساب '.$record->name, 'statement-'.$record->id);
    }

    /** تقرير عقار — Property report (units, occupancy, collection). */
    public function property(Request $request, int $property)
    {
        $companyId = $this->companyId();
        $user = auth()->user();
        $record = PropertyAccess::scopeProperties(Property::where('company_id', $companyId), $user)->findOrFail($property);
        $units = PropertyAccess::scopeByPropertyId(Unit::where('company_id', $companyId)->where('property_id', $record->id), $user)
            ->withOccupancy()->orderBy('floor')->orderBy('code')->get();

        $unitIds = $units->pluck('id');
        $activeLeases = Lease::where('company_id', $companyId)->whereIn('unit_id', $unitIds)->current()->count();
        $openInvoices = Invoice::where('company_id', $companyId)->where('status', '!=', 'paid')
            ->whereIn('lease_id', Lease::where('company_id', $companyId)->whereIn('unit_id', $unitIds)->select('id'))->count();

        $counts = ['occupied' => 0, 'available' => 0, 'reserved' => 0, 'maintenance' => 0, 'inactive' => 0, 'unknown' => 0];
        foreach ($units as $unit) $counts[$unit->occupancy_status] = ($counts[$unit->occupancy_status] ?? 0) + 1;

        $data = [
            'company' => \App\Support\Workspace::company(),
            'property' => $record,
            'units' => $units,
            'counts' => $counts,
            'activeLeases' => $activeLeases,
            'openInvoices' => $openInvoices,
            'canViewRent' => PropertyAccess::canViewPrice($user, $record->id, 'rent'),
            'number' => 'PR-'.$companyId.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
        ];
        return $this->document($request, 'documents.property', $data, 'تقرير عقار '.$record->name, 'property-'.$record->id);
    }

    /** تقرير وحدة — Unit report (lease, invoices, meters). */
    public function unit(Request $request, int $unit)
    {
        $companyId = $this->companyId();
        $user = auth()->user();
        $record = PropertyAccess::scopeByPropertyId(Unit::where('company_id', $companyId), $user)
            ->withOccupancy()->with(['property', 'currentLeases.contact'])->findOrFail($unit);
        abort_unless(PropertyAccess::canViewProperty($user, $record->property_id), 403);

        $invoices = Invoice::where('company_id', $companyId)
            ->whereIn('lease_id', Lease::where('company_id', $companyId)->where('unit_id', $record->id)->select('id'))
            ->with('payments')->orderByDesc('issued_on')->limit(24)->get();
        $meters = Meter::where('company_id', $companyId)->where('unit_id', $record->id)
            ->with(['readings' => fn ($q) => $q->orderByDesc('reading_date')->limit(5)])->get();

        $data = [
            'company' => \App\Support\Workspace::company(),
            'unit' => $record,
            'property' => $record->property,
            'lease' => $record->currentLeases->first(),
            'invoices' => $invoices,
            'meters' => $meters,
            'canViewRent' => PropertyAccess::canViewPrice($user, $record->property_id, 'rent'),
            'number' => 'UN-'.$companyId.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
        ];
        return $this->document($request, 'documents.unit', $data, 'تقرير وحدة '.$record->code, 'unit-'.$record->id);
    }

    /** طباعة عقد إيجار. */
    public function lease(Request $request, int $lease)
    {
        $this->financeOnly();
        $companyId = $this->companyId();
        $record = Lease::where('company_id', $companyId)->with(['unit.property', 'contact', 'contractSnapshot', 'owner', 'commissions', 'securityDeposits', 'installments'])->findOrFail($lease);
        $this->assertPropertyVisible($record->unit?->property_id); // V11-P3 privacy
        $data = [
            'company' => \App\Support\Workspace::company(),
            'lease' => $record,
            'unit' => $record->unit,
            'property' => $record->unit?->property,
            'contact' => $record->contact,
            'number' => $record->contract_number,
        ];
        return $this->document($request, 'documents.lease', $data, 'عقد إيجار '.$record->contract_number, 'lease-'.$record->id);
    }

    /** طباعة فاتورة. */
    public function invoice(Request $request, int $invoice)
    {
        $this->financeOnly();
        $companyId = $this->companyId();
        $record = Invoice::where('company_id', $companyId)
            ->with(['contact', 'lease.unit.property', 'payments'])->findOrFail($invoice);
        $this->assertPropertyVisible($record->lease?->unit?->property_id); // V11-P3 privacy
        $data = [
            'company' => \App\Support\Workspace::company(),
            'invoice' => $record,
            'contact' => $record->contact,
            'lease' => $record->lease,
            'unit' => $record->lease?->unit,
            'property' => $record->lease?->unit?->property,
            'number' => $record->number,
        ];
        return $this->document($request, 'documents.invoice', $data, 'مطالبة مالية '.$record->number, 'invoice-'.$record->id);
    }

    /** تقرير عداد — Meter consumption report for a period. */
    public function meter(Request $request, int $meter)
    {
        $companyId = $this->companyId();
        $user = auth()->user();
        $record = Meter::where('company_id', $companyId)->with(['property', 'unit'])->findOrFail($meter);
        abort_unless(PropertyAccess::canViewProperty($user, $record->property_id), 403);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = $data['from'] ?? now()->startOfMonth()->toDateString();
        $to = $data['to'] ?? now()->toDateString();

        $readings = $record->readings()->whereBetween('reading_date', [$from, $to])
            ->orderBy('reading_date')->orderBy('id')->get();

        $data = [
            'company' => \App\Support\Workspace::company(),
            'meter' => $record,
            'property' => $record->property,
            'unit' => $record->unit,
            'from' => $from,
            'to' => $to,
            'readings' => $readings,
            'totalConsumption' => (float) $readings->sum(fn ($r) => (float) ($r->consumption ?? 0)),
            'number' => 'MT-'.$companyId.'-'.str_pad((string) $record->id, 6, '0', STR_PAD_LEFT),
        ];
        return $this->document($request, 'documents.meter', $data, 'تقرير عداد '.$record->meter_number, 'meter-'.$record->id);
    }
}
