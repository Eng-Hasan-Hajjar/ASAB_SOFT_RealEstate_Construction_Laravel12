<?php
namespace App\Http\Controllers;

use App\Models\{MaintenanceTicket, MaintenanceTicketAttachment, MaintenanceTicketEvent, User, Worker};
use App\Services\Audit;
use App\Support\{ModuleRegistry, PropertyAccess};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)],
            'category' => ['nullable', Rule::in(array_keys(MaintenanceTicket::CATEGORIES))],
            'scope' => ['nullable', Rule::in(['common', 'unit'])],
        ]);
        $q = $this->scoped()->with(['property:id,name', 'unit:id,code', 'contact:id,name', 'assignee:id,name', 'worker:id,name']);
        if (!empty($f['worker_id'])) $q->where(fn ($w) => $w->where('worker_id', $f['worker_id'])->orWhere('responsible_worker_id', $f['worker_id']));
        if (!empty($f['category'])) $q->where('category', $f['category']);
        if (($f['scope'] ?? null) === 'common') $q->whereNull('unit_id'); elseif (($f['scope'] ?? null) === 'unit') $q->whereNotNull('unit_id');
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
        $record = $this->scoped()->with(['property', 'unit', 'contact', 'assignee', 'lease', 'events.user', 'worker', 'responsibleWorker', 'attachments', 'tasks.worker'])->findOrFail($ticket);
        $staff = User::where('company_id', $this->companyId())->where('is_active', true)->whereIn('role', ['company_admin', 'manager', 'agent'])->orderBy('name')->get(['id', 'name']);
        $workers = Worker::where('company_id', $this->companyId())->where('status', 'active')->orderBy('name')->get(['id', 'name', 'job_role', 'phone', 'whatsapp']);
        // Costs: actual = posted disbursement vouchers linked to this ticket (finance roles only).
        $finance = in_array($this->role(), ['company_admin', 'manager', 'accountant'], true);
        $vouchers = $finance ? $record->vouchers()->where('voucher_type', 'disbursement')->orderBy('id')->get() : collect();
        $guards = \App\Models\WorkerAssignment::where('company_id', $this->companyId())->where('property_id', $record->property_id)->whereNull('ends_on')->with('worker:id,name,phone,whatsapp,job_role')->get();
        return view('maintenance.show', ['record' => $record, 'staff' => $staff, 'workers' => $workers, 'labels' => MaintenanceTicket::statusLabels(), 'vouchers' => $vouchers, 'finance' => $finance, 'guards' => $guards]);
    }

    public function update(Request $request, int $ticket)
    {
        $this->canWrite();
        $c = $this->companyId();
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(MaintenanceTicket::statusLabels()))],
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $c)->where('is_active', true)],
            'event_note' => ['nullable', 'string', 'max:1000'],
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)],
            'responsible_worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)],
            'scheduled_on' => ['nullable', 'date_format:Y-m-d'],
            'estimated_cost' => ['nullable', 'numeric', 'min:0', 'decimal:0,3'],
            'cost_bearer' => ['nullable', Rule::in(array_keys(MaintenanceTicket::COST_BEARERS))],
            'cost_bearer_reference' => ['nullable', 'required_if:cost_bearer,tenant', 'string', 'max:255'],
            'category' => ['nullable', Rule::in(array_keys(MaintenanceTicket::CATEGORIES))],
        ]);
        DB::transaction(function () use ($ticket, $data) {
            $record = $this->scoped()->lockForUpdate()->findOrFail($ticket);
            // Re-opening a closed ticket is a management decision.
            if ($record->status === 'closed' && $data['status'] !== 'closed') {
                abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'إعادة فتح طلب مغلق متاحة للإدارة فقط.');
            }
            $changed = $record->status !== $data['status'] || (int) $record->assigned_to !== (int) ($data['assigned_to'] ?? 0)
                || (int) $record->worker_id !== (int) ($data['worker_id'] ?? 0) || (int) $record->responsible_worker_id !== (int) ($data['responsible_worker_id'] ?? 0);
            $record->update(['status' => $data['status'], 'assigned_to' => $data['assigned_to'] ?? null]
                + collect($data)->only(['worker_id', 'responsible_worker_id', 'scheduled_on', 'estimated_cost', 'cost_bearer', 'cost_bearer_reference', 'category'])->all());
            if (!$changed && !empty($data['event_note'])) {
                MaintenanceTicketEvent::create(['company_id' => $record->company_id, 'maintenance_ticket_id' => $record->id, 'user_id' => auth()->id(), 'event' => 'note', 'note' => $data['event_note']]);
            }
        });
        Audit::record('updated', 'tickets', $ticket, 'تحديث طلب صيانة');
        return back()->with('success', 'تم تحديث طلب الصيانة.');
    }

    /** V13 — photos / documents of a ticket, kept on the private disk under the company folder. */
    public function upload(Request $request, int $ticket)
    {
        abort_unless(ModuleRegistry::canWrite($this->role(), 'tickets') || in_array($this->role(), ['accountant'], true), 403);
        $request->validate(['files' => ['required', 'array', 'max:6'], 'files.*' => ['file', 'max:6144', 'mimes:jpg,jpeg,png,webp,pdf']]);
        $record = $this->scoped()->findOrFail($ticket);
        $c = $this->companyId();
        foreach ($request->file('files') as $file) {
            $path = Storage::disk('local')->putFile('companies/'.$c.'/tickets/'.$record->id, $file);
            MaintenanceTicketAttachment::create(['company_id' => $c, 'maintenance_ticket_id' => $record->id, 'path' => $path,
                'original_name' => mb_substr($file->getClientOriginalName(), 0, 190), 'mime' => $file->getMimeType() ?: 'application/octet-stream',
                'size' => (int) $file->getSize(), 'uploaded_by' => auth()->id()]);
        }
        Audit::record('updated', 'tickets', $record->id, 'إرفاق ملفات بطلب الصيانة '.$record->reference);
        return back()->with('success', 'تم رفع المرفقات.');
    }

    public function attachment(int $ticket, int $attachment)
    {
        $this->canView();
        $record = $this->scoped()->findOrFail($ticket);
        $a = MaintenanceTicketAttachment::where('company_id', $this->companyId())->where('maintenance_ticket_id', $record->id)->findOrFail($attachment);
        abort_unless(str_starts_with($a->path, 'companies/'.$this->companyId().'/') && Storage::disk('local')->exists($a->path), 404);
        return Storage::disk('local')->response($a->path, $a->original_name);
    }
}
