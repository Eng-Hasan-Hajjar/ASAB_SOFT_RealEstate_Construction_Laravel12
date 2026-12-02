<?php
namespace App\Support;

use App\Models\{Contact, Property, Unit};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * V10-F04 — Central deletion policy for administrative records.
 *
 * Financial and historical records (invoices, payments, vouchers, ledger
 * entries, utility readings, rental history) must never disappear because an
 * asset card was deleted. This guard answers two questions for every module
 * record before any delete is attempted:
 *
 *  - reasons(): hard blockers — even a soft delete would misrepresent live
 *    obligations (current lease, unpaid invoices, active meters, ...).
 *  - warnings(): soft blockers — related history that will be preserved, shown
 *    to the user in the confirmation dialog so the decision is informed.
 */
final class DeleteGuard
{
    /** @return array<int,array{key:string,label:string,count:int}> hard blockers */
    public static function reasons(Model $item): array
    {
        return match (true) {
            $item instanceof Property => self::propertyReasons($item),
            $item instanceof Unit => self::unitReasons($item),
            $item instanceof Contact => self::contactReasons($item),
            default => [],
        };
    }

    /** @return array<int,string> informational warnings (related history kept) */
    public static function warnings(Model $item): array
    {
        $warnings = [];
        if ($item instanceof Property) {
            if ($item->units()->count() > 0) {
                $warnings[] = 'العقار يحتوي '.$item->units()->count().' وحدة؛ ستبقى الوحدات محفوظة ويمكن مراجعتها من سلة المحذوفات.';
            }
            $expenses = DB::table('project_expenses')->where('company_id', $item->company_id)
                ->whereIn('construction_project_id', DB::table('construction_projects')->where('company_id', $item->company_id)->where('property_id', $item->id)->select('id'))
                ->count();
            if ($expenses > 0) $warnings[] = 'توجد مصروفات مشاريع مرتبطة بالعقار ستبقى في السجلات المالية.';
        }
        if ($item instanceof Unit) {
            $leases = $item->leases()->count();
            if ($leases > 0) $warnings[] = 'للوحدة '.$leases.' عقد/عقود سابقة أو مسودات؛ ستبقى محفوظة في الأرشيف.';
            if ($item->rentalHistory()->where('company_id', $item->company_id)->exists()) {
                $warnings[] = 'للوحدة سجل إيجارات تاريخي مستورد سيبقى محفوظاً.';
            }
        }
        if ($item instanceof Contact) {
            $leases = $item->leases()->count();
            if ($leases > 0) $warnings[] = 'للعميل '.$leases.' عقد/عقود مسجلة؛ ستبقى محفوظة في الأرشيف.';
        }
        return $warnings;
    }

    /** Can this record be restored safely right now? */
    public static function restoreBlockers(Model $item): array
    {
        if ($item instanceof Unit) {
            $property = Property::withTrashed()->find($item->property_id);
            if (! $property) return ['العقار الأب غير موجود؛ لا يمكن استرجاع الوحدة.'];
            if ($property->trashed()) return ['العقار الأب «'.$property->name.'» موجود في سلة المحذوفات؛ استرجعه أولاً.'];
        }
        return [];
    }

    /** @return array<int,array{key:string,label:string,count:int}> */
    private static function propertyReasons(Property $property): array
    {
        $reasons = [];
        $companyId = $property->company_id;
        $unitIds = $property->units()->select('id');

        $currentLeases = DB::table('leases')->where('company_id', $companyId)
            ->whereIn('unit_id', $unitIds)->where('status', 'active')
            ->where('starts_on', '<=', today()->toDateString())->where('ends_on', '>=', today()->toDateString())->count();
        if ($currentLeases > 0) {
            $reasons[] = ['key' => 'current_leases', 'label' => 'عقود إيجار سارية على وحدات العقار — أنهِ العقود أولاً', 'count' => $currentLeases];
        }

        $openInvoices = self::openInvoicesForUnits($companyId, $unitIds);
        if ($openInvoices > 0) {
            $reasons[] = ['key' => 'open_invoices', 'label' => 'فواتير غير مسددة مرتبطة بوحدات العقار', 'count' => $openInvoices];
        }

        $payments = self::paymentsForUnits($companyId, $unitIds);
        if ($payments > 0) {
            $reasons[] = ['key' => 'payments', 'label' => 'مدفوعات وسندات قبض مرتبطة بوحدات العقار (سجلات مالية محمية)', 'count' => $payments];
        }

        $meters = DB::table('meters')->where('company_id', $companyId)->where('property_id', $property->id)->where('status', 'active')->count();
        if ($meters > 0) {
            $reasons[] = ['key' => 'meters', 'label' => 'عدادات كهرباء/مياه نشطة على العقار — عطّلها أو انقلها أولاً', 'count' => $meters];
        }

        return $reasons;
    }

