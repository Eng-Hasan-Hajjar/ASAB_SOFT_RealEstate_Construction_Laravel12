<?php

namespace App\Services\Analytics;

use App\Models\{ConstructionProject, Invoice, Lease, LedgerEntry, MaintenanceTicket, Meter, Payment, ProjectExpense, Property, Reservation, Unit, User};
use App\Support\PropertyAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Single tenant/property/date scope for every V12 number and drill-down link.
 * No query in the analytics layer trusts a company_id supplied by the browser.
 */
final class AnalyticsContext
{
    public function __construct(
        public readonly int $companyId,
        public readonly User $user,
        public readonly CarbonImmutable $from,
        public readonly CarbonImmutable $to,
        public readonly ?int $propertyId = null,
        public readonly ?int $unitId = null,
        public readonly string $period = 'month',
    ) {}

    public static function fromRequest(Request $request, int $companyId, User $user): self
    {
        $data = $request->validate([
            'period' => ['nullable', Rule::in(['today', '7days', 'month', '3months', 'year', 'custom'])],
            'from' => ['nullable', 'date_format:Y-m-d', 'required_if:period,custom'],
            'to' => ['nullable', 'date_format:Y-m-d', 'required_if:period,custom', 'after_or_equal:from'],
            'property_id' => ['nullable', 'integer', Rule::exists('properties', 'id')->where('company_id', $companyId)],
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->where('company_id', $companyId)],
        ]);
        $period = $data['period'] ?? 'month';
        $today = CarbonImmutable::today();
        [$from, $to] = match ($period) {
            'today' => [$today, $today],
            '7days' => [$today->subDays(6), $today],
            '3months' => [$today->subMonthsNoOverflow(3)->addDay(), $today],
            'year' => [$today->subYear()->addDay(), $today],
            'custom' => [CarbonImmutable::parse($data['from']), CarbonImmutable::parse($data['to'])],
            default => [$today->startOfMonth(), $today],
        };
        $propertyId = isset($data['property_id']) ? (int) $data['property_id'] : null;
        $unitId = isset($data['unit_id']) ? (int) $data['unit_id'] : null;
        if ($propertyId !== null) {
            abort_unless(PropertyAccess::canViewProperty($user, $propertyId), 404);
        }
        if ($unitId !== null) {
            $unit = Unit::where('company_id', $companyId)->findOrFail($unitId);
            abort_unless(PropertyAccess::canViewProperty($user, $unit->property_id), 404);
            if ($propertyId !== null && (int) $unit->property_id !== $propertyId) {
                abort(422, 'الوحدة المختارة لا تتبع العقار المحدد.');
            }
            $propertyId = (int) $unit->property_id;
        }
        return new self($companyId, $user, $from, $to, $propertyId, $unitId, $period);
    }

    public function fromDate(): string { return $this->from->toDateString(); }
    public function toDate(): string { return $this->to->toDateString(); }
    public function label(): string { return $this->fromDate().' — '.$this->toDate(); }

    /** @return array{0:CarbonImmutable,1:CarbonImmutable} the immediately preceding, equally long period */
    public function previousPeriod(): array
    {
        $days = $this->from->diffInDays($this->to) + 1;
        $previousTo = $this->from->subDay();
        return [$previousTo->subDays($days - 1), $previousTo];
    }

    public function queryParameters(array $extra = []): array
    {
        return array_filter([
            'period' => $this->period,
            'from' => $this->fromDate(),
            'to' => $this->toDate(),
            'property_id' => $this->propertyId,
            'unit_id' => $this->unitId,
        ] + $extra, fn ($value) => $value !== null && $value !== '');
    }

    public function properties(): Builder
    {
        return PropertyAccess::scopeProperties(Property::where('company_id', $this->companyId), $this->user)
            ->when($this->propertyId, fn ($q, $id) => $q->whereKey($id));
    }

    public function units(): Builder
    {
        return PropertyAccess::scopeByPropertyId(Unit::where('company_id', $this->companyId), $this->user)
            ->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id))
            ->when($this->unitId, fn ($q, $id) => $q->whereKey($id));
    }

    public function leases(): Builder
    {
        $query = Lease::where('company_id', $this->companyId);
        $this->scopeLeaseLocation($query);
        return $query;
    }

    public function scopeLeaseLocation(Builder $query, string $relation = 'unit'): void
    {
        $propertyId = $this->propertyId;
        $unitId = $this->unitId;
        $ids = PropertyAccess::restricted($this->user) ? PropertyAccess::grantedPropertyIds($this->user) : null;
        $query->whereHas($relation, function ($unit) use ($propertyId, $unitId, $ids) {
            $unit->where('company_id', $this->companyId)
                ->when($ids !== null, fn ($q) => $q->whereIn('property_id', $ids))
                ->when($propertyId, fn ($q) => $q->where('property_id', $propertyId))
                ->when($unitId, fn ($q, $id) => $q->whereKey($id));
        });
    }

    public function invoices(): Builder
    {
        $query = Invoice::where('company_id', $this->companyId);
        // Restricted staff cannot infer manually entered, unlinked invoices either.
        if (PropertyAccess::restricted($this->user) || $this->propertyId || $this->unitId) {
            $this->scopeLeaseLocation($query, 'lease.unit');
        }
        return $query;
    }

    public function payments(): Builder
    {
        $query = Payment::where('company_id', $this->companyId);
        if (PropertyAccess::restricted($this->user) || $this->propertyId || $this->unitId) {
            $query->whereHas('invoice', fn ($invoice) => $this->scopeLeaseLocation($invoice, 'lease.unit'));
        }
        return $query;
    }

    public function ledger(): Builder
    {
        $query = LedgerEntry::where('company_id', $this->companyId);
        if (PropertyAccess::restricted($this->user)) {
            $query->whereIn('property_id', PropertyAccess::grantedPropertyIds($this->user));
        }
        return $query->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id))
            ->when($this->unitId, fn ($q, $id) => $q->where('unit_id', $id));
    }

    public function tickets(): Builder
    {
        return PropertyAccess::scopeByPropertyId(MaintenanceTicket::where('company_id', $this->companyId), $this->user)
            ->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id))
            ->when($this->unitId, fn ($q, $id) => $q->where('unit_id', $id));
    }

    public function meters(): Builder
    {
        return PropertyAccess::scopeByPropertyId(Meter::where('company_id', $this->companyId), $this->user)
            ->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id))
            ->when($this->unitId, fn ($q, $id) => $q->where('unit_id', $id));
    }

    public function reservations(): Builder
    {
        $query = Reservation::where('company_id', $this->companyId);
        if (PropertyAccess::restricted($this->user) || $this->propertyId || $this->unitId) {
            $query->whereHas('unit', function ($unit) {
                $unit->where('company_id', $this->companyId)
                    ->when(PropertyAccess::restricted($this->user), fn ($q) => $q->whereIn('property_id', PropertyAccess::grantedPropertyIds($this->user)))
                    ->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id))
                    ->when($this->unitId, fn ($q, $id) => $q->whereKey($id));
            });
        }
        return $query;
    }

    public function projects(): Builder
    {
        $query = ConstructionProject::where('company_id', $this->companyId);
        if (PropertyAccess::restricted($this->user)) {
            $query->whereIn('property_id', PropertyAccess::grantedPropertyIds($this->user));
        }
        return $query->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id));
    }

    public function projectExpenses(): Builder
    {
        $query = ProjectExpense::where('company_id', $this->companyId);
        if (PropertyAccess::restricted($this->user) || $this->propertyId) {
            $query->whereHas('project', function ($project) {
                $project->where('company_id', $this->companyId)
                    ->when(PropertyAccess::restricted($this->user), fn ($q) => $q->whereIn('property_id', PropertyAccess::grantedPropertyIds($this->user)))
                    ->when($this->propertyId, fn ($q, $id) => $q->where('property_id', $id));
            });
        }
        return $query;
    }

    public function financeVisible(): bool
    {
        return in_array($this->user->role, ['company_admin', 'manager', 'accountant'], true)
            || \App\Support\Workspace::role() === 'company_admin';
    }
}
