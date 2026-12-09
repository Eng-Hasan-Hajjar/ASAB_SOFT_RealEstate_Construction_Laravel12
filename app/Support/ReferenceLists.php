<?php
namespace App\Support;

use App\Models\ReferenceValue;
use Illuminate\Support\Collection;

/**
 * V11-F34/F36 — company-managed extra options for selected dropdowns of the module catalogue.
 *
 * Only lists whose values are plain descriptive codes (no business logic branches on them) are
 * extendable; built-in options always remain. Custom codes are prefixed "c_" so they can never
 * collide with a built-in code. Active custom values are merged into the module definitions
 * (and therefore into form options AND server validation); deactivated values stay readable on
 * old records but can no longer be chosen. A value used by any record cannot be deleted.
 */
final class ReferenceLists
{
    /** list_key => [module, field, model table, column, title] */
    public const EXTENDABLE = [
        'properties.category' => ['module' => 'properties', 'field' => 'category', 'table' => 'properties', 'title' => 'تصنيفات العقارات'],
        'units.type' => ['module' => 'units', 'field' => 'type', 'table' => 'units', 'title' => 'أنواع الوحدات'],
        'projects.type' => ['module' => 'projects', 'field' => 'type', 'table' => 'construction_projects', 'title' => 'أنواع مشاريع المقاولات'],
        'expenses.category' => ['module' => 'expenses', 'field' => 'category', 'table' => 'project_expenses', 'title' => 'فئات مصروفات المشاريع'],
        'leads.interest' => ['module' => 'leads', 'field' => 'interest', 'table' => 'leads', 'title' => 'أنواع اهتمام العملاء المحتملين'],
        // V13 — extra disbursement categories (posted to the ledger as "other" operating expense).
        'vouchers.expense' => ['module' => 'vouchers', 'field' => 'kind', 'table' => 'vouchers', 'title' => 'تصنيفات إضافية لسند الصرف'],
    ];
    private const CACHE = 'v11.reference-values';

    /** @return Collection<int,ReferenceValue> */
    public static function values(int $companyId): Collection
    {
        $cache = app()->bound(self::CACHE) ? app(self::CACHE) : [];
        if (!isset($cache[$companyId])) {
            $cache[$companyId] = \Illuminate\Support\Facades\Schema::hasTable('reference_values')
                ? ReferenceValue::where('company_id', $companyId)->orderBy('sort')->orderBy('label')->get() : collect();
            app()->instance(self::CACHE, $cache);
        }
        return $cache[$companyId];
    }

    public static function forget(): void { app()->instance(self::CACHE, []); }

    /** Merge the company's ACTIVE custom options into a module catalogue array. */
    public static function merge(array $modules, ?int $companyId): array
    {
        if (!$companyId) return $modules;
        foreach (self::values($companyId)->where('is_active', true)->groupBy('list_key') as $key => $rows) {
            $def = self::EXTENDABLE[$key] ?? null;
            if (!$def || !isset($modules[$def['module']]['fields'][$def['field']]['options'])) continue;
            foreach ($rows as $row) $modules[$def['module']]['fields'][$def['field']]['options'][$row->code] = $row->label;
        }
        return $modules;
    }

    /** Readable label for a stored code, including deactivated custom values. */
    public static function label(?int $companyId, string $listKey, string $code): ?string
    {
        if (!$companyId) return null;
        return self::values($companyId)->where('list_key', $listKey)->firstWhere('code', $code)?->label;
    }

    public static function builtIn(string $listKey): array
    {
        if ($listKey === 'vouchers.expense') return array_map(fn ($d) => $d[0], VoucherKinds::DISBURSEMENTS);
        $def = self::EXTENDABLE[$listKey];
        return config('modules.'.$def['module'].'.fields.'.$def['field'].'.options', []);
    }

    public static function inUse(int $companyId, string $listKey, string $code): bool
    {
        $def = self::EXTENDABLE[$listKey];
        return \Illuminate\Support\Facades\DB::table($def['table'])->where('company_id', $companyId)->where($def['field'], $code)->exists();
    }
}
