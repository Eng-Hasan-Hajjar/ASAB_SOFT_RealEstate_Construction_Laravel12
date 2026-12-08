<?php
namespace App\Http\Controllers;

use App\Models\{Company, Contact, Lease, MaintenanceTicket};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * V11-F27 — tenant maintenance request by mobile number, with identity verification.
 *
 * Off by default; a company admin enables it in Settings. Verification needs TWO things the tenant
 * holds: the mobile number on file AND the contract number of a current lease. Nothing about any
 * unit or person is revealed before both match, and a failure always gets the same generic message
 * (no hint which part was wrong). When one phone maps to several tenants/units, the contract number
 * picks exactly one lease. Attempts are rate limited per IP and per phone. The verified session is
 * bound to one company + lease and expires after 15 minutes.
 */
class MaintenancePortalController extends Controller
{
    private const TTL = 900;

    private function company(string $slug): Company
    {
        $company = Company::where('slug', $slug)->where('is_active', true)->firstOrFail();
        abort_unless($company->setting('maintenance_portal'), 404);
        return $company;
    }

    public static function phoneKey(?string $phone): string
    {
        $digits = preg_replace('/\D+/', '', strtr((string) $phone, ['٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4', '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9']));
        return strlen($digits) >= 8 ? substr($digits, -8) : '';
    }

    private function verified(Request $request, Company $company): ?Lease
    {
        $v = $request->session()->get('maintenance_portal');
        if (!$v || $v['company'] !== $company->id || $v['exp'] < time()) return null;
        return Lease::where('company_id', $company->id)->current()->with('unit.property')->find($v['lease']);
    }

    public function show(Request $request, string $slug)
    {
        $company = $this->company($slug);
        $lease = $this->verified($request, $company);
        return view('maintenance.portal', compact('company', 'lease'));
    }

    public function verify(Request $request, string $slug)
    {
        $company = $this->company($slug);
        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'contract_number' => ['required', 'string', 'max:90']]);
        $key = self::phoneKey($data['phone']);
        $limiterKeys = ['mp-ip:'.$request->ip(), 'mp-phone:'.$company->id.':'.$key];
        foreach ($limiterKeys as $k) {
            if (RateLimiter::tooManyAttempts($k, 5)) {
                return back()->withErrors(['phone' => 'محاولات كثيرة. حاول مرة أخرى بعد '.ceil(RateLimiter::availableIn($k) / 60).' دقيقة.']);
            }
        }
        $lease = null;
        if ($key !== '') {
            $contactIds = Contact::where('company_id', $company->id)->where('phone', 'like', '%'.substr($key, -4))->get(['id', 'phone'])
                ->filter(fn ($c) => self::phoneKey($c->phone) === $key)->pluck('id');
            $lease = Lease::where('company_id', $company->id)->current()->whereIn('contact_id', $contactIds)
                ->get()->first(fn ($l) => mb_strtolower(trim($l->contract_number)) === mb_strtolower(trim($data['contract_number'])));
        }
        if (!$lease) {
            foreach ($limiterKeys as $k) RateLimiter::hit($k, 600);
            return back()->withInput($request->only('phone'))->withErrors(['phone' => 'تعذر التحقق من البيانات. تأكد من رقم الجوال المسجل ورقم العقد الساري، أو تواصل مع إدارة العقار.']);
        }
        foreach ($limiterKeys as $k) RateLimiter::clear($k);
        $request->session()->regenerate();
        $request->session()->put('maintenance_portal', ['company' => $company->id, 'lease' => $lease->id, 'exp' => time() + self::TTL]);
        return redirect()->route('maintenance.portal', $company->slug);
    }

    public function store(Request $request, string $slug)
    {
        $company = $this->company($slug);
        $lease = $this->verified($request, $company);
        if (!$lease) return redirect()->route('maintenance.portal', $company->slug)->withErrors(['phone' => 'انتهت جلسة التحقق. أعد إدخال بياناتك.']);
        $data = $request->validate(['title' => ['required', 'string', 'max:180'], 'description' => ['nullable', 'string', 'max:3000'],
            'priority' => ['required', Rule::in(['medium', 'urgent'])]]);
        $ticket = MaintenanceTicket::create([
            'company_id' => $company->id, 'property_id' => $lease->unit->property_id, 'unit_id' => $lease->unit_id,
            'contact_id' => $lease->contact_id, 'lease_id' => $lease->id, 'title' => $data['title'], 'description' => $data['description'] ?? null,
            'priority' => $data['priority'], 'status' => 'open', 'source' => 'phone_portal', 'is_billable' => false,
        ]);
        Audit::record('created', 'tickets', $ticket->id, 'طلب صيانة من المستأجر عبر الجوال '.$ticket->reference, $company->id);
        $request->session()->forget('maintenance_portal');
        return redirect()->route('maintenance.portal', $company->slug)->with('portal_reference', $ticket->reference);
    }
}
