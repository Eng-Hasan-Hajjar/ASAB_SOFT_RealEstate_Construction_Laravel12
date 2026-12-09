<?php
namespace App\Support;

use App\Models\ReferenceValue;

/**
 * V13 — catalogue of direct voucher kinds and their accounting treatment.
 *
 * treatment decides the ledger category (see FinanceClassification) and therefore whether the money
 * is revenue, a refundable liability, owner trust money, or an operating expense. "Rent" is not a
 * direct receipt kind: rent is collected against dues through the quick receipt so the invoice /
 * installment balance is updated exactly once (no parallel rent path, no double counting).
 */
final class VoucherKinds
{
    /** key => [label, treatment, ledger category, needs (array of link requirements), hint] */
    public const RECEIPTS = [
        'commission' => ['سعي / عمولة وساطة', 'revenue', 'commission', [], 'لا يُضاف لقيمة الإيجار ولا يُحسب ضمن إيرادات الإيجار.'],
        'security_deposit' => ['تأمين / ضمان قابل للاسترداد', 'liability_deposit', 'deposit', ['security_deposit'], 'التزام قابل للرد على الشركة، وليس إيراداً.'],
        'owner_collection' => ['مبلغ محصّل نيابة عن مالك', 'owner_trust', 'owner_trust', ['owner'], 'أمانة لحساب المالك؛ لا يُعد إيراداً للشركة.'],
        'service_fee' => ['رسوم خدمة / إيراد تشغيلي', 'revenue', 'service_fee', [], 'إيراد تشغيلي للشركة.'],
        'other_income' => ['إيراد آخر معتمد', 'revenue', 'other_income', [], 'إيراد غير إيجاري؛ صف سببه بوضوح.'],
        'advance_payment' => ['دفعة مقدمة / رصيد دائن', 'liability_advance', 'advance', ['advance_policy'], 'التزام حتى تسويته مع مستحق لاحق؛ متاح فقط إذا فعّلت الإدارة سياسة الدفعات المقدمة.'],
    ];

    public const DISBURSEMENTS = [
        'maintenance' => ['صيانة', 'expense', 'maintenance', ['location_expected'], ''],
        'electricity' => ['كهرباء', 'expense', 'electricity', ['location_expected'], 'المبلغ المدفوع فعلياً؛ تقدير العداد (استهلاك × تعرفة) لا يُعد مصروفاً.'],
        'water' => ['ماء', 'expense', 'water', ['location_expected'], 'المبلغ المدفوع فعلياً؛ تقدير العداد لا يُعد مصروفاً.'],
        'cleaning' => ['نظافة', 'expense', 'cleaning', [], ''],
        'security_guard' => ['حراسة', 'expense', 'security_guard', [], ''],
        'salary' => ['رواتب', 'expense', 'salary', [], ''],
        'wages' => ['أجور', 'expense', 'wages', [], ''],
        'materials' => ['مواد', 'expense', 'materials', [], ''],
        'services' => ['خدمات', 'expense', 'services', [], ''],
        'government_services' => ['خدمات حكومية', 'expense', 'government_services', [], ''],
        'purchases' => ['مشتريات تشغيلية', 'expense', 'purchases', [], ''],
        'office' => ['مصروف مكتب', 'expense', 'office', [], 'مصروف عام للشركة عادةً بلا عقار.'],
        'commission_paid' => ['عمولة مصروفة لطرف', 'expense', 'commission_paid', [], ''],
        'deposit_refund' => ['رد تأمين', 'deposit_settlement', 'deposit_refund', ['security_deposit'], 'تسوية التزام التأمين وليس مصروف تشغيل.'],
        'receipt_refund' => ['رد مبلغ مقبوض', 'refund', 'refund', [], 'رد مبلغ قُبض سابقاً (غير التأمين).'],
        'owner_payout' => ['تسليم مبالغ للمالك', 'owner_payout', 'owner_payout', ['owner'], 'تسليم أمانة المالك؛ ليس مصروفاً للشركة.'],
        'other' => ['مصروف آخر', 'expense', 'other', [], ''],
    ];

    /** Company-defined extra expense categories (Settings → reference values, list "vouchers.expense"). */
    public static function customExpenses(?int $companyId): array
    {
        if (!$companyId || !\Illuminate\Support\Facades\Schema::hasTable('reference_values')) return [];
        return ReferenceValue::where('company_id', $companyId)->where('list_key', 'vouchers.expense')->where('is_active', true)
            ->orderBy('sort')->pluck('label', 'code')->mapWithKeys(fn ($label, $code) => [$code => [$label, 'expense', 'other', [], 'تصنيف مخصص للشركة (يُقيد كمصروف آخر).']])->all();
    }

    public static function all(string $type, ?int $companyId = null): array
    {
        return $type === 'receipt' ? self::RECEIPTS : self::DISBURSEMENTS + self::customExpenses($companyId);
    }

    public static function get(string $type, string $kind, ?int $companyId = null): ?array
    {
        return self::all($type, $companyId)[$kind] ?? null;
    }

    public static function label(string $type, string $kind, ?int $companyId = null): string
    {
        return self::get($type, $kind, $companyId)[0] ?? $kind;
    }

    public static function options(string $type, ?int $companyId = null): array
    {
        return array_map(fn ($d) => $d[0], self::all($type, $companyId));
    }
}
