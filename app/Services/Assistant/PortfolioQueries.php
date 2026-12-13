<?php
namespace App\Services\Assistant;

use App\Models\{Contact, Lease, Property, Reservation, Unit};

/** Properties, units, occupancy, tenants, leases and reservations. */
final class PortfolioQueries extends Queries
{
    private function units(array $e)
    {
        return $this->located(Unit::where('company_id', $this->s->companyId()), $e);
    }

    public function unitsByStatus(string $state, string $intent, array $e): Answer
    {
        $labels = ['available' => 'المتاحة (الشاغرة)', 'occupied' => 'المؤجرة', 'inactive' => 'غير النشطة', 'reserved' => 'المحجوزة حالياً', 'maintenance' => 'تحت الصيانة'];
        $count = (clone $this->units($e))->occupancy($state)->count();
        $total = (clone $this->units($e))->count();
        $rows = (clone $this->units($e))->occupancy($state)->with(['property:id,name', 'currentLeases.contact:id,name'])->orderBy('property_id')->orderBy('code')->limit(10)->get();
        $table = $rows->map(fn ($u) => $state === 'occupied'
            ? [$u->property?->name, $u->code, $u->currentLeases->first()?->contact?->name ?? 'مستأجر غير محدد', $u->currentLeases->first()?->ends_on]
            : [$u->property?->name, $u->code, $u->type, $this->s->finance() || !$this->s->restricted() ? $this->money($u->monthly_rent) : '—'])->all();
        $text = 'الوحدات '.$labels[$state].' في '.$this->where($e).': '.$count.' من أصل '.$total.' وحدة.';
        if ($count === 0) $text .= "\n".'لا توجد وحدات بهذه الحالة ضمن البيانات المتاحة لك.';
        else $text .= "\n".$rows->map(fn ($u) => '• '.$u->property?->name.' / '.$u->code.($state === 'occupied' ? ' — '.($u->currentLeases->first()?->contact?->name ?? 'مستأجر غير محدد') : ($state === 'available' ? ' — '.$this->money($u->monthly_rent).' شهرياً' : '')))->implode("\n");
        if ($state === 'inactive' && $count > 0) $text .= "\n".'إن كانت بعض هذه الوحدات مؤجرة فعلياً، نفّذ أمر المراجعة: realestate:audit-status لتصحيح الحالات من بيانات الاستيراد.';
        $url = route('modules.index', ['units', 'f' => ['status' => $state]] + $this->loc($e));
        return Answer::make($text, $intent)->title('الوحدات '.$labels[$state])
            ->table($state === 'occupied' ? ['العقار', 'الوحدة', 'المستأجر الحالي', 'نهاية العقد'] : ['العقار', 'الوحدة', 'النوع', 'الإيجار الشهري'], $table, $count)
            ->method('حالة الإشغال مشتقة من العقود السارية والحجوزات الحالية (نفس منطق قائمة الوحدات)، لا من عمود الحالة وحده.')
            ->filter('الحالة', $labels[$state])->filter('النطاق', $this->where($e))
            ->source('قائمة الوحدات بنفس الفلتر', $url)->details($url)
            ->remember(['status' => $state])->suggest('ما نسبة الإشغال لكل عقار؟', 'ما العقود التي تنتهي خلال 30 يوماً؟');
    }

    public function occupiedProperties(array $e): Answer
    {
        $q = Property::where('company_id', $this->s->companyId());
        $this->s->byProperty($q, 'id');
        $props = $q->withCount(['units', 'units as occupied_count' => fn ($u) => $u->occupancy('occupied')])->orderByDesc('occupied_count')->limit(50)->get();
        $with = $props->where('occupied_count', '>', 0);
        $text = 'العقارات التي فيها وحدات مؤجرة: '.$with->count().' من '.$props->count().' عقاراً.'.($with->isEmpty() ? "\n".'لا توجد وحدات مؤجرة حالياً ضمن العقارات المتاحة لك.' : '');
        return Answer::make($text, 'occupied_properties')->title('العقارات المؤجرة')
            ->table(['العقار', 'الوحدات', 'المؤجرة', 'نسبة الإشغال'], $with->take(10)->map(fn ($p) => [$p->name, $p->units_count, $p->occupied_count, $this->pct($p->occupied_count, $p->units_count)])->all(), $with->count())
            ->method('عدد الوحدات ذات العقد الساري في كل عقار.')
            ->source('العقارات', route('modules.index', 'properties'))->source('الوحدات المؤجرة', route('modules.index', ['units', 'f' => ['status' => 'occupied']]))
            ->suggest('ما الوحدات الشاغرة؟', 'ما نسبة الإشغال؟');
    }

