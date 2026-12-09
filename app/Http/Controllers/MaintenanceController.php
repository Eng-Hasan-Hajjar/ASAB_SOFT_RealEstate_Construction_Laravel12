<?php
namespace App\Http\Controllers;

use App\Models\{MaintenanceTicket, MaintenanceTicketEvent, User};
use App\Services\Audit;
use App\Support\{ModuleRegistry, PropertyAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * V11-F25–F29 — managed-property maintenance board.
 *
 * This is property maintenance for managed units (free routine maintenance by default). It is kept
 * apart from the construction / commercial-operations modules (projects, tasks, expenses,
 * contractors), which can be switched off per company without touching this board.
 * No action here creates an invoice, payment or ledger entry (F29).
 */
class MaintenanceController extends CompanyBaseController
{
    private function canView(): void
    {
        abort_unless(array_key_exists('tickets', ModuleRegistry::modulesForRole($this->role())), 403);
    }

    private function canWrite(): void
    {
        abort_unless(ModuleRegistry::canWrite($this->role(), 'tickets'), 403, 'دورك يسمح بالقراءة فقط في الصيانة.');
    }

    private function scoped()
    {
        $q = MaintenanceTicket::where('company_id', $this->companyId());
        $user = auth()->user();
        if (PropertyAccess::restricted($user)) $q->whereIn('property_id', PropertyAccess::grantedPropertyIds($user));
        return $q;
    }

    public function index(Request $request)
    {
        $this->canView();
        $c = $this->companyId();
        $f = $request->validate([
            'mine' => ['nullable', 'boolean'], 'priority' => ['nullable', Rule::in(['low', 'medium', 'high', 'urgent', 'urgent_high'])],
            'show' => ['nullable', Rule::in(['open', 'all'])], 'status' => ['nullable', Rule::in(['open', 'overdue', 'completed'])],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $q = $this->scoped()->with(['property:id,name', 'unit:id,code', 'contact:id,name', 'assignee:id,name']);
        if (!empty($f['mine'])) $q->where('assigned_to', auth()->id());
        if (!empty($f['property_id'])) { $this->assertPropertyVisible((int) $f['property_id']); $q->where('property_id', $f['property_id']); }
        if (!empty($f['unit_id'])) $q->where('unit_id', $f['unit_id']);
        if (($f['priority'] ?? null) === 'urgent_high') $q->whereIn('priority', ['urgent', 'high']);
        elseif (!empty($f['priority'])) $q->where('priority', $f['priority']);
        if (($f['status'] ?? null) === 'open') $q->whereIn('status', MaintenanceTicket::OPEN_STATUSES);
        elseif (($f['status'] ?? null) === 'overdue') $q->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->whereNotNull('due_on')->whereDate('due_on', '<', today());
        elseif (($f['status'] ?? null) === 'completed') $q->whereIn('status', ['resolved', 'closed'])->whereNotNull('closed_at');
        elseif (($f['show'] ?? 'open') === 'open') $q->where(fn ($w) => $w->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->orWhere('closed_at', '>=', now()->subDays(7)));
        if (($f['status'] ?? null) === 'completed') {
            if (!empty($f['from'])) $q->where('closed_at', '>=', $f['from'].' 00:00:00');
            if (!empty($f['to'])) $q->where('closed_at', '<=', $f['to'].' 23:59:59');
        }
        $tickets = $q->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'medium' then 2 else 3 end")->orderBy('due_on')->orderByDesc('id')->limit(300)->get()->groupBy('status');
        $counts = $this->scoped()->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status');
        return view('maintenance.index', ['tickets' => $tickets, 'counts' => $counts, 'filters' => $f, 'labels' => MaintenanceTicket::statusLabels()]);
    }

    public function show(int $ticket)
    {
        $this->canView();
        $record = $this->scoped()->with(['property', 'unit', 'contact', 'assignee', 'lease', 'events.user'])->findOrFail($ticket);
        $staff = User::where('company_id', $this->companyId())->where('is_active', true)->whereIn('role', ['company_admin', 'manager', 'agent'])->orderBy('name')->get(['id', 'name']);
        return view('maintenance.show', ['record' => $record, 'staff' => $staff, 'labels' => MaintenanceTicket::statusLabels()]);
    }

    public function update(Request $request, int $ticket)
    {
        $this->canWrite();
        $c = $this->companyId();
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(MaintenanceTicket::statusLabels()))],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $c)->where('is_active', true)],
            'event_note' => ['nullable', 'string', 'max:1000'],
        ]);
        DB::transaction(function () use ($ticket, $data) {
            $record = $this->scoped()->lockForUpdate()->findOrFail($ticket);
            // Re-opening a closed ticket is a management decision.
            if ($record->status === 'closed' && $data['status'] !== 'closed') {
                abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'إعادة فتح طلب مغلق متاحة للإدارة فقط.');
            }
            $changed = $record->status !== $data['status'] || (int) $record->assigned_to !== (int) ($data['assigned_to'] ?? 0);
            $record->update(['status' => $data['status'], 'assigned_to' => $data['assigned_to'] ?? null]);
            if (!$changed && !empty($data['event_note'])) {
                MaintenanceTicketEvent::create(['company_id' => $record->company_id, 'maintenance_ticket_id' => $record->id, 'user_id' => auth()->id(), 'event' => 'note', 'note' => $data['event_note']]);
            }
        });
        Audit::record('updated', 'tickets', $ticket, 'تحديث طلب صيانة');
        return back()->with('success', 'تم تحديث طلب الصيانة.');
    }
}
