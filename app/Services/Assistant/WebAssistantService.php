<?php

namespace App\Services\Assistant;

use App\Models\{FinancialHandoverBatch, Unit, User};
use App\Services\{HandoverService, LocalAssistant, UnitRentStatement};
use App\Support\{PropertyAccess, Workspace};

/**
 * Orchestrates the authenticated web assistant:
 *  - Session identity and company scope only (no client-supplied IDs/roles).
 *  - V23 staff flow (propose -> explicit confirm -> DB-verified completion) for permitted roles.
 *  - Strict self-only worker experience for field_worker.
 *  - V13 scoped read-only engine for property/unit/rent/voucher/maintenance analytics.
 */
class WebAssistantService
{
    public function __construct(
        private LocalAssistant $local,
        private V23StaffFlow $flow,
        private V23WebBridge $bridge,
        private ?V23ConversationClient $sharedEngine = null,
    ) {
        $this->sharedEngine ??= new V23ConversationClient();
    }

    public function ask(string $question, User $user, int $companyId, bool $resetContext = false): array
    {
        $this->assertContext($user, $companyId);
        if ($resetContext) {
            if ($user->role !== 'field_worker') ConversationContext::forget(AssistantScope::current($user));
            $this->flow->reset($user);
            $this->resetSharedConversation($user);
        }

        if ($user->role === 'field_worker') {
            return $this->cleanResponse($this->flow->handleFieldWorker($user, $question));
        }

        if ($this->sharedEngine && $this->sharedEngine->supports($user)) {
            $shared = $this->sharedEngine->ask($user, $question, $resetContext);
            if ($shared !== null) return $this->cleanResponse($shared);
        }

        $flowReply = $this->flow->handleStaff($user, $question);
        if ($flowReply !== null) return $this->cleanResponse($flowReply);

        $norm = LocalAssistant::normalize($question);
        if ($this->isHandoverQuestion($norm)) {
            return $this->cleanResponse($this->handoverInfo($user, $companyId));
        }
        if ($this->isRentStatementQuestion($norm, $question)) {
            return $this->cleanResponse($this->unitStatement($user, $companyId, $question));
        }

        $r = $this->local->reply($question, $companyId, $user);
        $r['action_state'] = 'read_only';
        return $this->cleanResponse($r);
    }

    public function confirmAction(User $user, string $code, int $companyId): array
    {
        $this->assertContext($user, $companyId);
        return $this->cleanResponse($this->flow->confirm($user, $code));
    }

    public function cancelAction(User $user, int $companyId): array
    {
        $this->assertContext($user, $companyId);
        return $this->cleanResponse($this->flow->cancel($user));
    }

    private function resetSharedConversation(User $user): void
    {
        try {
            if ((int) $user->company_id === (int) \App\Support\AgentOperations::C) {
                $this->bridge->actorFor($user) && \App\Support\AgentOperations::resetConversation($this->bridge->actorFor($user));
            }
        } catch (\Throwable) {
            // Resetting session-local flow above still succeeds when shared state is unavailable.
        }
    }

    private function assertContext(User $user, int $companyId): void
    {
        abort_unless($user->is_active && $user->getAuthIdentifier() === auth()->id(), 403);
        abort_unless((int) $user->company_id === $companyId && (int) Workspace::companyId() === $companyId, 403);
    }

    private function isHandoverQuestion(string $norm): bool
    {
        foreach (['التسليم المالي', 'تسليم للمحاسب', 'حالة التسليم', 'دفعة تسليم', 'دفعات التسليم', 'السندات الغير مسلمة', 'سندات لم تسلم', 'financial handover'] as $p) {
            if (str_contains($norm, LocalAssistant::normalize($p))) return true;
        }
        return false;
    }

    private function isRentStatementQuestion(string $norm, string $raw): bool
    {
        foreach (['كشف تحصيل الوحده', 'كشف التحصيل', 'كشف الايجار للوحده', 'كشف حساب الوحده', 'rent statement'] as $p) {
            if (str_contains($norm, LocalAssistant::normalize($p))) return true;
        }
        return false;
    }

