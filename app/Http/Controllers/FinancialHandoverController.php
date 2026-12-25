<?php

namespace App\Http\Controllers;

use App\Models\{FinancialAccount, FinancialHandoverBatch, Voucher};
use App\Services\{ArabicPdf, HandoverService};
use App\Support\{PropertyAccess, Workspace};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Daily financial document handover to the accountant. Explicit confirm only; reprint never posts. */
class FinancialHandoverController extends CompanyBaseController
{
    private const ROLES = ['company_admin', 'manager', 'accountant'];

    private function guard(): void
    {
        abort_unless(in_array($this->role(), self::ROLES, true), 403, 'التسليم المالي متاح للمحاسب ومدير الشركة والمدير فقط.');
    }

    public function index(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $f = $request->validate([
            'type' => ['nullable', Rule::in(['receipt', 'disbursement'])],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'account_id' => ['nullable', 'integer', Rule::exists('financial_accounts', 'id')->where('company_id', $c)],
            'q' => ['nullable', 'string', 'max:100'], 'include_all' => ['nullable', 'boolean'],
        ]);
        $company = Workspace::company();
        if (empty($f['to'])) $f['to'] = now(HandoverService::timezone($company))->toDateString();

        $user = auth()->user();
        $base = HandoverService::eligibleQuery($c, $f, $user);
        $sumRows = (clone $base)->reorder()->selectRaw('voucher_type, COALESCE(SUM(amount),0) s, COUNT(*) n')->groupBy('voucher_type')->get()->keyBy('voucher_type');
        $pendingTotals = [
            'receipt' => round((float) ($sumRows['receipt']->s ?? 0), 3), 'receipt_n' => (int) ($sumRows['receipt']->n ?? 0),
            'disbursement' => round((float) ($sumRows['disbursement']->s ?? 0), 3), 'disbursement_n' => (int) ($sumRows['disbursement']->n ?? 0),
            'currency' => $company->currency ?: 'SAR',
        ];
        $vouchers = (clone $base)->with('account:id,name,currency')->orderBy('voucher_date')->orderBy('id')->paginate(40)->withQueryString();
        $olderCount = HandoverService::olderUnhandedCount($c, $f, $user);
        $batches = FinancialHandoverBatch::where('company_id', $c)
            ->with(['items:id,batch_id,amount,voucher_type', 'creator:id,name', 'confirmer:id,name'])
            ->orderByDesc('id')->limit(25)->get();
        $accounts = FinancialAccount::where('company_id', $c)->where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $defaultDate = $f['to'];
        return view('handover.index', compact('f', 'pendingTotals', 'vouchers', 'olderCount', 'batches', 'accounts', 'defaultDate', 'company'));
    }

    public function store(Request $request)
    {
        $this->guard();
        $c = $this->companyId();
        $data = $request->validate([
            'voucher_ids' => ['required', 'array', 'min:1', 'max:2000'],
            'voucher_ids.*' => ['integer'],
            'handover_date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $ids = array_values(array_unique(array_map('intval', $data['voucher_ids'])));
        $batch = HandoverService::createBatch($c, $ids, $data['handover_date'], $data['notes'] ?? null, auth()->user());
        return redirect()->route('handover.show', $batch->id)->with('success', 'تم إعداد الدفعة رقم '.$batch->reference.'. لم يتم تأكيد التسليم بعد — التسليم النهائي يتطلب ضغط «تأكيد التسليم».');
    }

    public function show(Request $request, int $batch)
    {
        $this->guard();
        $b = $this->loadBatch($batch);
        return response()->view('handover.show', ['batch' => $b, 'totals' => $b->totals(), 'company' => Workspace::company()])
            ->header('Cache-Control', 'private, no-store, max-age=0');
    }

    public function confirm(int $batch)
    {
        $this->guard();
        $b = HandoverService::confirmBatch($this->companyId(), $batch, auth()->user());
        return redirect()->route('handover.show', $b->id)->with('success', 'تم تأكيد التسليم للمحاسب وتسجيله بالمستخدم والتاريخ.');
    }

    public function pdf(int $batch)
    {
        $this->guard();
        $b = $this->loadBatch($batch);
        $html = view('handover.pdf', ['batch' => $b, 'totals' => $b->totals(), 'company' => Workspace::company()])->render();
        return ArabicPdf::download($html, $b->reference.'.pdf', 'دفعة تسليم '.$b->reference);
    }

    public function export(int $batch)
    {
        $this->guard();
        $b = $this->loadBatch($batch);
        return response()->streamDownload(function () use ($b) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['مرجع الدفعة', $b->reference, 'التاريخ', $b->handover_date?->format('Y-m-d'), 'الحالة', FinancialHandoverBatch::STATUS_LABELS[$b->status] ?? $b->status, 'العملة', $b->currency]);
            fputcsv($f, []);
            fputcsv($f, ['رقم السند', 'المرجع الخارجي', 'تاريخ السند', 'نوع السند', 'الطرف', 'البيان', 'المبلغ', 'حالة السند الحالية']);
            foreach ($b->items as $item) {
                fputcsv($f, [$item->number, $item->external_ref, $item->voucher_date?->format('Y-m-d'), Voucher::TYPE_LABELS[$item->voucher_type] ?? $item->voucher_type,
                    $item->party_name, $item->description, $item->amount, Voucher::STATUS_LABELS[$item->voucher?->status] ?? $item->voucher?->status]);
            }
            $t = $b->totals();
            fputcsv($f, ['إجمالي القبض', '', '', '', '', '', $t['receipt']]);
            fputcsv($f, ['إجمالي الصرف', '', '', '', '', '', $t['disbursement']]);
            fputcsv($f, ['الصافي', '', '', '', '', '', $t['net'], $b->currency]);
            fclose($f);
        }, $b->reference.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function loadBatch(int $id): FinancialHandoverBatch
    {
        $b = FinancialHandoverBatch::where('company_id', $this->companyId())
            ->with(['items' => fn ($q) => $q->orderBy('id'), 'items.voucher:id,status,property_id', 'creator:id,name', 'confirmer:id,name'])->findOrFail($id);
        if (($user = auth()->user()) && PropertyAccess::restricted($user)) {
            $granted = PropertyAccess::grantedPropertyIds($user);
            foreach ($b->items as $item) {
                $pid = $item->voucher?->property_id;
                if ($pid !== null) abort_unless(in_array((int) $pid, $granted, true), 404);
            }
        }
        return $b;
    }
}
