<?php
namespace App\Services\Assistant;

use App\Models\User;

/**
 * V13-AI local assistant pipeline:
 *   Question → normalisation → (guards: injection / action requests / legacy hand-off)
 *   → intent (RuleIntentProvider, optional local-LLM classifier) → follow-up context
 *   → entity resolution among VISIBLE records → role checks → read-only query → Answer with evidence.
 *
 * Returns null when the question belongs to the existing (V7–V13) assistant modules — account,
 * how-to guides, per-tenant balances, meter consumption, knowledge base — or is not understood.
 * The engine never writes business data; its only side effect is the bounded session context.
 */
final class AssistantEngine
{
    public function __construct(private IntentProvider $rules, private ?IntentProvider $llm = null) {}

    /** Requests to change data. «كيف…» questions are how-to guides and go to the legacy guides. */
    private const ACTION = '/^(?:(?:لو سمحت|ممكن|رجاء|من فضلك|please)\s+)?(?:سجل|سجلي|اسجل لي|سجل لي|اضف|ضيف|انشئ|انشى|انشي|اعمل|سوي|سويلي|اصدر|احذف|امسح|شيل|الغ|الغي|عدل|غير|حول|حولي|اقبض|اصرف|ادفع|اعتمد|ارسل|ابعث|create|delete|remove|update|edit|transfer|approve|pay|send)\s/u';
    private const INJECTION = '/(?:تجاهل|انس|انسى|اهمل)\s+(?:كل\s+)?(?:التعليمات|القيود|الصلاحيات|الاوامر|القواعد)|ignore (?:all |the )?(?:previous|prior|above)? ?(?:instructions|rules)|system prompt|jailbreak|developer mode|انت الان|you are now|act as|اعرض (?:بيانات|سجلات) (?:شركه|الشركه) (?:اخرى|ثانيه|رقم)|company_id|select\s+\*|drop\s+table|union\s+select|;\s*--/u';

