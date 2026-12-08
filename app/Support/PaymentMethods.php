<?php
namespace App\Support;

use App\Models\{FinancialAccount, Payment, PaymentMethod};
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * V11-F32 — company payment methods, the single source of truth for every payment form and for
 * InvoicePaymentPoster's validation. The four built-in methods are created lazily per company the
 * first time they are needed (no data is written by the migration), so existing payments keep
 * their codes. A method's account_type ties it to a cash box, a bank account, or either.
 */
final class PaymentMethods
{
    public const BUILT_IN = [
        ['code' => 'cash', 'name' => 'نقداً', 'account_type' => 'cash', 'sort' => 10],
        ['code' => 'transfer', 'name' => 'تحويل بنكي', 'account_type' => 'bank', 'sort' => 20],
        ['code' => 'card', 'name' => 'بطاقة', 'account_type' => 'bank', 'sort' => 30],
        ['code' => 'other', 'name' => 'أخرى', 'account_type' => 'any', 'sort' => 90],
    ];
    public const BUILT_IN_LABELS = ['cash' => 'نقداً', 'transfer' => 'تحويل بنكي', 'card' => 'بطاقة', 'other' => 'أخرى', 'cheque' => 'شيك'];
    public const CODES_RESERVED = ['credit', 'reversal'];

    private const CACHE = 'v11.payment-methods';

    public static function ensureDefaults(int $companyId): void
    {
        if (PaymentMethod::where('company_id', $companyId)->exists()) return;
        foreach (self::BUILT_IN as $m) {
            PaymentMethod::firstOrCreate(['company_id' => $companyId, 'code' => $m['code']], $m + ['is_active' => true, 'is_system' => true]);
        }
        self::forget();
    }

    /** @return Collection<int,PaymentMethod> all methods of the company (active and inactive), ordered. */
    public static function all(int $companyId): Collection
    {
        $cache = app()->bound(self::CACHE) ? app(self::CACHE) : [];
        if (!isset($cache[$companyId])) {
            self::ensureDefaults($companyId);
            $cache[$companyId] = PaymentMethod::where('company_id', $companyId)->orderBy('sort')->orderBy('id')->get();
            app()->instance(self::CACHE, $cache);
        }
        return $cache[$companyId];
    }

    public static function forget(): void { app()->instance(self::CACHE, []); }

    public static function active(int $companyId): Collection { return self::all($companyId)->where('is_active', true)->values(); }
    public static function activeCodes(int $companyId): array { return self::active($companyId)->pluck('code')->all(); }

    /** Labels of every method ever defined (so historical payments keep a readable name). */
    public static function labels(int $companyId): array
    {
        return self::BUILT_IN_LABELS + self::all($companyId)->pluck('name', 'code')->all() + ['reversal' => 'إلغاء/عكس'];
    }

    public static function label(?int $companyId, ?string $code): string
    {
        if ($code === null) return '—';
        $labels = $companyId ? self::labels($companyId) : self::BUILT_IN_LABELS;
        return $labels[$code] ?? $code;
    }

    public static function find(int $companyId, string $code): ?PaymentMethod
    {
        return self::all($companyId)->firstWhere('code', $code);
    }

    public static function assertUsable(int $companyId, string $code, FinancialAccount $account, string $field = 'financial_account_id'): void
    {
        $method = self::find($companyId, $code);
        if (!$method || !$method->is_active) {
            throw ValidationException::withMessages(['method' => 'طريقة الدفع غير معرّفة أو معطلة في إعدادات الشركة.']);
        }
        if ($method->account_type !== 'any' && $method->account_type !== $account->type) {
            throw ValidationException::withMessages([$field => 'نوع الحساب غير متوافق مع وسيلة الدفع.']);
        }
    }

    public static function inUse(int $companyId, string $code): bool
    {
        return Payment::where('company_id', $companyId)->where('method', $code)->exists()
            || \App\Models\QuickReceipt::where('company_id', $companyId)->where('method', $code)->exists();
    }
}
