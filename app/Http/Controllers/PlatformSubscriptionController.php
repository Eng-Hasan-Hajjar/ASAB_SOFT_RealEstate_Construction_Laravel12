<?php
namespace App\Http\Controllers;

use App\Models\{Company, CompanySubscription, Plan, SubscriptionEvent};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * V11-F62/F64/F65/F68/F90 — platform owner's subscription console (route group is super_admin only).
 * Company staff can never reach these routes; they only see a read-only status in their settings.
 * Every change writes a SubscriptionEvent and an audit line.
 */
class PlatformSubscriptionController extends Controller
{
    private const GROUPS = ['construction', 'crm', 'maintenance_portal'];

    public function storePlan(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:plans,code'], 'name' => ['required', 'string', 'max:120'],
            'modules' => ['nullable', 'array'], 'modules.*' => [Rule::in(self::GROUPS)],
            'max_users' => ['nullable', 'integer', 'min:1'], 'max_units' => ['nullable', 'integer', 'min:1'],
            'price' => ['required', 'numeric', 'min:0', 'decimal:0,3'], 'period_months' => ['required', 'integer', 'min:1', 'max:60'],
        ]);
        $plan = Plan::create($data + ['modules' => $data['modules'] ?? [], 'currency' => 'SAR', 'is_active' => true]);
        Audit::record('created', 'plans', $plan->id, 'إضافة باقة '.$plan->name, null);
        return back()->with('success', 'تمت إضافة الباقة.');
    }

    public function save(Request $request, Company $company)
    {
        $data = $request->validate([
            'plan_id' => ['nullable', 'integer', Rule::exists('plans', 'id')->where('is_active', true)],
            'edition' => ['required', Rule::in(['saas', 'installed'])],
            'starts_on' => ['required', 'date_format:Y-m-d'], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'], 'status' => ['required', Rule::in(['trial', 'active'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($company, $data) {
            $sub = CompanySubscription::where('company_id', $company->id)->lockForUpdate()->first();
            $before = $sub?->ends_on?->format('Y-m-d');
            $action = !$sub ? 'created' : ((int) $sub->plan_id !== (int) ($data['plan_id'] ?? 0) ? 'plan_changed' : 'updated');
            $sub = CompanySubscription::updateOrCreate(['company_id' => $company->id], $data + ['suspension_reason' => null]);
            $this->event($company, $action, $before, $data['ends_on'], $data['notes'] ?? null);
        });
        return back()->with('success', 'تم حفظ اشتراك '.$company->name.'.');
    }

    public function renew(Request $request, Company $company)
    {
        $data = $request->validate(['months' => ['required', 'integer', 'min:1', 'max:60'], 'note' => ['nullable', 'string', 'max:500']]);
        DB::transaction(function () use ($company, $data) {
            $sub = CompanySubscription::where('company_id', $company->id)->lockForUpdate()->firstOrFail();
            $before = $sub->ends_on->format('Y-m-d');
            // Renewal continues from the later of today or the current end date (no free overlap, no lost days).
            $base = Carbon::parse($before)->isPast() ? Carbon::today()->subDay() : Carbon::parse($before);
            $to = $base->copy()->addMonthsNoOverflow((int) $data['months'])->toDateString();
            $sub->update(['ends_on' => $to, 'status' => $sub->status === 'trial' ? 'active' : $sub->status]);
            $this->event($company, 'renewed', $before, $to, $data['note'] ?? null);
        });
        return back()->with('success', 'تم تجديد الاشتراك.');
    }

    public function suspend(Request $request, Company $company)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $sub = CompanySubscription::where('company_id', $company->id)->firstOrFail();
        $sub->update(['status' => 'suspended', 'suspension_reason' => $data['reason']]);
        $this->event($company, 'suspended', null, null, $data['reason']);
        return back()->with('success', 'تم تعليق الاشتراك إدارياً. لا يُحذف أي شيء، والقراءة والتصدير متاحان.');
    }

    public function resume(Company $company)
    {
        $sub = CompanySubscription::where('company_id', $company->id)->whereIn('status', ['suspended', 'cancelled'])->firstOrFail();
        $sub->update(['status' => 'active', 'suspension_reason' => null]);
        $this->event($company, 'resumed', null, null, null);
        return back()->with('success', 'تم استئناف الاشتراك.');
    }

    public function cancel(Request $request, Company $company)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $sub = CompanySubscription::where('company_id', $company->id)->firstOrFail();
        $sub->update(['status' => 'cancelled', 'suspension_reason' => $data['reason']]);
        $this->event($company, 'cancelled', null, null, $data['reason']);
        return back()->with('success', 'تم إلغاء الاشتراك. البيانات محفوظة ومتاحة للتصدير.');
    }

    private function event(Company $company, string $action, ?string $from, ?string $to, ?string $note): void
    {
        SubscriptionEvent::create(['company_id' => $company->id, 'user_id' => auth()->id(), 'action' => $action,
            'from_ends_on' => $from, 'to_ends_on' => $to, 'note' => $note]);
        Audit::record('subscription_'.$action, 'company_subscriptions', $company->id, 'اشتراك: '.$action.($to ? ' حتى '.$to : ''), $company->id);
    }
}