    private function handoverInfo(User $user, int $cid): array
    {
        if (!in_array(Workspace::role(), ['company_admin', 'manager', 'accountant'], true)) {
            return [
                'intent' => 'finance_access', 'confidence' => 1.0, 'action_state' => 'read_only',
                'answer' => 'التسليم المالي للمحاسب متاح للمحاسب ومدير الشركة والمدير فقط. لا تظهر لك مبالغ السندات أو الدفعات.', 'sources' => [],
            ];
        }
        $company = Workspace::company();
        $tz = HandoverService::timezone($company);
        $today = now($tz)->toDateString();
        $sumFn = fn ($q) => $q->reorder()->selectRaw('voucher_type, COALESCE(SUM(amount),0) s, COUNT(*) n')->groupBy('voucher_type')->get()->keyBy('voucher_type');
        $todaySums = $sumFn(HandoverService::eligibleQuery($cid, ['from' => $today, 'to' => $today], $user));
        $allSums = $sumFn(HandoverService::eligibleQuery($cid, ['include_all' => true], $user));
        $v = fn ($bag, string $k) => (float) ($bag[$k]->s ?? 0);
        $n = fn ($bag, string $k) => (int) ($bag[$k]->n ?? 0);
        $money = fn ($x) => $company->money($x);

        $batches = FinancialHandoverBatch::where('company_id', $cid)->withCount('items')->orderByDesc('id')->limit(5)->get();
        $batchLines = [];
        foreach ($batches as $b) {
            $batchLines[] = "• {$b->reference} — {$b->handover_date?->format('Y-m-d')} — ".(FinancialHandoverBatch::STATUS_LABELS[$b->status] ?? $b->status)." — {$b->items_count} سند";
        }
        $url = V23StaffFlow::internalPath('handover.index');
        $txt = "حالة التسليم المالي للمحاسب (بتوقيت العمل {$tz}، حتى تاريخ {$today}):\n"
            ."• سندات قبض غير مُسلّمة اليوم: {$n($todaySums, 'receipt')} بمجموع {$money($v($todaySums, 'receipt'))}\n"
            ."• سندات صرف غير مُسلّمة اليوم: {$n($todaySums, 'disbursement')} بمجموع {$money($v($todaySums, 'disbursement'))}\n"
            ."• إجمالي السندات غير المُسلّمة حتى اليوم (بما فيها الأقدم حتى لا يُسقط شيء): قبض {$n($allSums, 'receipt')} ({$money($v($allSums, 'receipt'))})، صرف {$n($allSums, 'disbursement')} ({$money($v($allSums, 'disbursement'))}).\n"
            ."• الدفعات الأخيرة:\n".($batchLines ? implode("\n", $batchLines) : 'لا توجد دفعات تسليم سابقة بعد.')."\n"
            ."ملاحظة: تجهيز الدفعة أو طباعة PDF لا يعني تسليمها — التسليم المؤكد يُسجّل فقط من زر التأكيد الصريح في صفحة التسليم.";
        return [
            'intent' => 'financial_handover_info', 'confidence' => 1.0, 'action_state' => 'read_only', 'answer' => $txt,
            'details_url' => $url, 'sources' => [['label' => 'صفحة التسليم المالي للمحاسب', 'url' => $url]],
        ];
    }

