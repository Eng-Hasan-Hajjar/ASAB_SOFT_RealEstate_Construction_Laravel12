<?php
namespace App\Services\Assistant;

use App\Models\{Property, Unit};

/**
 * Shared helpers for the read-only query handlers. Every handler receives the request's AssistantScope
 * (company + grants + role) and resolved entities, uses SQL aggregation with bounded lists, and returns an
 * Answer with period, method and links. No handler writes to the database.
 */
abstract class Queries
{
    public const NO_RECORDS = 'لا توجد سجلات مطابقة ضمن البيانات المتاحة لهذه الشركة خلال الفترة المحددة.';
    public const NOT_ENOUGH = 'لا تتوفر بيانات كافية لإصدار تحليل موثوق حالياً.';
    public const NO_FINANCE = 'عرض المبالغ والتفاصيل المالية متاح للمحاسب والإدارة فقط. يمكنك طلب التقرير من المدير أو المحاسب.';

    public function __construct(protected AssistantScope $s) {}

    protected function property(array $e): ?Property { return $e['property'] ?? null; }
    protected function unit(array $e): ?Unit { return $e['unit'] ?? null; }

    protected function where(array $e): string
    {
        if ($u = $this->unit($e)) return 'الوحدة '.$u->code.' ('.($u->property?->name ?? '').')';
        if ($p = $this->property($e)) return 'العقار «'.$p->name.'»';
        return $this->s->restricted() ? 'العقارات المخوّلة لك' : 'كل عقارات الشركة';
    }

    /** Location query parameters for drill-down links (only ids the user can see). */
    protected function loc(array $e): array
    {
        if ($u = $this->unit($e)) return ['property_id' => $u->property_id, 'unit_id' => $u->id];
        if ($p = $this->property($e)) return ['property_id' => $p->id];
        return [];
    }

    /** Apply property/unit filter to a query whose rows carry property_id / unit_id. */
    protected function located($q, array $e, string $propertyCol = 'property_id', string $unitCol = 'unit_id')
    {
        $this->s->byProperty($q, $propertyCol);
        if ($u = $this->unit($e)) $q->where($unitCol, $u->id);
        elseif ($p = $this->property($e)) $q->where($propertyCol, $p->id);
        return $q;
    }

    /** Same filter for rows reached through a unit relation (leases, reservations, invoices via lease.unit). */
    protected function throughUnit($q, array $e, string $relation = 'unit')
    {
        $ids = $this->s->propertyIds;
        $u = $this->unit($e); $p = $this->property($e);
        if ($ids === null && !$u && !$p) return $q;
        return $q->whereHas($relation, function ($w) use ($ids, $u, $p) {
            if ($ids !== null) $w->whereIn('property_id', $ids ?: [-1]);
            if ($u) $w->whereKey($u->id); elseif ($p) $w->where('property_id', $p->id);
        });
    }

    protected function money($v): string { return $this->s->money($v); }
    protected function pct(float $part, float $whole): string { return $whole > 0 ? number_format($part * 100 / $whole, 1).'%' : '—'; }
    protected function financeOnly(string $intent): ?Answer { return $this->s->finance() ? null : Answer::make(self::NO_FINANCE, 'finance_access', 1); }
}
