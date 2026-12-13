<?php
namespace App\Services\Assistant;

use App\Http\Controllers\NotificationCenterController;
use App\Models\{LedgerEntry, MaintenanceTicket, Meter, OperationalAlert, Worker, WorkerAssignment, WorkerTask};
use App\Support\FinanceClassification;
use Illuminate\Support\Facades\DB;

/** Maintenance, guards, workers, tasks, utility anomalies and the proactive attention summary. */
final class OperationsQueries extends Queries
{
    private function tickets(array $e) { return $this->located(MaintenanceTicket::where('company_id', $this->s->companyId()), $e); }

    public function maintenanceStatus(array $e, ?array $period): Answer
    {
        $open = fn () => $this->tickets($e)->whereIn('status', MaintenanceTicket::OPEN_STATUSES);
        $n = $open()->count();
        $late = $open()->where(fn ($w) => $w->whereDate('due_on', '<', today()->toDateString())->orWhereDate('scheduled_on', '<', today()->toDateString()))->count();
        $urgent = $open()->where('priority', 'urgent')->count();
        $rows = $open()->with(['property:id,name', 'unit:id,code', 'worker:id,name', 'assignee:id,name'])
            ->orderByRaw("CASE priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 ELSE 2 END")->orderBy('due_on')->limit(10)->get();
        $text = 'طلبات الصيانة المفتوحة في '.$this->where($e).': '.$n.'، منها متأخرة '.$late.' وعاجلة '.$urgent.'.';
        $a = Answer::make($text, 'maintenance')->title('الصيانة المفتوحة')
            ->table(['المرجع', 'العنوان', 'العقار / الوحدة', 'الأولوية', 'المنفذ / المسؤول', 'الاستحقاق'], $rows->map(fn ($t) => [$t->reference ?: '#'.$t->id, $t->title, ($t->property?->name ?? '').($t->unit ? ' / '.$t->unit->code : ' (مشترك)'), $t->priority, $t->worker?->name ?? $t->assignee?->name ?? 'غير مسند', $t->due_on ?? $t->scheduled_on?->format('Y-m-d') ?? '—'])->all(), $n)
            ->method('الحالات المفتوحة: جديد، قيد المراجعة، مُسند، قيد التنفيذ، بانتظار طرف آخر. المتأخر = تجاوز تاريخ الاستحقاق أو الموعد.')
            ->source('لوحة الصيانة', route('maintenance.index', $this->loc($e)));
        if ($this->s->finance()) {
            $period ??= PeriodParser::thisMonth();
            $cost = FinanceClassification::totals($this->located(LedgerEntry::where('company_id', $this->s->companyId()), $e)->whereIn('category', ['maintenance'])->whereBetween('posted_on', [$period['from'], $period['to']]))['expense'];
            $a->text .= "\n".'تكلفة الصيانة المدفوعة خلال '.$period['label'].': '.$this->money($cost).'.';
            $a->period($period);
        }
        return $a->suggest('هل توجد أعطال متكررة؟', 'كم صرفنا على الصيانة هذا الشهر؟');
    }

    public function recurring(array $e): Answer
    {
        $since = today()->subDays(179)->toDateString();
        $q = $this->tickets($e)->where('created_at', '>=', $since)->whereNotNull('category')
            ->selectRaw('property_id, unit_id, category, COUNT(*) AS n, MAX(created_at) AS last_at')->groupBy('property_id', 'unit_id', 'category')->having('n', '>=', 3)->orderByDesc('n')->limit(10)->get();
        if ($q->isEmpty()) return Answer::make('لا توجد أعطال متكررة (3 بلاغات أو أكثر من النوع نفسه في المكان نفسه خلال 180 يوماً) في '.$this->where($e).'.', 'maintenance_recurring')
            ->method('تجميع البلاغات حسب العقار والوحدة ونوع المشكلة.')->caveat('البلاغات بلا نوع مشكلة لا تدخل في التجميع.');
        $names = \App\Models\Property::withTrashed()->whereIn('id', $q->pluck('property_id'))->pluck('name', 'id');
        $codes = \App\Models\Unit::withTrashed()->whereIn('id', $q->pluck('unit_id')->filter())->pluck('code', 'id');
        return Answer::make('أعطال متكررة تحتاج مراجعة: '.$q->count().' حالة (3 بلاغات أو أكثر من النوع نفسه خلال 180 يوماً). مؤشر للمراجعة وليس حكماً على أحد.', 'maintenance_recurring')
            ->table(['العقار', 'الوحدة', 'نوع المشكلة', 'عدد البلاغات', 'آخر بلاغ'], $q->map(fn ($r) => [$names[$r->property_id] ?? '—', $r->unit_id ? ($codes[$r->unit_id] ?? '—') : 'أجزاء مشتركة', MaintenanceTicket::CATEGORIES[$r->category] ?? $r->category, $r->n, substr((string) $r->last_at, 0, 10)])->all())
            ->method('بلاغات آخر 180 يوماً مجمعة حسب العقار والوحدة ونوع المشكلة.')
            ->source('لوحة الصيانة', route('maintenance.index', ['show' => 'all'] + $this->loc($e)));
    }

