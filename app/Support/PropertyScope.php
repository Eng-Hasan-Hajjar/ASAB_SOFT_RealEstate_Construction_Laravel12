<?php
namespace App\Support;

use App\Models\{Property, Unit};
use Illuminate\Support\Collection;

/** V13 — company + grant scoped option lists for property/unit pickers (unit options carry their property id). */
final class PropertyScope
{
    public static function properties(int $companyId): Collection
    {
        $q = Property::where('company_id', $companyId)->orderBy('name');
        PropertyAccess::scopeProperties($q, auth()->user());
        return $q->get(['id', 'name', 'city', 'district']);
    }

    public static function units(int $companyId): Collection
    {
        $q = Unit::where('company_id', $companyId)->orderBy('code');
        PropertyAccess::scopeByPropertyId($q, auth()->user());
        return $q->get(['id', 'code', 'property_id']);
    }
}