    private function unitStatement(User $user, int $cid, string $raw): array
    {
        $code = null;
        if (preg_match('/(?:الوحدة|وحدة|شقة)\s*[:：#]?\s*([A-Za-z0-9\-]+)/u', $raw, $m)) $code = $m[1];
        elseif (preg_match('/unit\s*[:#]?\s*([A-Za-z0-9\-]+)/i', $raw, $m)) $code = $m[1];

        $unit = null;
        if ($code !== null) {
            $uq = Unit::where('company_id', $cid)->where('code', $code)->with('property:id,name');
            PropertyAccess::scopeByPropertyId($uq, $user);
            $unit = $uq->first();
        }
        if (!$unit) {
            return [
                'intent' => 'unit_not_found', 'confidence' => 1.0, 'action_state' => 'read_only',
                'answer' => 'حدّد رقم الوحدة المسجّل لعرض كشف تحصيلها (مثلاً: «كشف تحصيل الوحدة 101») أو اخترها من جدول الوحدات. إن لم تجدها فقد تكون خارج نطاق عقاراتك المسموح بها.',
                'details_url' => V23StaffFlow::internalPath('property-units.index'),
                'sources' => [['label' => 'جدول الوحدات التشغيلي', 'url' => V23StaffFlow::internalPath('property-units.index')]],
            ];
        }

        $statementRoles = ['company_admin', 'manager', 'accountant', 'agent'];
        $url = route('unit-workspace.show', ['unit' => $unit->id, 'tab' => 'statement'], false);
        if (!in_array(Workspace::role(), $statementRoles, true)) {
            return ['intent' => 'finance_access', 'confidence' => 1.0, 'action_state' => 'read_only',
                'answer' => 'كشف التحصيل التفصيلي متاح للمحاسب والإدارة والمساعد الإداري المسموح له.', 'sources' => []];
        }
        if (!in_array(Workspace::role(), ['company_admin', 'manager', 'accountant'], true)) {
            return ['intent' => 'finance_access', 'confidence' => 1.0, 'action_state' => 'read_only',
                'answer' => 'الوحدة «'.($unit->property?->name ?? '').' / '.$unit->code.'» متاحة ضمن صلاحيتك — افتح كشفها من الرابط المرفق (ملخص المبالغ هنا مقتصر على الماليين).',
                'details_url' => $url, 'sources' => [['label' => 'كشف التحصيل الإيجاري للوحدة', 'url' => $url]]];
        }

        $company = Workspace::company();
        $data = UnitRentStatement::forUnit($cid, (int) $unit->id);
        $t = $data['totals'];
        $labels = UnitRentStatement::STATUS_LABELS;
        $lines = [
            "كشف التحصيل الإيجاري — العقار: ".($unit->property?->name ?? '')." — الوحدة: {$unit->code}",
            "إجمالي المستحق للأقساط المعروضة: {$company->money($t['due'])} — المحصّل فعلياً (صافي): {$company->money($t['paid'])} — المتبقي: {$company->money($t['remaining'])} (بنود متأخرة: {$t['overdue_count']} من {$t['count']}).",
            'سندات قبض مباشرة غير مخصصة لأقساط محددة: '.count($data['unallocated'])." ({$company->money($data['unallocated_total'])}) — معروضة منفصلة ولا تُضاف لمحصل الأقساط.",
            'فترة التغطية (من/إلى) مأخوذة من أقساط العقد الفعلية وليس من تاريخ الدفع، وتواريخ الدفع وأرقام السندات مسجّلة داخل الكشف الكامل.',
        ];
        $rows = [];
        foreach (array_slice($data['rows'], 0, 8) as $r) {
            $rows[] = [
                ($r['from'] ?? '—').' → '.($r['to'] ?? '—'), $r['due_on'] ?? '—', $r['tenant_name'] ?? '—',
                $company->money($r['due']), $company->money($r['paid']), $company->money($r['remaining']),
                $labels[$r['status']] ?? $r['status'],
            ];
        }
        return [
            'intent' => 'unit_rent_statement', 'confidence' => 1.0, 'action_state' => 'read_only',
            'answer' => implode("\n", $lines),
            'table' => $rows ? ['columns' => ['فترة التغطية', 'الاستحقاق', 'المستأجر', 'المستحق', 'المدفوع', 'المتبقي', 'الحالة'], 'rows' => $rows, 'total' => count($data['rows'])] : null,
            'details_url' => $url, 'sources' => [['label' => 'فتح كشف التحصيل الكامل للوحدة', 'url' => $url]],
        ];
    }

