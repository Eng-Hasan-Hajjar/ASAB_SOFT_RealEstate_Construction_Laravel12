<?php
namespace App\Http\Controllers;

use App\Models\{Contact, ContractTemplate, Lease, LeaseContractSnapshot};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * V13 — versioned INTERNAL clause templates, per-lease frozen clauses and Ejar references.
 *
 * No official Ejar wording is shipped or generated. A company enters clause text it is licensed to
 * use; a template moves draft → pending_legal_approval → approved (with reviewer, date and source)
 * → retired. Approved versions are immutable; changing one creates a new version. Freezing copies
 * the clause text onto the lease, so later template edits never change a signed contract.
 * The internal print always says it is NOT an Ejar-registered unified contract.
 */
class ContractTemplateController extends CompanyBaseController
{
    private function manager(): void
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager'], true), 403, 'إدارة قوالب العقود للإدارة فقط.');
    }

    public function index()
    {
        $this->manager();
        $templates = ContractTemplate::where('company_id', $this->companyId())->withCount('clauses')->orderBy('template_key')->orderByDesc('version')->get()->groupBy('template_key');
        return view('contracts.index', compact('templates'));
    }

    public function create()
    {
        $this->manager();
        return view('contracts.form', ['template' => null]);
    }

    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:160'], 'applies_to' => ['required', Rule::in(array_keys(ContractTemplate::APPLIES_TO))],
            'source_reference' => ['nullable', 'string', 'max:255'], 'notes' => ['nullable', 'string', 'max:3000'],
            'clauses' => ['required', 'array', 'min:1', 'max:120'],
            'clauses.*.title' => ['required', 'string', 'max:190'], 'clauses.*.body' => ['required', 'string', 'max:10000'],
            'clauses.*.is_conditional' => ['nullable', 'boolean'], 'clauses.*.condition_note' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function writeClauses(ContractTemplate $t, array $clauses): void
    {
        $t->clauses()->delete();
        foreach (array_values($clauses) as $i => $cl) {
            $t->clauses()->create(['sequence' => $i + 1, 'title' => $cl['title'], 'body' => $cl['body'],
                'is_conditional' => (bool) ($cl['is_conditional'] ?? false), 'condition_note' => $cl['condition_note'] ?? null]);
        }
    }

    public function store(Request $request)
    {
        $this->manager();
        $data = $this->validated($request);
        $t = DB::transaction(function () use ($data) {
            $t = ContractTemplate::create(['company_id' => $this->companyId(), 'template_key' => 'tmp-'.Str::uuid(), 'version' => 1,
                'name' => $data['name'], 'applies_to' => $data['applies_to'], 'status' => 'draft', 'source_reference' => $data['source_reference'] ?? null,
                'notes' => $data['notes'] ?? null, 'created_by' => auth()->id()]);
            $t->update(['template_key' => 'tpl-'.$t->id]);
            $this->writeClauses($t, $data['clauses']);
            return $t;
        });
        Audit::record('created', 'contract_templates', $t->id, 'إنشاء قالب بنود '.$t->name.' (مسودة)');
        return redirect()->route('contracts.show', $t->id)->with('success', 'حُفظ القالب كمسودة.');
    }

    public function show(int $template)
    {
        $this->manager();
        $t = ContractTemplate::where('company_id', $this->companyId())->with('clauses', 'approver')->findOrFail($template);
        $versions = ContractTemplate::where('company_id', $this->companyId())->where('template_key', $t->template_key)->orderByDesc('version')->get();
        $usage = LeaseContractSnapshot::where('company_id', $this->companyId())->where('contract_template_id', $t->id)->count();
        return view('contracts.show', compact('t', 'versions', 'usage'));
    }

    public function edit(int $template)
    {
        $this->manager();
        $t = ContractTemplate::where('company_id', $this->companyId())->with('clauses')->findOrFail($template);
        abort_unless($t->isEditable(), 422, 'لا تُعدل إلا المسودات. أنشئ نسخة جديدة.');
        return view('contracts.form', ['template' => $t]);
    }

    public function update(Request $request, int $template)
    {
        $this->manager();
        $data = $this->validated($request);
        DB::transaction(function () use ($template, $data) {
            $t = ContractTemplate::where('company_id', $this->companyId())->lockForUpdate()->findOrFail($template);
            if (!$t->isEditable()) throw ValidationException::withMessages(['name' => 'القالب ليس مسودة؛ أنشئ نسخة جديدة.']);
            $t->update(collect($data)->only(['name', 'applies_to', 'source_reference', 'notes'])->all());
            $this->writeClauses($t, $data['clauses']);
        });
        Audit::record('updated', 'contract_templates', $template, 'تعديل مسودة قالب بنود');
        return redirect()->route('contracts.show', $template)->with('success', 'حُفظت المسودة.');
    }

    public function newVersion(int $template)
    {
        $this->manager();
        $new = DB::transaction(function () use ($template) {
            $src = ContractTemplate::where('company_id', $this->companyId())->with('clauses')->findOrFail($template);
            $max = (int) ContractTemplate::where('company_id', $this->companyId())->where('template_key', $src->template_key)->lockForUpdate()->max('version');
            $new = ContractTemplate::create(['company_id' => $src->company_id, 'template_key' => $src->template_key, 'version' => $max + 1, 'name' => $src->name,
                'applies_to' => $src->applies_to, 'status' => 'draft', 'source_reference' => $src->source_reference, 'notes' => $src->notes, 'created_by' => auth()->id()]);
            $this->writeClauses($new, $src->clauses->map(fn ($c) => $c->only(['title', 'body', 'is_conditional', 'condition_note']))->all());
            return $new;
        });
        Audit::record('created', 'contract_templates', $new->id, 'نسخة جديدة v'.$new->version.' من '.$new->name);
        return redirect()->route('contracts.edit', $new->id)->with('success', 'أُنشئت النسخة v'.$new->version.' كمسودة. العقود السابقة لا تتأثر.');
    }

    public function transition(Request $request, int $template)
    {
        $this->manager();
        $data = $request->validate(['to' => ['required', Rule::in(['pending_legal_approval', 'approved', 'retired', 'draft'])],
            'legal_reviewer' => ['nullable', 'required_if:to,approved', 'string', 'max:160'],
            'legal_reviewed_on' => ['nullable', 'required_if:to,approved', 'date_format:Y-m-d', 'before_or_equal:today'],
            'source_reference' => ['nullable', 'required_if:to,approved', 'string', 'max:255'],
            'confirm_licensed' => ['accepted_if:to,approved']]);
        $t = DB::transaction(function () use ($template, $data) {
            $t = ContractTemplate::where('company_id', $this->companyId())->lockForUpdate()->findOrFail($template);
            $allowed = ['draft' => ['pending_legal_approval'], 'pending_legal_approval' => ['approved', 'draft'], 'approved' => ['retired'], 'retired' => []];
            if (!in_array($data['to'], $allowed[$t->status] ?? [], true)) throw ValidationException::withMessages(['to' => 'انتقال غير مسموح من «'.ContractTemplate::STATUS_LABELS[$t->status].'».']);
            $extra = [];
            if ($data['to'] === 'approved') {
                // Only one approved version per template key at a time; the previous one is retired (kept for history).
                ContractTemplate::where('company_id', $t->company_id)->where('template_key', $t->template_key)->where('status', 'approved')->update(['status' => 'retired']);
                $extra = ['legal_reviewer' => $data['legal_reviewer'], 'legal_reviewed_on' => $data['legal_reviewed_on'], 'source_reference' => $data['source_reference'], 'approved_by' => auth()->id(), 'approved_at' => now()];
            }
            $t->update(['status' => $data['to']] + $extra);
            return $t;
        });
        Audit::record('updated', 'contract_templates', $t->id, 'قالب '.$t->name.' v'.$t->version.' ← '.ContractTemplate::STATUS_LABELS[$t->status]);
        return back()->with('success', 'تم تحديث حالة القالب.');
    }

    // ----------------------------------------------------------------- Lease side
    private function lease(int $lease): Lease
    {
        $l = Lease::where('company_id', $this->companyId())->with('unit')->findOrFail($lease);
        $this->assertPropertyVisible($l->unit?->property_id);
        return $l;
    }

    public function freeze(Request $request, int $lease)
    {
        $this->manager();
        $c = $this->companyId();
        $data = $request->validate([
            'contract_template_id' => ['required', 'integer', Rule::exists('contract_templates', 'id')->where('company_id', $c)->whereIn('status', ['approved', 'pending_legal_approval'])],
            'extra_clauses' => ['nullable', 'array', 'max:20'], 'extra_clauses.*' => ['nullable', 'string', 'max:3000'],
            'accept_pending' => ['nullable', 'boolean'],
        ]);
        $l = $this->lease($lease);
        $snap = DB::transaction(function () use ($c, $l, $data) {
            if (LeaseContractSnapshot::where('lease_id', $l->id)->lockForUpdate()->exists()) throw ValidationException::withMessages(['contract_template_id' => 'بنود هذا العقد مثبتة مسبقاً ولا تُغيّر. للتعديل أنشئ عقد تجديد/ملحقاً.']);
            $t = ContractTemplate::where('company_id', $c)->with('clauses')->findOrFail($data['contract_template_id']);
            if ($t->status === 'pending_legal_approval' && empty($data['accept_pending'])) throw ValidationException::withMessages(['contract_template_id' => 'القالب لم يُعتمد قانونياً بعد؛ أكّد صراحةً الطباعة كمسودة غير معتمدة.']);
            return LeaseContractSnapshot::create(['company_id' => $c, 'lease_id' => $l->id, 'contract_template_id' => $t->id, 'template_name' => $t->name,
                'template_version' => $t->version, 'template_status' => $t->status, 'legal_reviewer' => $t->legal_reviewer, 'legal_reviewed_on' => $t->legal_reviewed_on,
                'clauses' => $t->clauses->map(fn ($cl) => ['n' => $cl->sequence, 'title' => $cl->title, 'body' => $cl->body, 'conditional' => $cl->is_conditional, 'condition_note' => $cl->condition_note])->values()->all(),
                'extra_clauses' => array_values(array_filter(array_map('trim', $data['extra_clauses'] ?? []))),
                'frozen_by' => auth()->id(), 'frozen_at' => now()]);
        });
        Audit::record('created', 'lease_contract_snapshots', $snap->id, 'تثبيت بنود العقد '.$l->contract_number.' من القالب '.$snap->template_name.' v'.$snap->template_version);
        return back()->with('success', 'ثُبتت نسخة البنود على العقد. تعديل القالب لاحقاً لا يغيّرها.');
    }

    public function saveEjar(Request $request, int $lease)
    {
        $this->manager();
        $c = $this->companyId();
        $data = $request->validate([
            'ejar_contract_number' => ['nullable', 'required_if:ejar_status,registered', 'string', 'max:60'],
            'ejar_registered_on' => ['nullable', 'required_if:ejar_status,registered', 'date_format:Y-m-d', 'before_or_equal:today'],
            'ejar_status' => ['required', Rule::in(array_keys(Lease::EJAR_STATUSES))], 'ejar_note' => ['nullable', 'string', 'max:500'],
            'ejar_document' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
            'company_capacity' => ['nullable', Rule::in(array_keys(Lease::CAPACITIES))],
            'owner_contact_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('company_id', $c)],
        ]);
        $l = $this->lease($lease);
        $update = collect($data)->except('ejar_document')->all();
        if ($request->hasFile('ejar_document')) {
            $old = $l->ejar_document_path;
            $update['ejar_document_path'] = Storage::disk('local')->putFile('companies/'.$c.'/ejar', $request->file('ejar_document'));
            if ($old) Storage::disk('local')->delete($old);
        }
        $l->update($update);
        Audit::record('updated', 'leases', $l->id, 'تحديث مرجع إيجار/صفة الأطراف للعقد '.$l->contract_number);
        return back()->with('success', 'حُفظ المرجع كما أدخلته. لا يوجد تكامل آلي مع منصة إيجار؛ تحقق من صحة المرجع على المنصة.');
    }

    public function ejarDocument(int $lease)
    {
        abort_unless(in_array($this->role(), ['company_admin', 'manager', 'accountant'], true), 403);
        $l = $this->lease($lease);
        abort_unless($l->ejar_document_path && str_starts_with($l->ejar_document_path, 'companies/'.$this->companyId().'/') && Storage::disk('local')->exists($l->ejar_document_path), 404);
        return Storage::disk('local')->response($l->ejar_document_path, 'ejar-'.$l->contract_number.'.pdf');
    }
}