    public function occupancy(array $e): Answer
    {
        $states = [];
        foreach (['occupied', 'available', 'reserved', 'inactive', 'maintenance'] as $st) $states[$st] = (clone $this->units($e))->occupancy($st)->count();
        $total = (clone $this->units($e))->count();
        if ($total === 0) return Answer::make('لا توجد وحدات مسجلة في '.$this->where($e).'.', 'occupancy');
        $operable = $total - $states['inactive'] - $states['maintenance'];
        $text = 'نسبة الإشغال في '.$this->where($e).': '.$this->pct($states['occupied'], $operable).' ('.$states['occupied'].' مؤجرة من '.$operable.' وحدة قابلة للتأجير)، ونسبة الشغور '.$this->pct($states['available'], $operable).'.'
            ."\n".'إجمالي الوحدات '.$total.': متاحة '.$states['available'].'، محجوزة '.$states['reserved'].'، غير نشطة '.$states['inactive'].'، تحت الصيانة '.$states['maintenance'].'.';
        $a = Answer::make($text, 'occupancy')->title('الإشغال والشغور')
            ->method('الإشغال = المؤجرة ÷ (إجمالي الوحدات − غير النشطة − تحت الصيانة)؛ الحالة من العقود السارية.')
            ->filter('النطاق', $this->where($e))->source('الوحدات', route('modules.index', ['units'] + $this->loc($e)));
        if (!$this->property($e) && !$this->unit($e)) {
            $q = Property::where('company_id', $this->s->companyId()); $this->s->byProperty($q, 'id');
            $props = $q->withCount(['units', 'units as occ' => fn ($u) => $u->occupancy('occupied'), 'units as vac' => fn ($u) => $u->occupancy('available'), 'units as off' => fn ($u) => $u->whereIn('status', ['inactive', 'maintenance'])->whereDoesntHave('currentLeases')])
                ->whereHas('units')->orderByDesc('vac')->limit(10)->get();
            $a->table(['العقار', 'الوحدات', 'مؤجرة', 'شاغرة', 'الإشغال'], $props->map(fn ($p) => [$p->name, $p->units_count, $p->occ, $p->vac, $this->pct($p->occ, $p->units_count - $p->off)])->all())
                ->caveat('الجدول مرتب من الأعلى شغوراً.');
        }
        return $a->suggest('ما الوحدات الشاغرة؟', 'أي عقار يحقق أفضل صافي تدفق نقدي؟');
    }

    public function portfolio(array $e): Answer
    {
        $pq = Property::where('company_id', $this->s->companyId()); $this->s->byProperty($pq, 'id');
        $props = $pq->count();
        $units = (clone $this->units($e))->count();
        $occ = (clone $this->units($e))->occupancy('occupied')->count();
        $avail = (clone $this->units($e))->occupancy('available')->count();
        return Answer::make('لديك '.$props.' عقاراً و'.$units.' وحدة: '.$occ.' مؤجرة و'.$avail.' متاحة.', 'portfolio')
            ->source('العقارات', route('modules.index', 'properties'))->source('الوحدات', route('modules.index', 'units'));
    }

    public function tenants(string $q, array $e): Answer
    {
        $c = $this->s->companyId();
        $leaseFilter = fn ($l) => $this->throughUnit($l->where('company_id', $c), $e);
        $current = Contact::where('company_id', $c)->where('type', 'tenant')->whereHas('leases', fn ($l) => $leaseFilter($l)->current());
        $former = Contact::where('company_id', $c)->where('type', 'tenant')
            ->whereHas('leases', fn ($l) => $leaseFilter($l)->where(fn ($w) => $w->whereIn('status', ['ended', 'cancelled'])->orWhereDate('ends_on', '<', today())))
            ->whereDoesntHave('leases', fn ($l) => $leaseFilter($l)->current());
        $wantsFormer = ArabicText::hasAny($q, Lexicon::CONCEPTS['former']);
        $list = ($wantsFormer ? clone $former : clone $current)->orderBy('name')->limit(10)->get(['id', 'name', 'phone']);
        $cc = (clone $current)->count(); $fc = (clone $former)->count();
        $text = 'المستأجرون الحاليون (بعقد ساري) في '.$this->where($e).': '.$cc.'، والسابقون (عقودهم منتهية ولا عقد ساري لهم): '.$fc.'.';
        return Answer::make($text, 'tenants')->title($wantsFormer ? 'المستأجرون السابقون' : 'المستأجرون الحاليون')
            ->table(['الاسم', 'الجوال'], $list->map(fn ($t) => [$t->name, $this->s->role === 'viewer' ? '—' : $t->phone])->all(), $wantsFormer ? $fc : $cc)
            ->method('مستأجر حالي = له عقد معتمد يغطي تاريخ اليوم.')
            ->source('جهات الاتصال (المستأجرون)', route('modules.index', ['contacts', 'f' => ['type' => 'tenant']]))->source('العقود السارية', route('leases.index', ['alert' => 'current'] + $this->loc($e)));
    }

