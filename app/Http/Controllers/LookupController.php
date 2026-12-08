<?php
namespace App\Http\Controllers;

use App\Models\{Contact, FinancialAccount, Lease, Property, Unit};
use App\Services\LocalAssistant;
use App\Support\PropertyAccess;
use Illuminate\Http\Request;

/**
 * V11 Phase 1 — server-side search for the unified Searchable Dropdown (remote mode).
 *
 * GET /lookup/{type}?q=...  →  {"results":[{"id":..,"text":"..","hint":".."}]}
 * Every query is scoped to the caller's company; property-scoped staff only see records on
 * properties granted to them; financial accounts are limited to finance roles. Unknown types 404.
 */
class LookupController extends CompanyBaseController
{
    private const LIMIT = 25;

    public function __invoke(Request $request, string $type)
    {
        $c = $this->companyId();
        $request->validate(['q' => ['nullable', 'string', 'max:100'], 'id' => ['nullable', 'integer']]);
        $term = trim((string) $request->query('q', ''));
        $like = QuickReceiptController::likePattern($term);
        $user = auth()->user();
        $restricted = PropertyAccess::restricted($user);
        $granted = $restricted ? PropertyAccess::grantedPropertyIds($user) : [];

        $rows = match ($type) {
            'properties' => Property::where('company_id', $c)
                ->when($restricted, fn ($q) => $q->whereIn('id', $granted))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('city', 'like', $like)))
                ->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn ($p) => ['id' => $p->id, 'text' => $p->name, 'hint' => $p->city]),
            'units' => Unit::where('company_id', $c)->with('property:id,name')
                ->when($restricted, fn ($q) => $q->whereIn('property_id', $granted))
                ->when($request->filled('property'), fn ($q) => $q->where('property_id', (int) $request->query('property')))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', 'like', $like)
                    ->orWhereHas('property', fn ($p) => $p->where('name', 'like', $like))))
                ->orderBy('code')->limit(self::LIMIT)->get()
                ->map(fn ($u) => ['id' => $u->id, 'text' => $u->code, 'hint' => $u->property?->name]),
            'contacts' => Contact::where('company_id', $c)
                ->when($restricted, fn ($q) => $q->whereIn('id', Lease::where('company_id', $c)
                    ->whereHas('unit', fn ($u) => $u->whereIn('property_id', $granted))->select('contact_id')))
                ->when($request->filled('type'), fn ($q) => $q->where('type', (string) $request->query('type')))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('phone', 'like', $like)))
                ->orderBy('name')->limit(self::LIMIT * 2)->get()
                ->filter(fn ($ct) => $term === '' || preg_match('/\d/u', $term) || str_contains(LocalAssistant::normalize($ct->name.' '.$ct->phone), LocalAssistant::normalize($term)))
                ->take(self::LIMIT)->values()
                ->map(fn ($ct) => ['id' => $ct->id, 'text' => $ct->name, 'hint' => $ct->phone]),
            'leases' => Lease::where('company_id', $c)->with(['contact:id,name', 'unit:id,code'])
                ->when($restricted, fn ($q) => $q->whereHas('unit', fn ($u) => $u->whereIn('property_id', $granted)))
                ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w->where('contract_number', 'like', $like)
                    ->orWhereHas('contact', fn ($ct) => $ct->where('name', 'like', $like))
                    ->orWhereHas('unit', fn ($u) => $u->where('code', 'like', $like))))
                ->orderByDesc('starts_on')->limit(self::LIMIT)->get()
                ->map(fn ($l) => ['id' => $l->id, 'text' => $l->contract_number, 'hint' => trim(($l->contact?->name ?? '').' · '.($l->unit?->code ?? ''), ' ·')]),
            'accounts' => $this->accounts($c, $term, $like),
            default => abort(404),
        };

        return response()->json(['results' => collect($rows)->values()]);
    }

    private function accounts(int $c, string $term, string $like)
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager', 'accountant'], true), 403);
        return FinancialAccount::where('company_id', $c)->where('is_active', true)
            ->when($term !== '', fn ($q) => $q->where('name', 'like', $like))
            ->orderBy('name')->limit(self::LIMIT)->get()
            ->map(fn ($a) => ['id' => $a->id, 'text' => $a->name, 'hint' => $a->type === 'cash' ? 'صندوق' : 'بنك']);
    }
}