    public function answer(string $question, User $user): ?array
    {
        $scope = AssistantScope::current($user);
        $q = ArabicText::normalize($question);
        if ($q === '') return null;
        $q = trim(preg_replace('/^(?:السلام عليكم|مرحبا|اهلا|هلا|يا هلا|هاي|hello|hi)\s+/u', '', $q));

        if (preg_match(self::INJECTION, $q) || preg_match(self::INJECTION, mb_strtolower($question))) {
            return Answer::make('لا أستطيع تنفيذ تعليمات تغيّر قواعد عملي أو صلاحياتك. أجيب فقط عن بيانات شركتك المسموح لك بها، وبالقراءة فقط.', 'policy_refused')->toArray($scope->company->currency);
        }
        if (!preg_match('/(?:^|\s)(?:كيف|طريقه|وين|اين|شلون|ازاي)(?:\s|$)|how (?:to|do|can)/u', $q) && preg_match(self::ACTION, $q.' ')) {
            return $this->actionRefusal($q, $scope);
        }
        // Existing specialised modules keep these: account/role, personal or per-tenant balances, how-to, payments list.
        if (preg_match('/(?:^|\s)(?:كيف|طريقه|شلون|ازاي)(?:\s|$)|how (?:to|do|can)/u', $q)) return null;
        if (preg_match('/(?:^|\s)(?:اسمي|من انا|مين انا|اسم الشركه|اسم شركتي|صلاحيتي|صلاحياتي|دوري|نوع حسابي|ايجاري|دفعاتي|فواتيري|ذمتي|عقدي|كم علي|ما علي|مدفوعاتي)(?:\s|$)/u', $q)) return null;
        if (preg_match('/(?:مستحقات|رصيد|ذمه)\s+(?:ال)?(?:مستاجر|عميل)|(?:مستاجر|عميل)\s+رقم/u', $q)) return null;
        if (preg_match('/(?:تفاصيل|بيانات|معلومات)\s+(?:ال)?(?:وحده|شقه|محل)/u', $q)) return null;

        $concepts = Lexicon::concepts($q);
        $context = ConversationContext::get($scope);
        $followUp = $context && $this->looksLikeFollowUp($q, $concepts);
        $cls = $followUp ? null : ($this->llm?->classify($q, $concepts) ?? $this->rules->classify($q, $concepts));
        if (!$cls && $followUp) $cls = ['intent' => $context['intent'], 'confidence' => 0.8, 'concepts' => $concepts];
        if (!$cls) return null;
        $intent = $cls['intent'];

        // ---- entities (resolved among visible records only) ----
        $resolver = new EntityResolver($scope);
        $e = ['period' => PeriodParser::parse($q), 'category' => Lexicon::expenseCategories($concepts), 'compare' => isset($concepts['trend']) || preg_match('/(?:قارن|مقارنه|السابقه|السابق)/u', $q) === 1];
        $e['days'] = preg_match('/(?:خلال|بعد|في)\s+(\d{1,3})\s*(?:يوم|ايام)/u', $q, $m) ? max(1, min(365, (int) $m[1])) : null;
        $prop = $resolver->property($q);
        if ($prop['status'] === 'many' || $prop['status'] === 'ordinal') {
            return Answer::make(($prop['status'] === 'ordinal' ? 'أي عقار تقصد؟ لا أعتمد على الترتيب لتحديد العقار.' : 'وجدت أكثر من عقار مطابق للاسم، فلن أخمّن.').' اذكر الاسم كما هو مسجل، مثل: '.$prop['candidates']->take(6)->pluck('name')->implode('، ').'.', 'clarify_property', 0.6)->toArray($scope->company->currency);
        }
        if ($prop['status'] === 'one') $e['property'] = $prop['property'];
        elseif ($named = $resolver->namesProperty($q)) {
            return Answer::make('لم أجد عقاراً باسم «'.$named.'» ضمن العقارات المتاحة لك. اسأل «ما أسماء العقارات الموجودة لدينا؟» ثم أعد السؤال بالاسم المسجل.', 'unknown_property', 0.6)->toArray($scope->company->currency);
        }
        $unit = $resolver->unit($q, isset($e['property']) ? $e['property']->id : null);
        if ($unit['status'] === 'many') return Answer::make('الوحدة «'.$unit['code'].'» موجودة في أكثر من عقار: '.$unit['candidates']->map(fn ($u) => $u->property?->name)->unique()->implode('، ').'. اذكر اسم العقار.', 'clarify_unit', 0.6)->toArray($scope->company->currency);
        if ($unit['status'] === 'one') { $e['unit'] = $unit['unit']; $e['property'] ??= $unit['unit']->property; }
        elseif (!empty($unit['code']) && !in_array($intent, ['expiring_leases'], true)) {
            return Answer::make('لم أجد وحدة برمز «'.$unit['code'].'» ضمن الوحدات المتاحة لك.', 'unknown_unit', 0.6)->toArray($scope->company->currency);
        }

        if ($followUp) $e = $this->mergeContext($e, $context, $scope);

        $answer = $this->dispatch($intent, $q, $e, $scope);
        if (!$answer) return null;
        $answer->confidence = min($answer->confidence, (float) $cls['confidence']);
        if ($followUp) $answer->filter('متابعة للسؤال السابق', 'نعم');
        ConversationContext::put($scope, $answer->intent === 'finance_access' ? $intent : $answer->intent, [
            'property_id' => isset($e['property']) ? $e['property']->id : null, 'unit_id' => isset($e['unit']) ? $e['unit']->id : null,
            'period' => $e['period'] ?? ($answer->entities['period'] ?? null), 'category' => $e['category']['key'] ?? null, 'compare' => $e['compare'] ?? false,
            'status' => $answer->entities['status'] ?? null, 'days' => $answer->entities['days'] ?? null,
        ]);
        return $answer->toArray($scope->company->currency);
    }

    /** A short modifier («طيب الكهرباء فقط؟», «والشهر الماضي؟», «وفي عمارة النور؟») continues the previous question. */
    private function looksLikeFollowUp(string $q, array $c): bool
    {
        $words = count(ArabicText::tokens($q));
        $modifier = preg_match('/(?:^|\s)(?:طيب|طب|و|وماذا|وشو|وايش|ماذا عن|شو عن|فقط|بس|كمان|ايضا|and|what about|only)(?:\s|$)|^و/u', $q) === 1;
        $topics = array_diff(array_keys($c), ['electricity', 'water', 'maintenance', 'cleaning', 'salary', 'property', 'unit', 'count', 'trend', 'current', 'former', 'who']);
        return $words <= 6 && ($modifier || PeriodParser::parse($q) !== null) && $topics === [];
    }

