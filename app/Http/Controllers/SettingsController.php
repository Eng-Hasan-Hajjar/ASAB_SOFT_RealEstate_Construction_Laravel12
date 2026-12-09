<?php
namespace App\Http\Controllers;

use App\Models\{Invoice, LedgerEntry, Payment, PaymentMethod, ReferenceValue};
use App\Services\Audit;
use App\Support\{PaymentMethods, ReferenceLists, Workspace};
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V11-F31–F37 — company settings & definitions.
 *
 * Permissions: company identity, optional modules and the tenant portal are company_admin only
 * (the platform owner acting in the workspace counts as company_admin). Payment methods and
 * dropdown reference values can be managed by company_admin and manager. Everyone else: 403.
 *
 * Currency (F33): the base currency is shown but multi-currency accounting is deliberately NOT
 * enabled — it needs exchange rates, per-transaction currency, revaluation and reports. Changing
 * the base currency is refused once any financial record exists.
 */
class SettingsController extends CompanyBaseController
{
    private function manager(): void { abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'الإعدادات متاحة لمدير الشركة والمدير فقط.'); }
    private function admin(): void { abort_unless($this->role() === 'company_admin', 403, 'هذا الإعداد متاح لمدير الشركة فقط.'); }

    public function index(Request $request)
    {
        $this->manager();
        $c = $this->companyId();
        $company = Workspace::company();
        $methods = PaymentMethods::all($c);
        $usedMethods = Payment::where('company_id', $c)->distinct()->pluck('method')->all();
        $refValues = ReferenceLists::values($c)->groupBy('list_key');
        $hasFinance = $this->hasFinancialRecords($c);
        $templates = \App\Models\PrintTemplate::where('company_id', $c)->orderByDesc('is_default')->orderBy('name')->get();
        $tab = in_array($request->query('tab'), ['company', 'methods', 'currency', 'lists', 'modules', 'printing'], true) ? $request->query('tab') : 'company';
        return view('settings.index', compact('company', 'methods', 'usedMethods', 'refValues', 'hasFinance', 'templates', 'tab'));
    }

    private function hasFinancialRecords(int $c): bool
    {
        return Invoice::where('company_id', $c)->exists() || Payment::where('company_id', $c)->exists() || LedgerEntry::where('company_id', $c)->exists();
    }

    public function updateCompany(Request $request)
    {
        $this->admin();
        $company = Workspace::company();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:160'],
            'city' => ['nullable', 'string', 'max:100'], 'address' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:60'], 'commercial_register' => ['nullable', 'string', 'max:60'],
            'document_footer' => ['nullable', 'string', 'max:500'],
            'app_name' => ['nullable', 'string', 'max:80'],
            // Raster images only: SVG can carry script and is refused.
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
            'remove_logo' => ['nullable', 'boolean'],
        ]);
        $appName = trim((string) ($data['app_name'] ?? ''));
        unset($data['app_name']);
        $before = $company->only(array_keys($data));
        if ($request->hasFile('logo')) {
            $name = 'company-logos/'.$company->id.'-'.Str::random(12).'.'.$request->file('logo')->extension();
            // Stored under storage/app (outside public/), the location Company::documentLogoPath() reads.
            $request->file('logo')->move(storage_path('app/'.dirname($name)), basename($name));
            $data['logo_path'] = $name;
        } elseif ($request->boolean('remove_logo')) {
            $data['logo_path'] = null;
        }
        unset($data['logo'], $data['remove_logo']);
        $company->update($data);
        $company->putSettings(['branding.app_name' => $appName !== '' ? $appName : $company->name]);
        Audit::record('updated', 'companies', $company->id, 'تعديل بيانات الشركة وهويتها', null, $before, $company->only(array_keys($before)));
        return redirect()->route('settings.index', ['tab' => 'company'])->with('success', 'تم حفظ بيانات الشركة.');
    }

    public function logo()
    {
        $company = Workspace::company();
        $path = $company?->documentLogoPath();
        abort_unless($path, 404);
        return response()->file($path, ['Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function updateModules(Request $request)
    {
        $this->admin();
        $company = Workspace::company();
        $data = $request->validate([
            'construction' => ['nullable', 'boolean'], 'crm' => ['nullable', 'boolean'], 'maintenance_portal' => ['nullable', 'boolean'],
            'lease_alert_days' => ['required', 'integer', 'min:7', 'max:180'],
            'expense_increase_percent' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'expense_increase_minimum' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'utility_increase_percent' => ['nullable', 'numeric', 'min:1', 'max:1000'],
            'utility_increase_absolute' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            // V13: voucher approval threshold (empty = no approval step) and rent-due auto issue horizon.
            'voucher_approval_threshold' => ['nullable', 'numeric', 'min:0', 'max:999999999999'],
            'rent_issue_horizon_days' => ['nullable', 'integer', 'min:0', 'max:366'],
        ]);
        if ($request->has('voucher_approval_threshold') || $request->has('rent_issue_horizon_days')) {
            $company->putSettings([
                'vouchers.approval_threshold' => ($data['voucher_approval_threshold'] ?? null) === null ? null : (float) $data['voucher_approval_threshold'],
                'rent.issue_horizon_days' => (int) ($data['rent_issue_horizon_days'] ?? $company->setting('rent.issue_horizon_days', 31)),
            ]);
        }
        $company->putSettings([
            'modules.construction' => $request->boolean('construction'), 'modules.crm' => $request->boolean('crm'),
            'maintenance_portal' => $request->boolean('maintenance_portal'), 'lease_alert_days' => (int) $data['lease_alert_days'],
            // Nullable for backwards-compatible V11 requests; retain the saved/default threshold when omitted.
            'analytics.expense_increase_percent' => (float) ($data['expense_increase_percent'] ?? $company->setting('analytics.expense_increase_percent', 30)),
            'analytics.expense_increase_minimum' => (float) ($data['expense_increase_minimum'] ?? $company->setting('analytics.expense_increase_minimum', 1000)),
            'analytics.utility_increase_percent' => (float) ($data['utility_increase_percent'] ?? $company->setting('analytics.utility_increase_percent', 50)),
            'analytics.utility_increase_absolute' => (float) ($data['utility_increase_absolute'] ?? $company->setting('analytics.utility_increase_absolute', 100)),
        ]);
        Audit::record('updated', 'company_settings', $company->id, 'تعديل الوحدات الاختيارية والتنبيهات');
        return redirect()->route('settings.index', ['tab' => 'modules'])->with('success', 'تم حفظ إعدادات الوحدات. البيانات السابقة للوحدات المعطلة تبقى محفوظة ومتاحة للقراءة.');
    }

    // ---- Payment methods (F32) ------------------------------------------------------------
    public function storeMethod(Request $request)
    {
        $this->manager();
        $c = $this->companyId();
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('payment_methods', 'name')->where('company_id', $c)],
            'account_type' => ['required', Rule::in(['cash', 'bank', 'any'])]]);
        PaymentMethods::ensureDefaults($c);
        $m = PaymentMethod::create($data + ['company_id' => $c, 'code' => 'm_'.Str::lower(Str::random(8)), 'is_active' => true, 'is_system' => false, 'sort' => 50]);
        PaymentMethods::forget();
        Audit::record('created', 'payment_methods', $m->id, 'إضافة طريقة دفع '.$m->name);
        return redirect()->route('settings.index', ['tab' => 'methods'])->with('success', 'تمت إضافة طريقة الدفع.');
    }

    public function updateMethod(Request $request, int $method)
    {
        $this->manager();
        $c = $this->companyId();
        $m = PaymentMethod::where('company_id', $c)->findOrFail($method);
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('payment_methods', 'name')->where('company_id', $c)->ignore($m->id)],
            'account_type' => ['required', Rule::in(['cash', 'bank', 'any'])], 'is_active' => ['nullable', 'boolean']]);
        $active = $request->boolean('is_active');
        if (!$active && PaymentMethod::where('company_id', $c)->where('is_active', true)->whereKeyNot($m->id)->doesntExist()) {
            throw ValidationException::withMessages(['is_active' => 'يجب أن تبقى طريقة دفع واحدة مفعلة على الأقل.']);
        }
        $m->update(['name' => $data['name'], 'account_type' => $data['account_type'], 'is_active' => $active]);
        PaymentMethods::forget();
        Audit::record('updated', 'payment_methods', $m->id, 'تعديل طريقة دفع '.$m->name);
        return redirect()->route('settings.index', ['tab' => 'methods'])->with('success', 'تم تحديث طريقة الدفع.');
    }

    public function destroyMethod(int $method)
    {
        $this->manager();
        $c = $this->companyId();
        $m = PaymentMethod::where('company_id', $c)->findOrFail($method);
        if ($m->is_system || PaymentMethods::inUse($c, $m->code)) {
            throw ValidationException::withMessages(['method' => 'لا يمكن حذف طريقة أساسية أو مستخدمة في دفعات سابقة. يمكنك تعطيلها بدلاً من ذلك.']);
        }
        $m->delete();
        PaymentMethods::forget();
        Audit::record('deleted', 'payment_methods', $method, 'حذف طريقة دفع غير مستخدمة');
        return redirect()->route('settings.index', ['tab' => 'methods'])->with('success', 'تم حذف طريقة الدفع.');
    }

    // ---- Reference values (F34) -----------------------------------------------------------
    public function storeValue(Request $request)
    {
        $this->manager();
        $c = $this->companyId();
        $data = $request->validate(['list_key' => ['required', Rule::in(array_keys(ReferenceLists::EXTENDABLE))], 'label' => ['required', 'string', 'max:120']]);
        $exists = in_array($data['label'], ReferenceLists::builtIn($data['list_key']), true)
            || ReferenceValue::where('company_id', $c)->where('list_key', $data['list_key'])->where('label', $data['label'])->exists();
        if ($exists) throw ValidationException::withMessages(['label' => 'هذه القيمة موجودة في القائمة.']);
        $v = ReferenceValue::create($data + ['company_id' => $c, 'code' => 'c_'.Str::lower(Str::random(8)), 'is_active' => true]);
        ReferenceLists::forget();
        Audit::record('created', 'reference_values', $v->id, 'إضافة قيمة «'.$v->label.'» إلى '.$data['list_key']);
        return redirect()->route('settings.index', ['tab' => 'lists'])->with('success', 'تمت إضافة القيمة.');
    }

    public function updateValue(Request $request, int $value)
    {
        $this->manager();
        $v = ReferenceValue::where('company_id', $this->companyId())->findOrFail($value);
        $data = $request->validate(['label' => ['required', 'string', 'max:120'], 'is_active' => ['nullable', 'boolean']]);
        $v->update(['label' => $data['label'], 'is_active' => $request->boolean('is_active')]);
        ReferenceLists::forget();
        Audit::record('updated', 'reference_values', $v->id, 'تعديل قيمة تعريفية');
        return redirect()->route('settings.index', ['tab' => 'lists'])->with('success', 'تم تحديث القيمة.');
    }

    public function destroyValue(int $value)
    {
        $this->manager();
        $c = $this->companyId();
        $v = ReferenceValue::where('company_id', $c)->findOrFail($value);
        if (ReferenceLists::inUse($c, $v->list_key, $v->code)) {
            throw ValidationException::withMessages(['value' => 'القيمة مستخدمة في سجلات قائمة ولا يمكن حذفها. عطّلها لإيقاف اختيارها مع بقاء السجلات سليمة.']);
        }
        $v->delete();
        ReferenceLists::forget();
        Audit::record('deleted', 'reference_values', $value, 'حذف قيمة تعريفية غير مستخدمة');
        return redirect()->route('settings.index', ['tab' => 'lists'])->with('success', 'تم حذف القيمة.');
    }
}
