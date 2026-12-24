<?php
namespace App\Http\Controllers;

use App\Models\{Payment, PrintTemplate, QuickReceipt};
use App\Services\Audit;
use App\Support\{ArabicAmount, PaymentMethods, PropertyAccess, Workspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * V11-F38–F42 — printing onto PRE-PRINTED receipt paper.
 *
 * A template stores the paper size and the position (mm, from the paper's top-right corner, since
 * the forms are Arabic/RTL) of each variable field. The print page outputs ONLY those values at
 * those positions with @page set to the paper size — no background, logo or borders — so it lands
 * on the printed form. A calibration page prints a millimetre grid plus field boxes on blank paper
 * to align a template. Printing is read-only: it never creates a payment or a posting (F43/F12).
 */
class PrintTemplateController extends CompanyBaseController
{
    private function manager(): void { abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403); }
    private function finance(): void { abort_unless(in_array($this->role(), ['company_admin', 'manager', 'accountant'], true), 403); }

    private function rules(): array
    {
        $r = ['name' => ['required', 'string', 'max:100'], 'paper_width_mm' => ['required', 'numeric', 'min:50', 'max:420'],
            'paper_height_mm' => ['required', 'numeric', 'min:50', 'max:600'], 'offset_x_mm' => ['required', 'numeric', 'min:-30', 'max:30'],
            'offset_y_mm' => ['required', 'numeric', 'min:-30', 'max:30'], 'font_size_pt' => ['required', 'numeric', 'min:7', 'max:24'],
            'is_default' => ['nullable', 'boolean'], 'fields' => ['required', 'array']];
        foreach (array_keys(PrintTemplate::fieldLabels()) as $k) {
            $r["fields.$k.on"] = ['nullable', 'boolean'];
            $r["fields.$k.x"] = ['required', 'numeric', 'min:0', 'max:420'];
            $r["fields.$k.y"] = ['required', 'numeric', 'min:0', 'max:600'];
            $r["fields.$k.w"] = ['required', 'numeric', 'min:5', 'max:420'];
        }
        return $r;
    }

    private function payload(Request $request): array
    {
        $data = $request->validate($this->rules());
        $fields = [];
        foreach (array_keys(PrintTemplate::fieldLabels()) as $k) {
            $f = $data['fields'][$k];
            $fields[$k] = ['on' => (bool) ($f['on'] ?? false), 'x' => round((float) $f['x'], 1), 'y' => round((float) $f['y'], 1), 'w' => round((float) $f['w'], 1)];
        }
        return ['name' => $data['name'], 'paper_width_mm' => $data['paper_width_mm'], 'paper_height_mm' => $data['paper_height_mm'],
            'offset_x_mm' => $data['offset_x_mm'], 'offset_y_mm' => $data['offset_y_mm'], 'font_size_pt' => $data['font_size_pt'],
            'fields' => $fields, 'is_default' => $request->boolean('is_default')];
    }

    public function edit(?int $template = null)
    {
        $this->manager();
        $record = $template ? PrintTemplate::where('company_id', $this->companyId())->findOrFail($template)
            : new PrintTemplate(['name' => 'سند قبض مطبوع مسبقاً', 'paper_width_mm' => 210, 'paper_height_mm' => 148, 'offset_x_mm' => 0, 'offset_y_mm' => 0, 'font_size_pt' => 12, 'fields' => PrintTemplate::defaultFields()]);
        return view('settings.print-template', ['record' => $record, 'labels' => PrintTemplate::fieldLabels()]);
    }

    public function store(Request $request)
    {
        $this->manager();
        $c = $this->companyId();
        $data = $this->payload($request);
        $t = DB::transaction(function () use ($c, $data) {
            if ($data['is_default'] || !PrintTemplate::where('company_id', $c)->exists()) {
                PrintTemplate::where('company_id', $c)->update(['is_default' => false]);
                $data['is_default'] = true;
            }
            return PrintTemplate::create($data + ['company_id' => $c, 'document_type' => 'receipt']);
        });
        Audit::record('created', 'print_templates', $t->id, 'إضافة قالب طباعة '.$t->name);
        return redirect()->route('print-templates.edit', $t->id)->with('success', 'تم حفظ القالب. اطبع صفحة المعايرة على ورقة بيضاء وطابقها مع النموذج.');
    }

    public function update(Request $request, int $template)
    {
        $this->manager();
        $c = $this->companyId();
        $t = PrintTemplate::where('company_id', $c)->findOrFail($template);
        $data = $this->payload($request);
        DB::transaction(function () use ($c, $t, $data) {
            if ($data['is_default']) PrintTemplate::where('company_id', $c)->whereKeyNot($t->id)->update(['is_default' => false]);
            $t->update($data);
        });
        Audit::record('updated', 'print_templates', $t->id, 'تعديل قالب طباعة '.$t->name);
        return back()->with('success', 'تم حفظ القالب.');
    }

    public function destroy(int $template)
    {
        $this->manager();
        $t = PrintTemplate::where('company_id', $this->companyId())->findOrFail($template);
        $t->delete();
        Audit::record('deleted', 'print_templates', $template, 'حذف قالب طباعة');
        return redirect()->route('settings.index', ['tab' => 'printing'])->with('success', 'تم حذف القالب.');
    }

    private function template(Request $request): PrintTemplate
    {
        $q = PrintTemplate::where('company_id', $this->companyId());
        $t = $request->filled('template') ? (clone $q)->find((int) $request->query('template')) : null;
        $t ??= (clone $q)->orderByDesc('is_default')->orderBy('id')->first();
        // No company template yet: use the built-in A5 layout (adjustable later in Settings).
        return $t ?? new PrintTemplate(['name' => 'الافتراضي (A5)', 'paper_width_mm' => 210, 'paper_height_mm' => 148, 'offset_x_mm' => 0,
            'offset_y_mm' => 0, 'font_size_pt' => 12, 'fields' => PrintTemplate::defaultFields()]);
    }

    public function calibrate(Request $request, int $template)
    {
        $this->manager();
        $t = PrintTemplate::where('company_id', $this->companyId())->findOrFail($template);
        $values = [];
        foreach (PrintTemplate::fieldLabels() as $k => $label) $values[$k] = $label;
        return view('documents.preprinted', ['template' => $t, 'values' => $values, 'calibration' => true]);
    }

    /** Pre-printed print of a quick receipt. */
    public function quickReceipt(Request $request, int $receipt)
    {
        $this->finance();
        $c = $this->companyId();
        $r = QuickReceipt::where('company_id', $c)->with(['payments.invoice.lease.unit.property', 'contact', 'lease.unit.property', 'creator'])->findOrFail($receipt);
        $user = auth()->user();
        if (PropertyAccess::restricted($user)) {
            $granted = PropertyAccess::grantedPropertyIds($user);
            abort_unless($r->payments->every(fn ($p) => in_array($p->invoice?->lease?->unit?->property_id, $granted, true)), 404);
        }
        $company = Workspace::company();
        $lease = $r->lease ?? $r->payments->first()?->invoice?->lease;
        $values = [
            'number' => $r->number, 'date' => $r->paid_on?->format('Y-m-d'), 'payer' => $r->contact?->name,
            'amount' => number_format((float) $r->amount, $company->currency === 'BHD' ? 3 : 2), 'amount_words' => ArabicAmount::money($r->amount, $company->currency),
            'method' => PaymentMethods::label($c, $r->method), 'reference' => $r->reference,
            'invoices' => $r->payments->whereNull('reverses_payment_id')->pluck('invoice.number')->filter()->implode('، '),
            'unit' => $lease ? trim(($lease->unit?->property?->name ?? '').' / '.($lease->unit?->code ?? '')) : null,
            'contract' => $lease?->contract_number, 'receiver' => $r->creator?->name,
        ];
        return response()->view('documents.preprinted', ['template' => $this->template($request), 'values' => $values, 'calibration' => false, 'voided' => $r->isVoided()])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    /** Pre-printed print of a single invoice payment (receipts recorded from the invoice page). */
    public function payment(Request $request, int $payment)
    {
        $this->finance();
        $c = $this->companyId();
        $p = Payment::where('company_id', $c)->with(['invoice.contact', 'invoice.lease.unit.property'])->findOrFail($payment);
        $user = auth()->user();
        if (PropertyAccess::restricted($user)) abort_unless(in_array($p->invoice?->lease?->unit?->property_id, PropertyAccess::grantedPropertyIds($user), true), 404);
        $company = Workspace::company();
        $lease = $p->invoice?->lease;
        $values = [
            'number' => 'RC-'.$c.'-'.str_pad((string) $p->id, 6, '0', STR_PAD_LEFT), 'date' => (string) $p->paid_on, 'payer' => $p->invoice?->contact?->name,
            'amount' => number_format((float) $p->amount, $company->currency === 'BHD' ? 3 : 2), 'amount_words' => ArabicAmount::money(abs((float) $p->amount), $company->currency),
            'method' => PaymentMethods::label($c, $p->method), 'reference' => $p->reference, 'invoices' => $p->invoice?->number,
            'unit' => $lease ? trim(($lease->unit?->property?->name ?? '').' / '.($lease->unit?->code ?? '')) : null,
            'contract' => $lease?->contract_number, 'receiver' => \App\Models\User::find($p->created_by)?->name,
        ];
        return response()->view('documents.preprinted', ['template' => $this->template($request), 'values' => $values, 'calibration' => false, 'voided' => false])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
