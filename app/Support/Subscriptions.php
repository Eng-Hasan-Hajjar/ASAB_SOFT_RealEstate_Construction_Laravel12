<?php
namespace App\Support;

use App\Models\Company;
use Illuminate\Support\Carbon;

/**
 * V11-F64–F68/F90 — subscription state of a company and what it implies.
 *
 * State is derived from dates (expiry) and from the administrative status (suspension/cancellation),
 * which are kept separate on purpose: an expired subscription and a security suspension are different
 * events with different consequences. A company without a subscription record is "unmanaged" (legacy
 * customers) and is never restricted.
 */
final class Subscriptions
{
    public const LABELS = ['none' => 'غير مُدار', 'trial' => 'تجريبي', 'active' => 'ساري', 'expiring' => 'قارب على الانتهاء',
        'grace' => 'فترة سماح', 'expired' => 'منتهٍ', 'suspended' => 'معلّق إدارياً', 'cancelled' => 'ملغى'];

    public static function state(?Company $company): array
    {
        $sub = $company?->subscription;
        if (!$sub) return ['state' => 'none', 'sub' => null, 'days_left' => null, 'grace_until' => null];
        $today = Carbon::today();
        $ends = Carbon::parse($sub->ends_on)->startOfDay();
        $graceUntil = $ends->copy()->addDays((int) $sub->grace_days);
        $daysLeft = $today->diffInDays($ends, false);
        $state = match (true) {
            $sub->status === 'suspended' => 'suspended',
            $sub->status === 'cancelled' => 'cancelled',
            $today->lte($ends) && $daysLeft <= (int) config('subscriptions.alert_days', 30) => 'expiring',
            $today->lte($ends) => $sub->status === 'trial' ? 'trial' : 'active',
            $today->lte($graceUntil) => 'grace',
            default => 'expired',
        };
        return ['state' => $state, 'sub' => $sub, 'days_left' => (int) $daysLeft, 'grace_until' => $graceUntil->toDateString()];
    }

    public static function enforcing(): bool
    {
        return config('subscriptions.enforcement', 'off') === 'read_only';
    }

    /** True when the company may read/export but not write (only ever when enforcement is switched on). */
    public static function readOnly(?Company $company): bool
    {
        return self::enforcing() && in_array(self::state($company)['state'], ['expired', 'suspended', 'cancelled'], true);
    }

    /** Plan-based module availability (F72-ish "by package"); inert unless plan gating is switched on. */
    public static function moduleAllowed(?Company $company, string $group): bool
    {
        if (!config('subscriptions.plan_module_gating', false) || !$company) return true;
        $plan = $company->subscription?->plan;
        return !$plan || in_array($group, (array) $plan->modules, true);
    }
}
