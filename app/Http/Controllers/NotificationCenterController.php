<?php

namespace App\Http\Controllers;

use App\Models\OperationalAlert;
use App\Support\PropertyAccess;
use App\Support\Workspace;
use Illuminate\Http\Request;

class NotificationCenterController extends CompanyBaseController
{
    /** V13-AI: single list of alert types (also used by the assistant's attention summary). */
    public const TYPES = ['invoice_overdue' => 'دفعات إيجار متأخرة', 'lease_expiring' => 'عقود قريبة الانتهاء', 'lease_expired' => 'عقود منتهية غير مغلقة',
        'maintenance_overdue' => 'صيانة متأخرة', 'maintenance_urgent' => 'صيانة عاجلة', 'maintenance_recurring' => 'أعطال متكررة',
        'expense_spike' => 'زيادة مصروفات', 'utility_anomaly' => 'تفاوت استهلاك', 'voucher_pending' => 'سندات بانتظار الاعتماد',
        'commission_overdue' => 'عمولات سعي متأخرة', 'deposit_settlement' => 'تأمينات تحتاج تسوية', 'worker_task_overdue' => 'مهام عاملين متأخرة',
        'data_inconsistency' => 'تناقضات بيانات', 'subscription_ending' => 'اشتراك قارب على الانتهاء'];
    public const SEVERITIES = ['critical' => 'حرجة', 'high' => 'عالية', 'warning' => 'تحذير', 'info' => 'معلومة'];

    public function index(Request $request)
    {
        $company = Workspace::company();
        $user = $request->user();
        $query = OperationalAlert::with(['states' => fn ($q) => $q->where('user_id', $user->id), 'property', 'unit'])
            ->where('company_id', $company->id)->where('status', 'active');
        $this->scopeAlerts($query, $user);
        if ($request->input('view', 'unread') === 'unread') $query->whereDoesntHave('states', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('read_at'));
        if ($request->input('view') !== 'archived') $query->whereDoesntHave('states', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('archived_at'));
        else $query->whereHas('states', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('archived_at'));
        if ($request->filled('type')) $query->where('type', $request->input('type'));
        if ($request->filled('severity')) $query->where('severity', $request->input('severity'));
        $alerts = $query->orderByRaw("CASE severity WHEN 'critical' THEN 1 WHEN 'high' THEN 2 WHEN 'warning' THEN 3 ELSE 4 END")->latest('detected_at')->paginate(30)->withQueryString();
        $types = self::TYPES;
        $unreadCount = $this->unreadCount($company->id, $user);
        $canGenerate = in_array(Workspace::role(), ['company_admin', 'manager'], true);
        return view('notifications.index', compact('alerts', 'types', 'unreadCount', 'company', 'canGenerate'));
    }

    public function read(Request $request, OperationalAlert $alert)
    {
        $this->authorizeAlert($request, $alert);
        $alert->states()->updateOrCreate(['user_id' => $request->user()->id], ['read_at' => now(), 'archived_at' => null]);
        if ($request->boolean('open')) return redirect($alert->url());
        return back()->with('success', 'تم تعليم التنبيه كمقروء.');
    }

    public function unread(Request $request, OperationalAlert $alert)
    {
        $this->authorizeAlert($request, $alert);
        $alert->states()->updateOrCreate(['user_id' => $request->user()->id], ['read_at' => null]);
        return back()->with('success', 'أُعيد التنبيه إلى غير المقروء.');
    }

    public function archive(Request $request, OperationalAlert $alert)
    {
        $this->authorizeAlert($request, $alert);
        $alert->states()->updateOrCreate(['user_id' => $request->user()->id], ['read_at' => now(), 'archived_at' => now()]);
        return back()->with('success', 'أُرشف التنبيه لحسابك فقط؛ لم يتغير سجل العمليات.');
    }

    public function unarchive(Request $request, OperationalAlert $alert)
    {
        $this->authorizeAlert($request, $alert);
        $alert->states()->updateOrCreate(['user_id' => $request->user()->id], ['archived_at' => null]);
        return back()->with('success', 'أُعيد التنبيه من الأرشيف.');
    }

    public function generate(Request $request)
    {
        abort_unless(in_array(Workspace::role(), ['company_admin', 'manager'], true), 403);
        $count = app(\App\Services\OperationalAlertGenerator::class)->generateCompany(Workspace::company());
        return back()->with('success', 'تم فحص بيانات الشركة وتحديث التنبيهات. التنبيهات النشطة: '.$count);
    }

    public static function unreadCount(int $companyId, $user): int
    {
        $query = OperationalAlert::where('company_id', $companyId)->where('status', 'active')
            ->whereDoesntHave('states', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('read_at'))
            ->whereDoesntHave('states', fn ($q) => $q->where('user_id', $user->id)->whereNotNull('archived_at'));
        (new self)->scopeAlerts($query, $user);
        return $query->count();
    }

    private function scopeAlerts($query, $user): void
    {
        self::applyVisibility($query, $user, (string) Workspace::role());
    }

    /** Who may see which alert: financial ones only for finance roles, admin-only ones for company admins, grants for scoped staff. */
    public static function applyVisibility($query, $user, string $role): void
    {
        if (!in_array($role, ['company_admin', 'manager', 'accountant'], true)) $query->where('financial', false);
        if ($role !== 'company_admin') $query->where(fn ($q) => $q->whereNull('audience')->orWhere('audience', '!=', 'admin'));
        if (PropertyAccess::restricted($user)) {
            $ids = PropertyAccess::grantedPropertyIds($user);
            $query->whereNotNull('property_id')->whereIn('property_id', $ids ?: [-1]);
        }
    }

    private function authorizeAlert(Request $request, OperationalAlert $alert): void
    {
        abort_unless($alert->company_id === Workspace::company()->id, 404);
        abort_if($alert->financial && !in_array(Workspace::role(), ['company_admin', 'manager', 'accountant'], true), 403);
        abort_if($alert->audience === 'admin' && Workspace::role() !== 'company_admin', 403);
        if (PropertyAccess::restricted($request->user())) {
            abort_unless($alert->property_id && PropertyAccess::canViewProperty($request->user(), $alert->property_id), 404);
        }
    }
}
