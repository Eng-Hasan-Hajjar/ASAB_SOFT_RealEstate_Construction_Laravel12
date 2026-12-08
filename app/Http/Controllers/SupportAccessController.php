<?php
namespace App\Http\Controllers;

use App\Models\{ActivityLog, SupportAccessGrant};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * V11-F77–F80 — the customer's side of support access.
 *
 * Only a real company_admin of THIS company decides. The platform owner can never approve their
 * own request, even while inside a (full-scope) support session where their role is company_admin.
 * The admin may narrow the scope or shorten the duration, revoke at any time, and see every
 * request made during each session.
 */
class SupportAccessController extends CompanyBaseController
{
    private function customerAdmin(): void
    {
        abort_unless($this->role() === 'company_admin' && !auth()->user()->isPlatformOwner(), 403, 'قرار الدعم الفني لمدير الشركة فقط.');
    }

    public function index()
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403);
        $c = $this->companyId();
        $grants = SupportAccessGrant::where('company_id', $c)->with(['requester:id,name', 'decider:id,name'])->latest('id')->limit(50)->get();
        $logs = ActivityLog::where('company_id', $c)->where('entity_type', 'support_session')->latest('id')->limit(300)->get()->groupBy('entity_id');
        $canDecide = $this->role() === 'company_admin' && !auth()->user()->isPlatformOwner();
        return view('settings.support', compact('grants', 'logs', 'canDecide'));
    }

    public function approve(Request $request, int $grant)
    {
        $this->customerAdmin();
        $c = $this->companyId();
        $data = $request->validate(['scope' => ['required', Rule::in(['read_only', 'full'])], 'duration_minutes' => ['required', 'integer', 'min:15', 'max:480'],
            'decision_note' => ['nullable', 'string', 'max:500']]);
        $g = DB::transaction(function () use ($c, $grant, $data) {
            $g = SupportAccessGrant::where('company_id', $c)->lockForUpdate()->findOrFail($grant);
            abort_unless($g->status === 'pending', 422, 'هذا الطلب ليس معلقاً.');
            // The customer may narrow, never widen, what was requested.
            $scope = $g->scope === 'read_only' ? 'read_only' : $data['scope'];
            $minutes = min((int) $g->duration_minutes, (int) $data['duration_minutes']);
            $g->update(['status' => 'approved', 'scope' => $scope, 'duration_minutes' => $minutes, 'decided_by' => auth()->id(),
                'decided_at' => now(), 'expires_at' => now()->addMinutes($minutes), 'decision_note' => $data['decision_note'] ?? null]);
            return $g;
        });
        Audit::record('support_approved', 'support_session', $g->id, 'موافقة على دعم فني ('.$g->scope.') حتى '.$g->expires_at->format('Y-m-d H:i'));
        return back()->with('success', 'تمت الموافقة حتى '.$g->expires_at->format('H:i').'. يمكنك سحبها في أي وقت.');
    }

    public function deny(Request $request, int $grant)
    {
        $this->customerAdmin();
        $data = $request->validate(['decision_note' => ['nullable', 'string', 'max:500']]);
        $g = SupportAccessGrant::where('company_id', $this->companyId())->where('status', 'pending')->findOrFail($grant);
        $g->update(['status' => 'denied', 'decided_by' => auth()->id(), 'decided_at' => now(), 'decision_note' => $data['decision_note'] ?? null]);
        Audit::record('support_denied', 'support_session', $g->id, 'رفض طلب دعم فني');
        return back()->with('success', 'تم رفض الطلب.');
    }

    public function revoke(int $grant)
    {
        $this->customerAdmin();
        $g = SupportAccessGrant::where('company_id', $this->companyId())->whereIn('status', ['approved', 'pending'])->findOrFail($grant);
        $g->update(['status' => 'revoked', 'ended_at' => now(), 'decided_by' => $g->decided_by ?? auth()->id(), 'decided_at' => $g->decided_at ?? now()]);
        Audit::record('support_revoked', 'support_session', $g->id, 'سحب موافقة الدعم الفني');
        return back()->with('success', 'تم سحب الموافقة. تنتهي الجلسة فوراً عند أول طلب تالٍ من الدعم.');
    }
}