    /** @return array<int,array{key:string,label:string,count:int}> */
    private static function unitReasons(Unit $unit): array
    {
        $reasons = [];
        $companyId = $unit->company_id;

        $currentLeases = $unit->currentLeases()->count();
        if ($currentLeases > 0) {
            $reasons[] = ['key' => 'current_leases', 'label' => 'عقد إيجار ساري على الوحدة — أنهِ العقد أولاً', 'count' => $currentLeases];
        }

        $approved = $unit->approvedLeases()->count();
        if ($approved > 0) {
            $reasons[] = ['key' => 'approved_leases', 'label' => 'عقد معتمد (يبدأ لاحقاً) مرتبط بالوحدة', 'count' => $approved];
        }

        $reservations = $unit->currentReservations()->count();
        if ($reservations > 0) {
            $reasons[] = ['key' => 'reservations', 'label' => 'حجز مؤكد قائم على الوحدة', 'count' => $reservations];
        }

        $openInvoices = self::openInvoicesForUnits($companyId, [$unit->id]);
        if ($openInvoices > 0) {
            $reasons[] = ['key' => 'open_invoices', 'label' => 'فواتير غير مسددة مرتبطة بالوحدة', 'count' => $openInvoices];
        }

        $payments = self::paymentsForUnits($companyId, [$unit->id]);
        if ($payments > 0) {
            $reasons[] = ['key' => 'payments', 'label' => 'مدفوعات وسندات قبض مرتبطة بالوحدة (سجلات مالية محمية)', 'count' => $payments];
        }

        $meters = $unit->meters()->where('status', 'active')->count();
        if ($meters > 0) {
            $reasons[] = ['key' => 'meters', 'label' => 'عدادات نشطة على الوحدة — عطّلها أولاً', 'count' => $meters];
        }

        return $reasons;
    }

    /** @return array<int,array{key:string,label:string,count:int}> */
    private static function contactReasons(Contact $contact): array
    {
        $reasons = [];
        $companyId = $contact->company_id;

        $currentLeases = $contact->activeLeases()->where('company_id', $companyId)->count();
        if ($currentLeases > 0) {
            $reasons[] = ['key' => 'current_leases', 'label' => 'عقد إيجار ساري باسم العميل — أنهِ العقد أولاً', 'count' => $currentLeases];
        }

        $openInvoices = $contact->invoices()->where('company_id', $companyId)->where('status', '!=', 'paid')->count();
        if ($openInvoices > 0) {
            $reasons[] = ['key' => 'open_invoices', 'label' => 'فواتير غير مسددة باسم العميل', 'count' => $openInvoices];
        }

        $payments = DB::table('payments')->where('company_id', $companyId)
            ->whereIn('invoice_id', $contact->invoices()->where('company_id', $companyId)->select('id'))->count();
        if ($payments > 0) {
            $reasons[] = ['key' => 'payments', 'label' => 'مدفوعات وسندات قبض باسم العميل (سجلات مالية محمية)', 'count' => $payments];
        }

        if ($contact->rentalHistory()->where('company_id', $companyId)->exists()) {
            $reasons[] = ['key' => 'rental_history', 'label' => 'سجل إيجار تاريخي موثّق باسم العميل', 'count' => 1];
        }

        return $reasons;
    }

    private static function openInvoicesForUnits(int $companyId, $unitIds): int
    {
        return DB::table('invoices')->where('company_id', $companyId)->where('status', '!=', 'paid')
            ->whereIn('lease_id', DB::table('leases')->where('company_id', $companyId)->whereIn('unit_id', $unitIds)->select('id'))
            ->count();
    }

    private static function paymentsForUnits(int $companyId, $unitIds): int
    {
        return DB::table('payments')->where('company_id', $companyId)
            ->whereIn('invoice_id', DB::table('invoices')->where('company_id', $companyId)
                ->whereIn('lease_id', DB::table('leases')->where('company_id', $companyId)->whereIn('unit_id', $unitIds)->select('id'))
                ->select('id'))
            ->count();
    }
}
