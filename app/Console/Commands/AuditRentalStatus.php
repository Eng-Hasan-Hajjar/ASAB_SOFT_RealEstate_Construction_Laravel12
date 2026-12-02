<?php

namespace App\Console\Commands;

use App\Models\{Company, Property, Unit};
use App\Services\Audit;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * V10-F02 — realestate:audit-status
 *
 * Detects (and optionally repairs) contradictions between the administrative
 * status stored on units/properties and the actual lease evidence:
 *
 *   inactive/unknown + current lease   → should be occupied   (auto-fixable)
 *   occupied + no lease evidence       → should be available  (auto-fixable)
 *   maintenance + current lease        → conflict             (report only — deliberate states are never rewritten)
 *   property inactive + active leases  → conflict             (report only)
 *
 * Default is a safe DRY RUN. Corrections are applied only with --fix, and every
 * correction is written to the audit trail with its previous value.
 *
 * Examples:
 *   php artisan realestate:audit-status
 *   php artisan realestate:audit-status --company=3
 *   php artisan realestate:audit-status --company=omar-realty --property=12
 *   php artisan realestate:audit-status --company=3 --fix
 */
class AuditRentalStatus extends Command
{
    protected $signature = 'realestate:audit-status
        {--company= : Company id or slug (default: all companies)}
        {--property= : Limit to one property id}
        {--unit= : Limit to one unit id}
        {--fix : Apply the safe corrections (default: dry run)}';

    protected $description = 'Audit unit/property occupancy status against lease evidence (dry run unless --fix)';

    public function handle(): int
    {
        $fix = (bool) $this->option('fix');

        $companies = Company::query()
            ->when($this->option('company'), fn ($q, $v) => $q->where(fn ($x) => $x->where('id', is_numeric($v) ? (int) $v : -1)->orWhere('slug', $v)))
            ->orderBy('id')->get();
        if ($companies->isEmpty()) {
            $this->error('لم يتم العثور على الشركة المحددة.');
            return self::FAILURE;
        }

        $totals = ['inactive_with_lease' => 0, 'stale_occupied' => 0, 'unknown_status' => 0, 'maintenance_conflict' => 0, 'property_conflict' => 0, 'fixed' => 0];

        foreach ($companies as $company) {
            $this->line('');
            $this->info('=== '.$company->name.' (#'.$company->id.') ===');

            $units = Unit::where('company_id', $company->id)
                ->when($this->option('property'), fn ($q, $v) => $q->where('property_id', (int) $v))
                ->when($this->option('unit'), fn ($q, $v) => $q->whereKey((int) $v))
                ->withOccupancy()->orderBy('property_id')->orderBy('code')->get();

            foreach ($units as $unit) {
                $evidence = $unit->occupancy_status; // derived from live lease/reservation data
                $raw = (string) $unit->status;
                $label = 'وحدة '.$unit->code.' (#'.$unit->id.') — الحالة المخزنة: '.$raw.' — حسب العقود: '.$evidence;

                if (in_array($raw, ['inactive'], true) && $unit->current_leases_exists) {
                    $totals['inactive_with_lease']++;
                    $this->warn('[تناقض] '.$label);
                    if ($fix) $totals['fixed'] += $this->apply($unit, 'occupied', 'وحدة غير نشطة رغم وجود عقد ساري');
                    continue;
                }
                if (! in_array($raw, Unit::knownRawStatuses(), true)) {
                    $totals['unknown_status']++;
                    $this->warn('[قيمة غير معروفة] '.$label);
                    if ($fix && $unit->current_leases_exists) $totals['fixed'] += $this->apply($unit, 'occupied', 'حالة غير معروفة مع عقد ساري');
                    elseif ($fix) $totals['fixed'] += $this->apply($unit, 'inactive', 'حالة غير معروفة بدون عقد — تُركت للمراجعة الإدارية كغير نشطة');
                    continue;
                }
                if ($raw === 'occupied' && ! $unit->current_leases_exists && ! $unit->approved_leases_exists) {
                    $totals['stale_occupied']++;
                    $this->warn('[إشغال بلا عقد] '.$label);
                    if ($fix) $totals['fixed'] += $this->apply($unit, 'available', 'وحدة مؤجرة بلا عقد معتمد — أعيدت إلى متاحة');
                    continue;
                }
                if ($raw === 'maintenance' && $unit->current_leases_exists) {
                    $totals['maintenance_conflict']++;
                    $this->error('[صيانة مع عقد ساري — مراجعة يدوية] '.$label.' (لم تُعدّل تلقائياً)');
                    continue;
                }
            }

            // Administrative status of the property itself vs. live leases.
            $properties = Property::where('company_id', $company->id)
                ->when($this->option('property'), fn ($q, $v) => $q->whereKey((int) $v))
                ->where('status', '!=', 'active')
                ->whereHas('units.currentLeases')->get(['id', 'name', 'status']);
            foreach ($properties as $property) {
                $totals['property_conflict']++;
                $this->error('[عقار '.$property->status.' مع عقود سارية — مراجعة يدوية] عقار '.$property->name.' (#'.$property->id.')');
            }
        }

        $this->line('');
        $this->info('الملخص: غير نشطة مع عقد ساري = '.$totals['inactive_with_lease']
            .' | إشغال بلا عقد = '.$totals['stale_occupied']
            .' | حالات غير معروفة = '.$totals['unknown_status']
            .' | صيانة متناقضة (يدوي) = '.$totals['maintenance_conflict']
            .' | عقارات متناقضة (يدوي) = '.$totals['property_conflict']);

        if (! $fix) {
            $this->warn('وضع المعاينة (DRY RUN) — لم يتغير أي سجل. أعد التشغيل مع --fix لتطبيق التصحيحات الآمنة فقط.');
        } else {
            $this->info('تم تطبيق '.$totals['fixed'].' تصحيحاً آمناً وتوثيقها في سجل النشاطات.');
        }

        return self::SUCCESS;
    }

    private function apply(Unit $unit, string $status, string $reason): int
    {
        $before = $unit->status;
        DB::transaction(function () use ($unit, $status, $before, $reason) {
            $locked = Unit::where('company_id', $unit->company_id)->lockForUpdate()->findOrFail($unit->id);
            $locked->update(['status' => $status]);
            Audit::record('status_corrected', 'units', $locked->id, 'تصحيح حالة آلية: '.$reason, $unit->company_id, ['status' => $before], ['status' => $status]);
        });
        $this->info('  ✓ صُححت الوحدة '.$unit->code.': '.$before.' → '.$status);
        return 1;
    }
}
