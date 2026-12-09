<?php
namespace App\Http\Controllers;

use App\Models\{MaintenanceTicket, MaintenanceTicketEvent, Unit, Worker, WorkerAssignment, WorkerTask};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V13 — portal of a guard / technician who has a login (role field_worker).
 * Sees ONLY the properties they are currently assigned to and the tasks / tickets given to them.
 * No balances, no vouchers, no tenant identity, no other company. Cannot approve any payment.
 */
class FieldWorkController extends CompanyBaseController
{
    private function worker(): Worker
    {
        abort_unless($this->role() === 'field_worker', 403);
        $w = Worker::where('company_id', $this->companyId())->where('user_id', auth()->id())->where('status', 'active')->first();
        abort_unless($w, 403, 'لم يُربط حسابك بملف عامل نشط. تواصل مع مدير الشركة.');
        return $w;
    }

    /** @return int[] */
    private function propertyIds(Worker $w): array
    {
        return WorkerAssignment::where('company_id', $w->company_id)->where('worker_id', $w->id)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', today()))->pluck('property_id')->map(fn ($v) => (int) $v)->unique()->values()->all();
    }

    private function ticketQuery(Worker $w)
    {
        return MaintenanceTicket::where('company_id', $w->company_id)->where(fn ($q) => $q->where('worker_id', $w->id)->orWhere('responsible_worker_id', $w->id));
    }

    public function index()
    {
        $w = $this->worker();
        $ids = $this->propertyIds($w);
        $assignments = WorkerAssignment::where('company_id', $w->company_id)->where('worker_id', $w->id)->whereNull('ends_on')->with('property:id,name,city,district,address', 'unit:id,code')->get();
        $tasks = WorkerTask::where('company_id', $w->company_id)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress'])->with('property:id,name', 'unit:id,code')->orderBy('due_on')->get();
        $done = WorkerTask::where('company_id', $w->company_id)->where('worker_id', $w->id)->where('status', 'done')->with('property:id,name')->orderByDesc('completed_at')->limit(20)->get();
        $tickets = $this->ticketQuery($w)->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->with('property:id,name', 'unit:id,code')->orderBy('due_on')->get();
        $units = Unit::where('company_id', $w->company_id)->whereIn('property_id', $ids)->orderBy('code')->get(['id', 'code', 'property_id']);
        return view('field.index', compact('w', 'assignments', 'tasks', 'done', 'tickets', 'units'));
    }

    public function updateTask(Request $request, int $task)
    {
        $w = $this->worker();
        $data = $request->validate(['status' => ['required', Rule::in(['in_progress', 'done'])], 'progress_note' => ['nullable', 'string', 'max:2000']]);
        $t = WorkerTask::where('company_id', $w->company_id)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress'])->findOrFail($task);
        WorkerController::applyTaskUpdate($t, $data);
        return back()->with('success', 'تم تحديث المهمة.');
    }

    public function updateTicket(Request $request, int $ticket)
    {
        $w = $this->worker();
        $data = $request->validate(['status' => ['nullable', Rule::in(['in_progress', 'resolved'])], 'note' => ['required', 'string', 'min:2', 'max:1000']]);
        DB::transaction(function () use ($w, $ticket, $data) {
            $t = $this->ticketQuery($w)->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->lockForUpdate()->findOrFail($ticket);
            // The ticket observer logs the status change itself; the field note is a separate trail line.
            if (!empty($data['status']) && $data['status'] !== $t->status) $t->update(['status' => $data['status']]);
            MaintenanceTicketEvent::create(['company_id' => $t->company_id, 'maintenance_ticket_id' => $t->id, 'user_id' => auth()->id(), 'event' => 'note', 'note' => 'تحديث ميداني: '.$data['note']]);
        });
        Audit::record('updated', 'tickets', $ticket, 'تحديث ميداني لطلب صيانة');
        return back()->with('success', 'تم تسجيل التحديث.');
    }

    /** A guard reports a problem on one of THEIR properties (unit optional, must belong to that property). */
    public function report(Request $request)
    {
        $w = $this->worker();
        $ids = $this->propertyIds($w);
        $data = $request->validate([
            'property_id' => ['required', 'integer', Rule::in($ids)], 'unit_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:190'], 'description' => ['nullable', 'string', 'max:3000'],
            'category' => ['nullable', Rule::in(array_keys(MaintenanceTicket::CATEGORIES))], 'priority' => ['required', Rule::in(['low', 'medium', 'high', 'urgent'])],
        ]);
        if (!empty($data['unit_id']) && !Unit::where('company_id', $w->company_id)->where('property_id', $data['property_id'])->whereKey($data['unit_id'])->exists()) {
            throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع العقار المحدد.']);
        }
        $t = DB::transaction(function () use ($w, $data) {
            // Reference + "created" trail line come from MaintenanceTicketObserver (single path).
            return MaintenanceTicket::create($data + ['company_id' => $w->company_id, 'status' => 'open', 'source' => 'staff', 'reporter_source' => 'guard',
                'reporter_name' => $w->name, 'reporter_phone' => $w->phone, 'responsible_worker_id' => $w->id]);
        });
        Audit::record('created', 'tickets', $t->id, 'بلاغ صيانة ميداني من '.$w->name);
        return back()->with('success', 'تم إرسال البلاغ '.$t->reference.' للإدارة.');
    }
}