    public function guards(array $e): Answer
    {
        $q = WorkerAssignment::where('company_id', $this->s->companyId())->whereNull('ends_on')->whereIn('role', ['primary_guard', 'backup_guard', 'supervisor', 'property_manager']);
        $this->located($q, $e);
        $rows = $q->with(['worker:id,name,phone,whatsapp,status', 'property:id,name', 'unit:id,code'])->orderBy('property_id')->orderByRaw("CASE role WHEN 'primary_guard' THEN 0 ELSE 1 END")->limit(20)->get();
        $showPhone = $this->s->role !== 'viewer';
        if ($rows->isEmpty()) return Answer::make('لا يوجد حارس أو مسؤول مكلّف حالياً في '.$this->where($e).'.', 'property_guards')->source('العاملون والحراس', route('workers.index'));
        $first = $rows->first();
        $text = $this->property($e)
            ? 'المسؤول عن '.$this->where($e).': '.$rows->map(fn ($a) => $a->worker?->name.' ('.(WorkerAssignment::ROLES[$a->role] ?? $a->role).($showPhone && $a->worker?->phone ? '، '.$a->worker->phone : '').')')->implode('، ').'.'
            : 'الحراس والمسؤولون الحاليون في '.$this->where($e).': '.$rows->count().'. حدد اسم العقار لمعرفة مسؤوله تحديداً.';
        return Answer::make($text, 'property_guards')->title('حراس المباني والمسؤولون')
            ->table(['العقار', 'الاسم', 'الدور', 'منذ', 'الجوال'], $rows->map(fn ($a) => [$a->property?->name, $a->worker?->name, WorkerAssignment::ROLES[$a->role] ?? $a->role, $a->starts_on?->format('Y-m-d'), $showPhone ? ($a->worker?->phone ?? '—') : '—'])->all())
            ->method('التكليفات السارية (بلا تاريخ انتهاء) في سجل تكليفات العاملين.')
            ->source('ملف العامل', route('workers.show', $first->worker_id))->source('العاملون في العقار', route('workers.index', $this->loc($e) ? ['property_id' => $this->loc($e)['property_id']] : []));
    }

    public function workers(array $e): Answer
    {
        $q = Worker::where('company_id', $this->s->companyId())->where('status', 'active');
        if ($this->s->restricted() || $this->property($e)) $q->whereHas('activeAssignments', fn ($a) => $this->located($a, $e));
        $by = (clone $q)->selectRaw('job_role, COUNT(*) AS n')->groupBy('job_role')->pluck('n', 'job_role');
        return Answer::make('العاملون النشطون في '.$this->where($e).': '.$by->sum().'.', 'workers_list')
            ->table(['الوظيفة', 'العدد'], $by->map(fn ($n, $r) => [Worker::ROLES[$r] ?? $r, $n])->values()->all())
            ->source('العاملون والحراس', route('workers.index', ['f' => ['status' => 'active']]));
    }

    public function tasks(array $e): Answer
    {
        $q = fn () => $this->located(WorkerTask::where('company_id', $this->s->companyId())->whereIn('status', ['pending', 'in_progress']), $e);
        $n = $q()->count(); $late = $q()->whereNotNull('due_on')->whereDate('due_on', '<', today()->toDateString())->count();
        $rows = $q()->with(['worker:id,name', 'property:id,name'])->orderBy('due_on')->limit(10)->get();
        $url = route('workers.tasks', ['status' => $late ? 'overdue' : 'open'] + ($this->property($e) ? ['property_id' => $this->property($e)->id] : []));
        return Answer::make('مهام العاملين والحراس المفتوحة في '.$this->where($e).': '.$n.'، منها متأخرة '.$late.'.', 'worker_tasks')->title('مهام المباني')
            ->table(['المهمة', 'المكلف', 'العقار', 'الاستحقاق', 'الحالة'], $rows->map(fn ($t) => [$t->title, $t->worker?->name ?? 'غير مسندة', $t->property?->name, $t->due_on?->format('Y-m-d') ?? '—', $t->isOverdue() ? 'متأخرة' : WorkerTask::STATUS_LABELS[$t->status]])->all(), $n)
            ->method('المتأخرة: مفتوحة وتجاوزت تاريخ الاستحقاق. لا تقييم لأداء الأشخاص.')->source('المهام', $url)->details($url);
    }

