<?php
namespace App\Http\Controllers;

use App\Models\{Contact, Property, Unit};
use App\Services\Audit;
use App\Support\DeleteGuard;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * V10-F04 — Recycle bin: review, restore and (rarely, admins only) permanently
 * purge soft-deleted administrative records. Everything is company-scoped and
 * every mutation is written to the audit trail.
 */
class RecycleBinController extends CompanyBaseController
{
    private const TYPES = [
        'properties' => ['model' => Property::class, 'label' => 'عقار', 'name' => 'name'],
        'units' => ['model' => Unit::class, 'label' => 'وحدة عقارية', 'name' => 'code'],
        'contacts' => ['model' => Contact::class, 'label' => 'عميل / مستأجر', 'name' => 'name'],
    ];

    private function canView(): void
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'لا تملك صلاحية عرض سلة المحذوفات.');
    }

    private function canRestore(): void
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'لا تملك صلاحية الاسترجاع.');
    }

    private function canPurge(): void
    {
        abort_unless($this->role() === 'company_admin', 403, 'الحذف النهائي متاح لمدير الشركة فقط.');
    }

    public function index(Request $request)
    {
        $this->canView();
        $companyId = $this->companyId();
        $data = $request->validate([
            'type' => ['nullable', Rule::in(array_keys(self::TYPES))],
            'q' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $entries = collect();
        foreach (self::TYPES as $type => $def) {
            if (! empty($data['type']) && $data['type'] !== $type) continue;
            $query = $def['model']::onlyTrashed()->where('company_id', $companyId)->with('deletedBy');
            if (! empty($data['q'])) {
                $search = trim($data['q']);
                $query->where($def['name'], 'like', '%'.$search.'%');
            }
            if (! empty($data['from'])) $query->whereDate('deleted_at', '>=', $data['from']);
            if (! empty($data['to'])) $query->whereDate('deleted_at', '<=', $data['to']);
            foreach ($query->latest('deleted_at')->limit(200)->get() as $item) {
                $entries->push((object) [
                    'type' => $type,
                    'type_label' => $def['label'],
                    'id' => $item->id,
                    'name' => (string) $item->{$def['name']},
                    'deleted_at' => $item->deleted_at,
                    'deleted_by' => $item->deletedBy?->name,
                    'item' => $item,
                ]);
            }
        }
        $entries = $entries->sortByDesc('deleted_at')->values();

        return view('recycle-bin.index', [
            'entries' => $entries,
            'filters' => $data,
            'types' => collect(self::TYPES)->map(fn ($t) => $t['label'])->all(),
            'canPurge' => $this->role() === 'company_admin',
        ]);
    }

    public function restore(string $type, int $id)
    {
        $this->canRestore();
        abort_unless(isset(self::TYPES[$type]), 404);
        $companyId = $this->companyId();
        $item = self::TYPES[$type]['model']::onlyTrashed()->where('company_id', $companyId)->findOrFail($id);

        $blockers = DeleteGuard::restoreBlockers($item);
        if ($blockers) return back()->withErrors(['record' => implode(' ', $blockers)]);

        // A restored unit code must not collide with a live unit in the same property.
        if ($item instanceof Unit) {
            $collision = Unit::where('company_id', $companyId)->where('property_id', $item->property_id)
                ->where('code', $item->code)->whereKeyNot($item->id)->exists();
            if ($collision) {
                return back()->withErrors(['record' => 'يوجد حالياً وحدة أخرى بنفس الرمز «'.$item->code.'» داخل العقار؛ عدّل رمز الوحدة الحالية أولاً.']);
            }
        }

        $item->deleted_by = null;
        $item->restore();
        $item->save();
        Audit::record('restored', $type, $item->id, 'استرجاع '.self::TYPES[$type]['label'].' من سلة المحذوفات');

        return back()->with('success', 'تم استرجاع السجل بنجاح.');
    }

    public function purge(Request $request, string $type, int $id)
    {
        $this->canPurge();
        abort_unless(isset(self::TYPES[$type]), 404);
        $companyId = $this->companyId();
        $item = self::TYPES[$type]['model']::onlyTrashed()->where('company_id', $companyId)->findOrFail($id);

        // Hard-delete is a last resort: the same relation policy applies, plus an
        // explicit typed confirmation so it can never happen by an accidental click.
        $reasons = DeleteGuard::reasons($item);
        if ($reasons) {
            return back()->withErrors(['record' => 'لا يمكن الحذف النهائي: '.collect($reasons)->map(fn ($r) => $r['label'])->implode('، ').'.']);
        }
        $data = $request->validate(['confirm_name' => ['required', 'string', 'max:255']]);
        $expected = (string) $item->{self::TYPES[$type]['name']};
        if (trim($data['confirm_name']) !== $expected) {
            return back()->withErrors(['record' => 'اسم التأكيد غير مطابق. اكتب اسم السجل تماماً كما هو ظاهر: «'.$expected.'».']);
        }

        $snapshot = $item->getAttributes();
        try {
            $item->forceDelete();
        } catch (\Throwable $e) {
            report($e);
            return back()->withErrors(['record' => 'تعذّر الحذف النهائي لارتباط السجل ببيانات أخرى محمية.']);
        }
        Audit::record('purged', $type, $id, 'حذف نهائي لسجل '.self::TYPES[$type]['label'].' من سلة المحذوفات', $companyId, $snapshot, null);

        return back()->with('success', 'تم الحذف النهائي للسجل.');
    }
}
