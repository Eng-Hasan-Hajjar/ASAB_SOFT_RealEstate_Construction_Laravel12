<?php
namespace App\Http\Controllers;

use App\Models\{MaintenanceTicket, Property, Unit, User, Worker, WorkerAssignment, WorkerTask};
use App\Services\Audit;
use App\Support\{PropertyScope, Workspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V13 — workers, building guards and their dated assignments and tasks.
 * A worker may have no login. WhatsApp numbers are stored (E.164) for a future, approved
 * integration only: nothing is ever sent automatically from the platform.
 */
class WorkerController extends CompanyBaseController
{
    private const VIEW = ['company_admin', 'manager', 'agent', 'accountant', 'viewer'];
    private const WRITE = ['company_admin', 'manager'];
    private const TASK_WRITE = ['company_admin', 'manager', 'agent'];

    private function can(array $roles, string $msg = 'لا تملك صلاحية هذا الإجراء.'): void { abort_unless(in_array($this->role(), $roles, true), 403, $msg); }

    private function propertyIds(): ?array { return $this->restrictedPropertyIds(); }

    public function index(Request $request)
    {
        $this->can(self::VIEW);
        $c = $this->companyId();
        $f = $request->validate(['f' => ['nullable', 'array'], 'f.job_role' => ['nullable', Rule::in(array_keys(Worker::ROLES))], 'f.status' => ['nullable', Rule::in(array_keys(Worker::STATUS_LABELS))],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)], 'q' => ['nullable', 'string', 'max:100'], 'login' => ['nullable', Rule::in(['with', 'without'])]]);
        $q = Worker::where('company_id', $c)->with(['activeAssignments.property:id,name', 'user:id,email,role']);
        if (!empty($f['f']['job_role'])) $q->where('job_role', $f['f']['job_role']);
        if (!empty($f['f']['status'])) $q->where('status', $f['f']['status']);
        if (!empty($f['login'])) $f['login'] === 'with' ? $q->whereNotNull('user_id') : $q->whereNull('user_id');
        if (!empty($f['property_id'])) { $this->assertPropertyVisible((int) $f['property_id']); $q->whereHas('activeAssignments', fn ($a) => $a->where('property_id', $f['property_id'])); }
        if (($ids = $this->propertyIds()) !== null) $q->whereHas('activeAssignments', fn ($a) => $a->whereIn('property_id', $ids));
        if (!empty($f['q'])) {
            $like = QuickReceiptController::likePattern($f['q']);
            $digits = preg_replace('/\D+/', '', $f['q']);
            $q->where(fn ($w) => $w->where('name', 'like', $like)->when($digits !== '', fn ($x) => $x->orWhere('phone', 'like', '%'.$digits.'%')->orWhere('whatsapp', 'like', '%'.$digits.'%')));
        }
        $workers = $q->orderBy('status')->orderBy('name')->paginate(25)->withQueryString();
        $properties = PropertyScope::properties($c);
        return view('workers.index', compact('workers', 'f', 'properties'));
    }

    public function create()
    {
        $this->can(self::WRITE);
        return view('workers.form', ['worker' => null, 'users' => $this->linkableUsers(null), 'properties' => PropertyScope::properties($this->companyId())]);
    }

    private function linkableUsers(?Worker $worker)
    {
        $c = $this->companyId();
        $taken = Worker::where('company_id', $c)->whereNotNull('user_id')->when($worker, fn ($q) => $q->whereKeyNot($worker->id))->pluck('user_id');
        return User::where('company_id', $c)->where('is_active', true)->whereNotIn('id', $taken)->orderBy('name')->get(['id', 'name', 'email', 'role']);
    }

    private function validated(Request $request, ?Worker $worker): array
    {
        $c = $this->companyId();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'job_role' => ['required', Rule::in(array_keys(Worker::ROLES))],
            'phone' => ['nullable', 'string', 'max:40'], 'whatsapp' => ['nullable', 'string', 'max:30'],
            'status' => ['nullable', Rule::in(array_keys(Worker::STATUS_LABELS))],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'user_id' => ['nullable', 'integer', Rule::exists('users', 'id')->where('company_id', $c), Rule::unique('workers', 'user_id')->where('company_id', $c)->ignore($worker?->id)],
            'work_address' => ['nullable', 'string', 'max:255'], 'started_on' => ['nullable', 'date_format:Y-m-d'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        if (!empty($data['whatsapp'])) {
            $norm = Worker::normalizeWhatsapp($data['whatsapp'], Workspace::company()->country_code ?? 'SA');
            if (!$norm) throw ValidationException::withMessages(['whatsapp' => 'رقم واتساب غير صالح. استخدم الصيغة الدولية مثل ‎+966551234567 أو 05xxxxxxxx.']);
            $data['whatsapp'] = $norm;
        }
        return $data;
    }

    private function assignPropertyScope(int $c, Worker $w, ?int $propertyId): void
    {
        if (!$propertyId) return;
        $map = ['office_manager' => 'property_manager', 'property_manager' => 'property_manager', 'admin_assistant' => 'property_manager',
            'admin' => 'property_manager', 'cleaner' => 'cleaner', 'guard' => 'primary_guard'];
        $role = $map[$w->job_role] ?? 'technician';
        WorkerAssignment::firstOrCreate(['company_id' => $c, 'worker_id' => $w->id, 'property_id' => $propertyId, 'role' => $role, 'ends_on' => null],
            ['starts_on' => now()->toDateString(), 'created_by' => auth()->id()]);
    }

    public function store(Request $request)
    {
        $this->can(self::WRITE);
        $c = $this->companyId();
        $data = $this->validated($request, null);
        $propertyId = isset($data['property_id']) ? (int) $data['property_id'] : null;
        unset($data['property_id']);
        if (!empty($data['phone']) && Worker::where('company_id', $c)->where('phone', $data['phone'])->exists()) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال مسجل لعامل آخر في الشركة. عدّل السجل الحالي بدلاً من إنشاء سجل مكرر.']);
        }
        if (empty($data['phone']) && Worker::where('company_id', $c)->where('name', trim($data['name']))->where('job_role', $data['job_role'])->where('status', 'active')->exists()) {
            throw ValidationException::withMessages(['name' => 'يوجد عامل نشط بنفس الاسم والوظيفة وبدون جوال. عدّل السجل الحالي أو أضف رقم الجوال لتمييز شخص آخر.']);
        }
        $data['status'] = $data['status'] ?? 'active';
        $data['name'] = trim($data['name']);
        $w = DB::transaction(function () use ($c, $data, $propertyId) {
            $w = Worker::create($data + ['company_id' => $c]);
            $this->assignPropertyScope($c, $w, $propertyId);
            return $w;
        });
        Audit::record('created', 'workers', $w->id, 'إضافة عامل/موظف '.$w->name.' ('.$w->roleLabel().')');
        return redirect()->route('workers.show', $w->id)->with('success', 'تم حفظ بيانات الموظف/العامل في الدليل دون إنشاء حساب دخول. يمكنك استكمال رقم الجوال لاحقاً.');
    }

    public function edit(int $worker)
    {
        $this->can(self::WRITE);
        $w = Worker::where('company_id', $this->companyId())->findOrFail($worker);
        return view('workers.form', ['worker' => $w, 'users' => $this->linkableUsers($w), 'properties' => PropertyScope::properties($this->companyId())]);
    }

    public function update(Request $request, int $worker)
    {
        $this->can(self::WRITE);
        $w = Worker::where('company_id', $this->companyId())->findOrFail($worker);
        $before = $w->getAttributes();
        $data = $this->validated($request, $w);
        $propertyId = isset($data['property_id']) ? (int) $data['property_id'] : null;
        unset($data['property_id']);
        $data['status'] = $data['status'] ?? $w->status;
        if (!empty($data['phone']) && Worker::where('company_id', $w->company_id)->where('phone', $data['phone'])->whereKeyNot($w->id)->exists()) {
            throw ValidationException::withMessages(['phone' => 'رقم الجوال مسجل لعامل آخر في الشركة.']);
        }
        DB::transaction(function () use ($w, $data, $propertyId) {
            $w->update($data);
            $this->assignPropertyScope((int) $w->company_id, $w, $propertyId);
        });
        [$old, $new] = Audit::diff($before, $w->getAttributes());
        unset($old['updated_at'], $new['updated_at']);
        Audit::record('updated', 'workers', $w->id, 'تعديل بيانات '.$w->name, null, $old ?: null, $new ?: null);
        return redirect()->route('workers.show', $w->id)->with('success', 'تم حفظ التعديلات.');
    }

    public function show(int $worker)
    {
        $this->can(self::VIEW);
        $c = $this->companyId();
        $w = Worker::where('company_id', $c)->with(['user:id,name,email,role', 'assignments.property:id,name', 'assignments.unit:id,code'])->findOrFail($worker);
        if (($ids = $this->propertyIds()) !== null) abort_unless($w->assignments->whereNull('ends_on')->whereIn('property_id', $ids)->isNotEmpty(), 404);
        $tasks = WorkerTask::where('company_id', $c)->where('worker_id', $w->id)->with('property:id,name', 'unit:id,code')->orderByRaw("case status when 'pending' then 0 when 'in_progress' then 1 else 2 end")->orderBy('due_on')->limit(100)->get();
        $tickets = MaintenanceTicket::where('company_id', $c)->where(fn ($q) => $q->where('worker_id', $w->id)->orWhere('responsible_worker_id', $w->id))->with('property:id,name', 'unit:id,code')->orderByDesc('id')->limit(50)->get();
        $properties = PropertyScope::properties($c); $units = PropertyScope::units($c);
        return view('workers.show', compact('w', 'tasks', 'tickets', 'properties', 'units'));
    }

    /** New dated assignment. Optionally ends the current holder of the same role on the property (history kept). */
    public function assign(Request $request, int $worker)
    {
        $this->can(self::WRITE);
        $c = $this->companyId();
        $data = $request->validate([
            'property_id' => ['required', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'role' => ['required', Rule::in(array_keys(WorkerAssignment::ROLES))], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'], 'replace_current' => ['nullable', 'boolean'],
        ]);
        $w = Worker::where('company_id', $c)->findOrFail($worker);
        if (!empty($data['unit_id']) && (int) Unit::where('company_id', $c)->findOrFail($data['unit_id'])->property_id !== (int) $data['property_id']) {
            throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع العقار المحدد.']);
        }
        DB::transaction(function () use ($c, $w, $data) {
            if (!empty($data['replace_current'])) {
                WorkerAssignment::where('company_id', $c)->where('property_id', $data['property_id'])->where('role', $data['role'])->whereNull('ends_on')->where('worker_id', '!=', $w->id)
                    ->update(['ends_on' => $data['starts_on'], 'ended_by' => auth()->id(), 'updated_at' => now()]);
            }
            if (WorkerAssignment::where('company_id', $c)->where('worker_id', $w->id)->where('property_id', $data['property_id'])->where('role', $data['role'])->whereNull('ends_on')->exists()) {
                throw ValidationException::withMessages(['property_id' => 'العامل مكلف بهذا الدور في العقار نفسه حالياً.']);
            }
            WorkerAssignment::create(['company_id' => $c, 'worker_id' => $w->id, 'property_id' => $data['property_id'], 'unit_id' => $data['unit_id'] ?? null,
                'role' => $data['role'], 'starts_on' => $data['starts_on'], 'notes' => $data['notes'] ?? null, 'created_by' => auth()->id()]);
        });
        Audit::record('assigned', 'workers', $w->id, 'تكليف '.$w->name.' — '.WorkerAssignment::ROLES[$data['role']].' — عقار #'.$data['property_id']);
        return back()->with('success', 'تم التكليف. سجل التكليفات السابقة محفوظ.');
    }

    public function endAssignment(Request $request, int $worker, int $assignment)
    {
        $this->can(self::WRITE);
        $data = $request->validate(['ends_on' => ['required', 'date_format:Y-m-d']]);
        $a = WorkerAssignment::where('company_id', $this->companyId())->where('worker_id', $worker)->whereNull('ends_on')->findOrFail($assignment);
        if ($data['ends_on'] < $a->starts_on->toDateString()) throw ValidationException::withMessages(['ends_on' => 'تاريخ الانتهاء قبل بداية التكليف.']);
        $a->update(['ends_on' => $data['ends_on'], 'ended_by' => auth()->id()]);
        Audit::record('ended', 'worker_assignments', $a->id, 'إنهاء تكليف بتاريخ '.$data['ends_on']);
        return back()->with('success', 'انتهى التكليف وبقي في السجل التاريخي.');
    }

    // ----------------------------------------------------------------- Tasks
    public function tasks(Request $request)
    {
        $this->can(self::VIEW);
        $c = $this->companyId();
        $f = $request->validate(['status' => ['nullable', Rule::in([...array_keys(WorkerTask::STATUS_LABELS), 'open', 'overdue'])],
            'worker_id' => ['nullable', 'integer'], 'property_id' => ['nullable', 'integer'], 'unit_id' => ['nullable', 'integer'], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $q = WorkerTask::where('company_id', $c)->with(['worker:id,name,job_role', 'property:id,name', 'unit:id,code', 'ticket:id,reference']);
        if (($ids = $this->propertyIds()) !== null) $q->whereIn('property_id', $ids);
        match ($f['status'] ?? null) {
            'open' => $q->whereIn('status', ['pending', 'in_progress']),
            'overdue' => $q->whereIn('status', ['pending', 'in_progress'])->whereNotNull('due_on')->whereDate('due_on', '<', today()),
            null => null,
            default => $q->where('status', $f['status']),
        };
        foreach (['worker_id', 'property_id', 'unit_id'] as $k) if (!empty($f[$k])) $q->where($k, $f[$k]);
        if (!empty($f['from'])) $q->whereDate('due_on', '>=', $f['from']);
        if (!empty($f['to'])) $q->whereDate('due_on', '<=', $f['to']);
        $tasks = $q->orderByRaw("case status when 'pending' then 0 when 'in_progress' then 1 else 2 end")->orderBy('due_on')->paginate(30)->withQueryString();
        $workers = Worker::where('company_id', $c)->where('status', 'active')->orderBy('name')->get(['id', 'name', 'job_role']);
        $properties = PropertyScope::properties($c); $units = PropertyScope::units($c);
        $tickets = MaintenanceTicket::where('company_id', $c)->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->orderByDesc('id')->limit(100)->get(['id', 'reference', 'title']);
        return view('workers.tasks', compact('tasks', 'f', 'workers', 'properties', 'units', 'tickets'));
    }

    public function storeTask(Request $request)
    {
        $this->can(self::TASK_WRITE);
        $c = $this->companyId();
        $data = $request->validate([
            'worker_id' => ['nullable', 'integer', Rule::exists('workers', 'id')->where('company_id', $c)],
            'property_id' => ['required', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'maintenance_ticket_id' => ['nullable', 'integer', Rule::exists('maintenance_tickets', 'id')->where('company_id', $c)],
            'title' => ['required', 'string', 'max:190'], 'description' => ['nullable', 'string', 'max:3000'],
            'task_type' => ['required', Rule::in(array_keys(WorkerTask::TYPES))], 'priority' => ['required', Rule::in(array_keys(WorkerTask::PRIORITIES))],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $this->assertPropertyVisible((int) $data['property_id']);
        if (!empty($data['unit_id']) && (int) Unit::where('company_id', $c)->findOrFail($data['unit_id'])->property_id !== (int) $data['property_id']) throw ValidationException::withMessages(['unit_id' => 'الوحدة لا تتبع العقار المحدد.']);
        if (!empty($data['maintenance_ticket_id']) && (int) MaintenanceTicket::where('company_id', $c)->findOrFail($data['maintenance_ticket_id'])->property_id !== (int) $data['property_id']) throw ValidationException::withMessages(['maintenance_ticket_id' => 'طلب الصيانة يخص عقاراً آخر.']);
        $t = WorkerTask::create($data + ['company_id' => $c, 'status' => 'pending', 'created_by' => auth()->id()]);
        Audit::record('created', 'worker_tasks', $t->id, 'مهمة: '.$t->title);
        return back()->with('success', 'تمت إضافة المهمة.');
    }

    public function updateTask(Request $request, int $task)
    {
        $this->can(self::TASK_WRITE);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(WorkerTask::STATUS_LABELS))], 'progress_note' => ['nullable', 'string', 'max:2000']]);
        $t = WorkerTask::where('company_id', $this->companyId())->findOrFail($task);
        $this->assertPropertyVisible((int) $t->property_id);
        self::applyTaskUpdate($t, $data);
        return back()->with('success', 'تم تحديث المهمة.');
    }

    public static function applyTaskUpdate(WorkerTask $t, array $data): void
    {
        $from = $t->status;
        $t->update(['status' => $data['status'], 'progress_note' => $data['progress_note'] ?? $t->progress_note, 'updated_by' => auth()->id()]
            + ($data['status'] === 'done' && $from !== 'done' ? ['completed_at' => now(), 'completed_by' => auth()->id()] : [])
            + ($data['status'] !== 'done' ? ['completed_at' => null, 'completed_by' => null] : []));
        Audit::record('updated', 'worker_tasks', $t->id, 'مهمة «'.$t->title.'»: '.(WorkerTask::STATUS_LABELS[$from] ?? $from).' ← '.WorkerTask::STATUS_LABELS[$data['status']].(!empty($data['progress_note']) ? ' — '.$data['progress_note'] : ''));
    }
}