    public function utilityAnomalies(array $e, ?string $utility): Answer
    {
        $q = OperationalAlert::where('company_id', $this->s->companyId())->where('status', 'active')->where('type', 'utility_anomaly');
        $this->located($q, $e);
        $meterQ = $this->located(Meter::where('company_id', $this->s->companyId())->where('status', 'active'), $e);
        if ($utility) $meterQ->where('utility_type', $utility);
        $meters = $meterQ->count();
        if ($utility) $q->whereIn('payload->meter_id', (clone $meterQ)->pluck('id')->all() ?: [-1]);
        $alerts = $q->with(['property:id,name', 'unit:id,code'])->latest('detected_at')->limit(10)->get();
        if ($meters === 0) return Answer::make(self::NOT_ENOUGH.' لا توجد عدادات نشطة'.($utility ? ' من هذا النوع' : '').' في '.$this->where($e).'.', 'utility_anomalies');
        if ($alerts->isEmpty()) return Answer::make('لم يُرصد استهلاك غير معتاد في '.$meters.' عداداً نشطاً في '.$this->where($e).'.', 'utility_anomalies')
            ->method('يُقارن استهلاك الشهر المكتمل الأخير بمتوسط الأشهر الثلاثة قبله؛ يلزم 4 أشهر مكتملة القراءات وتجاوز عتبة النسبة والكمية من الإعدادات.')
            ->caveat('العدادات التي تنقصها قراءات لا يمكن تقييمها؛ اسأل «هل توجد قراءات ناقصة هذا الشهر؟».')
            ->source('العدادات', route('meters.index'));
        return Answer::make('استهلاك غير معتاد يحتاج مراجعة: '.$alerts->count().' عداداً في '.$this->where($e).'. هذا مؤشر للتحقق وليس اتهاماً بسوء الاستخدام.', 'utility_anomalies')->title('استهلاك غير معتاد')
            ->table(['العقار / الوحدة', 'الدليل', 'تاريخ الرصد'], $alerts->map(fn ($a) => [($a->property?->name ?? '').($a->unit ? ' / '.$a->unit->code : ''), $a->reason, $a->detected_at?->format('Y-m-d')])->all())
            ->method('مقارنة استهلاك الشهر المكتمل الأخير بمتوسط الأشهر الثلاثة السابقة (من محرك التنبيهات).')
            ->source('مركز الإشعارات — تفاوت الاستهلاك', route('notifications.index', ['type' => 'utility_anomaly', 'view' => 'all']));
    }

    /** Real counts from the alert engine, filtered exactly like the notification center for this user. */
    public function attention(): Answer
    {
        $q = OperationalAlert::where('company_id', $this->s->companyId())->where('status', 'active');
        NotificationCenterController::applyVisibility($q, $this->s->user, $this->s->role);
        $by = (clone $q)->selectRaw('type, severity, COUNT(*) AS n')->groupBy('type', 'severity')->get();
        $types = NotificationCenterController::TYPES;
        $last = OperationalAlert::where('company_id', $this->s->companyId())->max('updated_at');
        if ($by->isEmpty()) {
            $a = Answer::make('لا توجد مسائل نشطة تحتاج متابعة في التنبيهات المتاحة لك حالياً.', 'attention_summary');
            if (!$last) $a->caveat('لم يُشغّل فحص التنبيهات لهذه الشركة بعد؛ يعمل تلقائياً كل ساعة أو من «فحص وتحديث التنبيهات».');
            return $a->source('مركز الإشعارات', route('notifications.index'));
        }
        $grouped = $by->groupBy('type')->map(fn ($g) => $g->sum('n'))->sortDesc();
        $total = $grouped->sum();
        $parts = $grouped->take(6)->map(fn ($n, $t) => $n.' '.($types[$t] ?? $t))->values()->implode('، ');
        $critical = $by->whereIn('severity', ['critical', 'high'])->sum('n');
        $a = Answer::make('لديك '.$total.' مسألة تحتاج المتابعة: '.$parts.'.'.($critical ? ' منها '.$critical.' بأهمية عالية أو حرجة.' : ''), 'attention_summary')->title('ما يحتاج متابعتك')
            ->table(['النوع', 'العدد'], $grouped->map(fn ($n, $t) => [$types[$t] ?? $t, $n])->values()->all())
            ->method('عدد التنبيهات النشطة المرئية لدورك وعقاراتك من محرك التنبيهات الداخلي.')
            ->source('مركز الإشعارات', route('notifications.index', ['view' => 'all']))->details(route('notifications.index', ['view' => 'all']));
        if ($last) $a->caveat('آخر تحديث للتنبيهات: '.\Carbon\Carbon::parse($last)->format('Y-m-d H:i').'.');
        return $a;
    }
}
