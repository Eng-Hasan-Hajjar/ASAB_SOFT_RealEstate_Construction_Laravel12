<?php

namespace App\Http\Controllers;

use App\Models\{Meter, MeterReading, Property, Unit};
use App\Services\{Audit, MeterConsumption};
use App\Support\PropertyAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class UtilityMeterController extends CompanyBaseController
{
    private const WRITE_ROLES = ['company_admin', 'manager', 'agent'];
    private const FINANCE_ROLES = ['company_admin', 'manager', 'accountant'];

    private function canWrite(): void
    {
        abort_unless(in_array($this->role(), self::WRITE_ROLES, true), 403);
    }

    private function financeVisible(): bool
    {
        return in_array($this->role(), self::FINANCE_ROLES, true);
    }

    private function findMeter(int $id): Meter
    {
        $meter = Meter::where('company_id', $this->companyId())->with(['unit', 'property'])->findOrFail($id);
        abort_unless(PropertyAccess::canViewProperty(request()->user(), $meter->property_id), 403);
        return $meter;
    }

    public function index(Request $request)
    {
        $c = $this->companyId();
        $filters = $request->validate([
            'utility_type' => ['nullable', Rule::in(Meter::TYPES)],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $c)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
        ]);
        $meters = PropertyAccess::scopeByPropertyId(
            Meter::where('company_id', $c)->with(['unit', 'property'])->withMax('readings', 'reading_date'),
            $request->user()
        )
            ->when($filters['utility_type'] ?? null, fn ($q, $type) => $q->utility($type))
            ->when($filters['property_id'] ?? null, fn ($q, $id) => $q->where('property_id', $id))
            ->when($filters['unit_id'] ?? null, fn ($q, $id) => $q->where('unit_id', $id))
            ->latest('id')->paginate(12)->withQueryString();
        $properties = PropertyAccess::scopeProperties(Property::where('company_id', $c), $request->user())->orderBy('name')->get(['id', 'name']);
        return view('meters.index', [
            'meters' => $meters,
            'properties' => $properties,
            'filters' => $filters,
            'canWrite' => in_array($this->role(), self::WRITE_ROLES, true),
        ]);
    }

    public function create(Request $request)
    {
        $this->canWrite();
        $c = $this->companyId();
        $units = PropertyAccess::scopeByPropertyId(
            Unit::where('company_id', $c)->with('property'), $request->user()
        )->orderBy('property_id')->orderBy('code')->get();
        $prefill = $request->validate(['unit_id' => ['nullable', 'integer']]);
        return view('meters.create', compact('units', 'prefill'));
    }

    public function store(Request $request)
    {
        $this->canWrite();
        $c = $this->companyId();
        $data = $request->validate([
            'unit_id' => ['required', 'integer', Rule::exists('units', 'id')->where('company_id', $c)],
            'utility_type' => ['required', Rule::in(Meter::TYPES)],
            'meter_number' => ['required', 'string', 'max:90', Rule::unique('meters', 'meter_number')->where('company_id', $c)],
            'tariff_per_unit' => ['nullable', 'numeric', 'gte:0', 'max:999999999.999999', 'decimal:0,6'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $unit = Unit::where('company_id', $c)->findOrFail($data['unit_id']);
        abort_unless(PropertyAccess::canViewProperty($request->user(), $unit->property_id), 403);
        $meter = Meter::create([
            ...$data,
            'company_id' => $c,
            'property_id' => $unit->property_id,
            'status' => 'active',
        ]);
        Audit::record('created', 'meters', $meter->id, 'إضافة عداد '.$meter->utility_type_label.' رقم '.$meter->meter_number);
        return redirect()->route('meters.show', $meter)->with('success', 'تم تسجيل العداد. أدخل الآن القراءة التأسيسية.');
    }

    public function show(Request $request, int $meter, MeterConsumption $service)
    {
        $record = $this->findMeter($meter);
        $readings = $record->readings()->orderByDesc('reading_date')->orderByDesc('id')->limit(60)->get();
        $month = now();
        $summary = $service->periodConsumption($record, $month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString());
        $tenant = $service->tenantsForPeriod($record->unit, $month->copy()->startOfMonth()->toDateString(), $month->copy()->endOfMonth()->toDateString());
        return view('meters.show', [
            'meter' => $record,
            'readings' => $readings,
            'summary' => $summary,
            'tenant' => $tenant,
            'monthLabel' => $month->translatedFormat('F Y'),
            'canWrite' => in_array($this->role(), self::WRITE_ROLES, true),
            'financeVisible' => $this->financeVisible(),
        ]);
    }

    public function update(Request $request, int $meter)
    {
        $this->canWrite();
        $record = $this->findMeter($meter);
        $data = $request->validate([
            'tariff_per_unit' => ['nullable', 'numeric', 'gte:0', 'max:999999999.999999', 'decimal:0,6'],
            'status' => ['required', Rule::in(['active', 'replaced', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $record->update($data);
        Audit::record('updated', 'meters', $record->id, 'تحديث بيانات عداد '.$record->meter_number);
        return back()->with('success', 'تم تحديث بيانات العداد.');
    }

    public function storeReading(Request $request, int $meter, MeterConsumption $service)
    {
        $this->canWrite();
        $record = $this->findMeter($meter);
        abort_if($record->status !== 'active', 422, 'العداد غير نشط؛ لا يمكن تسجيل قراءات عليه.');
        $data = $request->validate([
            'reading_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.today()->toDateString()],
            'value' => ['required', 'numeric', 'gte:0', 'max:999999999999.999', 'decimal:0,3'],
            'is_reset' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $service->recordReading($record, $data['reading_date'], (float) $data['value'], (bool) ($data['is_reset'] ?? false), $data['notes'] ?? null, $request->user()->id);
        Audit::record('created', 'meter_readings', $record->id, 'تسجيل قراءة عداد '.$record->meter_number.' بتاريخ '.$data['reading_date']);
        return back()->with('success', 'تم حفظ القراءة واحتساب الاستهلاك.');
    }

    /** عرض استهلاك الوحدة: كل عداداتها مع آخر 12 شهراً. */
    public function unit(Request $request, int $unit, MeterConsumption $service)
    {
        $c = $this->companyId();
        $record = Unit::where('company_id', $c)->with('property')->findOrFail($unit);
        abort_unless(PropertyAccess::canViewProperty($request->user(), $record->property_id), 403);
        $meters = Meter::where('company_id', $c)->where('unit_id', $record->id)->orderBy('utility_type')->get();
        $months = collect(range(0, 11))->map(fn ($i) => now()->subMonthsNoOverflow($i));
        $rows = [];
        foreach ($meters as $m) {
            foreach ($months as $month) {
                $from = $month->copy()->startOfMonth()->toDateString();
                $to = $month->copy()->endOfMonth()->toDateString();
                $summary = $service->periodConsumption($m, $from, $to);
                $tenant = $service->tenantsForPeriod($record, $from, $to);
                $rows[] = ['meter' => $m, 'month' => $month->copy(), 'summary' => $summary, 'tenant' => $tenant];
            }
        }
        return view('meters.unit', [
            'unit' => $record,
            'meters' => $meters,
            'rows' => $rows,
            'financeVisible' => $this->financeVisible(),
        ]);
    }
}
