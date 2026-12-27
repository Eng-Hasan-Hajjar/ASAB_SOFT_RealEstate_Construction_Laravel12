<?php

namespace App\Http\Controllers;

use App\Models\AgentInteraction;
use App\Services\Audit;
use App\Support\{PropertyAccess, Workspace};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class AgentMonitoringController extends CompanyBaseController
{
    public function index(Request $request)
    {
        $u = $request->user();
        abort_unless($u && in_array($u->role, ['company_admin', 'manager'], true) && $u->is_active, 403);
        abort_if(PropertyAccess::restricted($u) || Workspace::acting(), 403);

        $c = $this->companyId();
        $f = $request->validate([
            'channel' => ['nullable', Rule::in(['telegram', 'whatsapp', 'web'])],
            'status' => ['nullable', Rule::in(array_keys(AgentInteraction::ACTION_STATES))],
            'linked' => ['nullable', Rule::in(['linked', 'unlinked', 'session_verified'])],
            'intent' => ['nullable', 'string', 'max:60'],
            'conversation' => ['nullable', 'string', 'max:40'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $q = AgentInteraction::where('company_id', $c)->latest('id');
        if (!empty($f['channel'])) $q->where('channel', $f['channel']);
        if (!empty($f['status'])) $q->where('action_state', $f['status']);
        if (!empty($f['linked'])) $q->where('linked_status', $f['linked']);
        if (!empty($f['intent'])) $q->where('intent', 'like', '%'.addcslashes($f['intent'], '%_\\').'%');
        if (!empty($f['conversation'])) $q->where('conversation_id', 'like', '%'.addcslashes($f['conversation'], '%_\\').'%');
        if (!empty($f['from'])) $q->whereDate('created_at', '>=', $f['from']);
        if (!empty($f['to'])) $q->whereDate('created_at', '<=', $f['to']);
        if (!empty($f['q'])) {
            $like = '%'.addcslashes($f['q'], '%_\\').'%';
            $q->where(fn ($w) => $w->where('message', 'like', $like)->orWhere('response', 'like', $like)->orWhere('record_ref', 'like', $like));
        }

        $rows = $q->paginate(30)->withQueryString();
        Audit::record('viewed', 'agent_interactions', null, 'عرض مراقبة محادثات الوكيل', $c);

        return response()->view('agent-monitoring.index', [
            'rows' => $rows,
            'f' => $f,
            'company' => Workspace::company(),
        ])->header('Cache-Control', 'private, no-store, max-age=0');
    }
}