    public function expiringLeases(string $q, array $e): Answer
    {
        $days = $e['days'] ?? 30;
        $base = $this->throughUnit(Lease::where('company_id', $this->s->companyId())->current()->whereDate('ends_on', '<=', today()->addDays($days)->toDateString()), $e);
        $count = (clone $base)->count();
        $rows = $base->with(['unit.property:id,name', 'contact:id,name'])->orderBy('ends_on')->limit(10)->get();
        $text = 'العقود الحالية التي تنتهي خلال '.$days.' يوماً في '.$this->where($e).': '.$count.'.'.($count ? '' : "\n".'لا يوجد حالياً.');
        foreach ($rows as $l) $text .= "\n".'• '.$l->contract_number.' — الوحدة '.$l->unit?->code.' — '.$l->ends_on;
        return Answer::make($text, 'expiring_leases')->title('عقود قريبة الانتهاء')
            ->table(['العقد', 'المستأجر', 'العقار / الوحدة', 'تاريخ الانتهاء'], $rows->map(fn ($l) => [$l->contract_number, $l->contact?->name, ($l->unit?->property?->name ?? '').' / '.$l->unit?->code, $l->ends_on])->all(), $count)
            ->filter('خلال', $days.' يوماً')->method('عقود معتمدة سارية اليوم وتاريخ نهايتها ضمن المدة.')
            ->source('العقود القريبة من الانتهاء', route('leases.index', ['alert' => 'expiring'] + $this->loc($e)))->details(route('leases.index', ['alert' => 'expiring'] + $this->loc($e)))
            ->remember(['days' => $days]);
    }

    public function endedLeases(array $e): Answer
    {
        $c = $this->s->companyId();
        $base = $this->throughUnit(Lease::where('company_id', $c)->where(fn ($l) => $l->where('status', 'ended')->orWhere(fn ($x) => $x->where('status', 'active')->whereDate('ends_on', '<', today()->toDateString()))), $e);
        $count = (clone $base)->count();
        $open = $this->throughUnit(Lease::where('company_id', $c)->where('status', 'active')->whereDate('ends_on', '<', today()->toDateString()), $e)->count();
        $rows = $base->with(['unit:id,code', 'contact:id,name'])->latest('ends_on')->limit(10)->get();
        $text = 'العقود المنتهية المسجلة في '.$this->where($e).': '.$count.'، منها '.$open.' انتهت مدتها وما زالت بحالة «ساري» دون إغلاق أو تجديد.';
        return Answer::make($text, 'ended_leases')->title('العقود المنتهية')
            ->table(['العقد', 'المستأجر', 'الوحدة', 'الانتهاء', 'الحالة'], $rows->map(fn ($l) => [$l->contract_number, $l->contact?->name, $l->unit?->code, $l->ends_on, $l->status === 'active' ? 'غير مغلق' : 'منتهٍ'])->all(), $count)
            ->source('عقود منتهية غير مغلقة', route('leases.index', ['alert' => 'expired_open'] + $this->loc($e)));
    }

    public function leasesSummary(array $e): Answer
    {
        $base = fn () => $this->throughUnit(Lease::where('company_id', $this->s->companyId()), $e);
        $current = $base()->current()->count();
        $soon = $base()->current()->whereDate('ends_on', '<=', today()->addDays(30)->toDateString())->count();
        $upcoming = $base()->where('status', 'active')->whereDate('starts_on', '>', today()->toDateString())->count();
        return Answer::make('العقود السارية في '.$this->where($e).': '.$current.'، منها '.$soon.' تنتهي خلال 30 يوماً. عقود معتمدة تبدأ لاحقاً: '.$upcoming.'.', 'leases_summary')
            ->source('العقود السارية', route('leases.index', ['alert' => 'current'] + $this->loc($e)));
    }

    public function reservations(array $e): Answer
    {
        $c = $this->s->companyId();
        $base = fn () => $this->throughUnit(Reservation::where('company_id', $c)->whereIn('status', ['pending', 'confirmed']), $e);
        $today = today()->toDateString();
        $inHouse = $base()->whereDate('check_in', '<=', $today)->whereDate('check_out', '>', $today)->count();
        $upcoming = $base()->whereDate('check_in', '>', $today)->whereDate('check_in', '<=', today()->addDays(30)->toDateString());
        $rows = (clone $upcoming)->with('unit:id,code')->orderBy('check_in')->limit(10)->get();
        return Answer::make('الحجوزات المقيمة حالياً في '.$this->where($e).': '.$inHouse.'، والقادمة خلال 30 يوماً: '.(clone $upcoming)->count().'.', 'reservations')
            ->table(['المرجع', 'الوحدة', 'الوصول', 'المغادرة'], $rows->map(fn ($r) => [$r->reference, $r->unit?->code, $r->check_in?->format('Y-m-d'), $r->check_out?->format('Y-m-d')])->all())
            ->source('الحجوزات القادمة', route('reservations.index', ['view' => 'upcoming'] + $this->loc($e)));
    }
}