    /** Drop non-internal URLs and normalize absolute same-origin URLs into root-relative paths. */
    public function cleanUrl(?string $url): ?string
    {
        if (!is_string($url) || $url === '') return null;
        if (str_starts_with($url, '/') && !str_starts_with($url, '//')) return $url;
        $parts = parse_url($url);
        if (!is_array($parts) || !isset($parts['host'])) return null;
        $allowedHosts = array_filter([request()->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)]);
        if (!in_array($parts['host'], $allowedHosts, true)) return null;
        $path = $parts['path'] ?? '/';
        if (!str_starts_with($path, '/')) $path = '/'.$path;
        return isset($parts['query']) ? $path.'?'.$parts['query'] : $path;
    }

    private function cleanResponse(array $r): array
    {
        $r['action_state'] = in_array($r['action_state'] ?? '', ['read_only', 'proposed', 'completed', 'cancelled'], true) ? $r['action_state'] : 'read_only';
        $r['answer'] = (string) ($r['answer'] ?? $r['summary'] ?? '');
        $sources = [];
        foreach ((array) ($r['sources'] ?? []) as $s) {
            if (!is_array($s)) continue;
            $u = $this->cleanUrl($s['url'] ?? null);
            if ($u !== null) $sources[] = ['label' => mb_substr((string) ($s['label'] ?? 'المصدر'), 0, 120), 'url' => $u];
        }
        $r['sources'] = array_slice($sources, 0, 10);
        if (isset($r['details_url'])) $r['details_url'] = $this->cleanUrl($r['details_url']);
        if (!isset($r['intent']) || !is_string($r['intent'])) $r['intent'] = 'general';
        if (mb_strlen($r['intent']) > 60) $r['intent'] = mb_substr($r['intent'], 0, 60);
        return $r;
    }

    /** Build role-scoped quick actions and context for the view. Never exposes other roles' capabilities. */
    public function suggestionsFor(User $user): array
    {
        $role = Workspace::role();
        if ($role === 'field_worker') {
            return [
                ['label' => 'مهامي المفتوحة', 'ask' => 'مهامي'],
                ['label' => 'بلاغاتي المسندة إلي', 'ask' => 'بلاغاتي'],
                ['label' => 'كيف أحدّث حالة مهمتي؟', 'ask' => 'كيف أحدّث مهامي؟'],
            ];
        }
        $finance = in_array($role, ['company_admin', 'manager', 'accountant'], true);
        $items = [
            ['label' => 'من أنا وما صلاحيتي؟', 'ask' => 'ما هو دوري وما اسمي؟'],
            ['label' => 'الوحدات المتاحة', 'ask' => 'كم شقة عندي فاضية؟'],
            ['label' => 'العقارات المؤجرة', 'ask' => 'شو العقارات المؤجرة؟'],
            ['label' => 'طلبات الصيانة المتأخرة', 'ask' => 'ما طلبات الصيانة المتأخرة؟'],
        ];
        if ($finance) {
            $items[] = ['label' => 'من لم يدفع إيجاره؟', 'ask' => 'مين ما دفع إيجاره؟'];
            $items[] = ['label' => 'سندات القبض اليوم', 'ask' => 'ما السندات التي قبضناها اليوم؟'];
            $items[] = ['label' => 'حالة التسليم للمحاسب', 'ask' => 'ما حالة التسليم المالي للمحاسب؟'];
        }
        if ($this->bridge->canPropose($user)) {
            $items[] = ['label' => 'التقرير التشغيلي (V23)', 'ask' => 'التقرير التشغيلي'];
            $items[] = ['label' => 'قائمة البلاغات المفتوحة', 'ask' => 'قائمة البلاغات'];
            $items[] = ['label' => 'قائمة الفنيين', 'ask' => 'قائمة الفنيين'];
        }
        return $items;
    }
}