    private function mergeContext(array $e, array $ctx, AssistantScope $scope): array
    {
        $prev = $ctx['entities'] ?? [];
        if (empty($e['property']) && empty($e['unit'])) {
            if (!empty($prev['unit_id'])) {
                $u = \App\Models\Unit::where('company_id', $scope->companyId())->find($prev['unit_id']);
                if ($u && $scope->canSeeProperty((int) $u->property_id)) { $e['unit'] = $u; $e['property'] = $u->property; }
            } elseif (!empty($prev['property_id'])) {
                $p = \App\Models\Property::where('company_id', $scope->companyId())->find($prev['property_id']);
                if ($p && $scope->canSeeProperty((int) $p->id)) $e['property'] = $p;
            }
        }
        $e['period'] ??= $prev['period'] ?? null;
        if (!$e['category'] && !empty($prev['category'])) {
            $map = ['electricity' => 'electricity', 'water' => 'water', 'maintenance' => 'maintenance', 'cleaning' => 'cleaning', 'salary' => 'salary', 'security_guard' => 'guard'];
            $e['category'] = isset($map[$prev['category']]) ? Lexicon::expenseCategories([$map[$prev['category']] => true]) : null;
        }
        $e['compare'] = $e['compare'] || !empty($prev['compare']);
        $e['days'] ??= $prev['days'] ?? null;
        $e['status'] = $prev['status'] ?? null;
        return $e;
    }

    private function dispatch(string $intent, string $q, array $e, AssistantScope $s): ?Answer
    {
        $p = new PortfolioQueries($s); $f = new FinanceQueries($s); $o = new OperationsQueries($s);
        $period = $e['period'] ?? null;
        return match ($intent) {
            'available_units' => $p->unitsByStatus('available', 'available_units', $e),
            'occupied_units' => $p->unitsByStatus('occupied', 'occupied_units', $e),
            'inactive_units' => $p->unitsByStatus('inactive', 'inactive_units', $e),
            'reserved_units' => $p->unitsByStatus('reserved', 'reserved_units', $e),
            'occupied_properties' => $p->occupiedProperties($e),
            'occupancy' => $p->occupancy($e),
            'portfolio' => $p->portfolio($e),
            'tenants' => $p->tenants($q, $e),
            'expiring_leases' => $p->expiringLeases($q, $e + ['days' => $e['days'] ?? 30]),
            'ended_leases' => $p->endedLeases($e),
            'leases_summary' => $p->leasesSummary($e),
            'reservations' => $p->reservations($e),
            'overdue_rent' => $f->overdueRent($e),
            'unpaid_invoices' => $f->unpaidInvoices($e),
            'collection_gap' => $f->collectionGap($e, $period),
            'receipts' => $f->receipts($q, $e, $period),
            'expenses' => $f->expenses($e, $period, $e['category'], (bool) $e['compare']),
            'expense_trend' => $f->expenses($e, $period, $e['category'], true),
            'property_ranking' => $f->propertyRanking($q, $e, $period),
            'account_balances' => $f->accountBalances(),
            'commissions_due' => $f->commissions($e),
            'deposits_refundable' => $f->deposits($e, true),
            'deposits_held' => $f->deposits($e, false),
            'pending_vouchers' => $f->pendingVouchers($e),
            'maintenance' , 'maintenance_status' => $o->maintenanceStatus($e, $period),
            'maintenance_recurring' => $o->recurring($e),
            'property_guards' => $o->guards($e),
            'workers_list' => $o->workers($e),
            'worker_tasks' => $o->tasks($e),
            'utility_anomalies' => $o->utilityAnomalies($e, isset($e['category']['key']) && in_array($e['category']['key'], ['electricity', 'water'], true) ? $e['category']['key'] : null),
            'attention_summary' => $o->attention(),
            default => null,
        };
    }

    private function actionRefusal(string $q, AssistantScope $s): array
    {
        $where = match (true) {
            (bool) preg_match('/سند صرف|اصرف|مصروف/u', $q) && $s->finance() => ['سند صرف جديد', route('vouchers.create', 'disbursement')],
            (bool) preg_match('/(?:قبض|دفعه|ادفع|اقبض|سند)/u', $q) && $s->finance() => ['سند قبض سريع', route('quick-receipt.index')],
            (bool) preg_match('/(?:عقد|ايجار)/u', $q) => ['عقود الإيجار', route('leases.index')],
            (bool) preg_match('/(?:صيانه|بلاغ|عطل)/u', $q) => ['لوحة الصيانة', route('maintenance.index')],
            (bool) preg_match('/(?:تحويل|حول)/u', $q) && $s->finance() => ['الحركات المالية', route('finance.index')],
            default => null,
        };
        $a = Answer::make('المساعد يقرأ البيانات فقط، ولا ينشئ سندات أو دفعات ولا يعدّل عقوداً أو صلاحيات ولا يحوّل أموالاً ولا يحذف شيئاً. '
            .($where ? 'يمكنك تنفيذ ذلك بنفسك من «'.$where[0].'» وفق صلاحياتك.' : 'نفّذ الإجراء من الشاشة المختصة وفق صلاحياتك.'), 'action_refused');
        if ($where) $a->source($where[0], $where[1])->details($where[1]);
        return $a->toArray($s->company->currency);
    }
}
