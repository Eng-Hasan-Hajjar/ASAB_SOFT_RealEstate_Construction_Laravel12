<?php

namespace App\Http\Controllers;

use App\Models\{AssistantMessage, OperationalAlert};
use App\Services\Assistant\{V23WebBridge, WebAssistantService};
use App\Support\{PropertyAccess, Workspace};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Authenticated web assistant bridge to V23 + scoped read-only company assistant.
 * - Session identity only: user, company, role and property grants resolved server-side.
 * - No Telegram linking or OTP; no anonymous access; portal roles stay excluded by route middleware.
 * - General /ask answers are read-only (only the user's own audit row is written). Business writes
 *   happen exclusively through confirmAction after an explicit proposal + confirmation code.
 */
class AssistantController extends CompanyBaseController
{
    public const ROLE_LABELS = [
        'company_admin' => 'مدير الشركة', 'manager' => 'مدير المكتب / العمليات', 'agent' => 'مساعد إداري',
        'accountant' => 'محاسب', 'viewer' => 'مشاهدة فقط', 'field_worker' => 'عامل صيانة / فني ميداني',
    ];

    public function index(Request $request, V23WebBridge $bridge, WebAssistantService $service)
    {
        $c = $this->companyId();
        $user = $request->user();
        $role = Workspace::role();
        $messages = AssistantMessage::where('company_id', $c)->where('user_id', $user->id)
            ->latest('id')->limit(20)->get()->reverse()->values();

        $attention = 0;
        if ($role !== 'field_worker') {
            $alertQuery = OperationalAlert::where('company_id', $c)->where('status', 'active');
            NotificationCenterController::applyVisibility($alertQuery, $user, $role);
            $attention = (clone $alertQuery)->count();
        }

        $finance = in_array($role, ['company_admin', 'manager', 'accountant'], true);
        $v23Available = $bridge->available($user);
        $canPropose = $role !== 'field_worker' && $bridge->canPropose($user);
        $propertyScopeLabel = $role === 'field_worker'
            ? 'مهامك وبلاغاتك المسندة إليك فقط'
            : (PropertyAccess::restricted($user) ? 'عقاراتك المخولة ('.count(PropertyAccess::grantedPropertyIds($user)).' عقار)' : 'جميع عقارات الشركة');
        $suggestions = $service->suggestionsFor($user);

        return view('assistant.index', compact(
            'messages', 'suggestions', 'attention', 'finance', 'role', 'v23Available', 'canPropose',
            'propertyScopeLabel'
        ) + ['roleLabel' => self::ROLE_LABELS[$role] ?? $role, 'companyName' => (string) Workspace::company()?->name]);
    }

    public function ask(Request $request, WebAssistantService $assistant)
    {
        $t0 = microtime(true);
        $data = $request->validate([
            'question' => ['required', 'string', 'min:1', 'max:500'],
            'reset_context' => ['nullable', 'boolean'],
        ]);
        $c = $this->companyId();
        $user = $request->user();
        try {
            $response = $assistant->ask($data['question'], $user, $c, $request->boolean('reset_context'));
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('assistant.failed', ['company_id' => $c, 'user_id' => $user->id, 'exception' => get_class($e), 'at' => basename($e->getFile()).':'.$e->getLine()]);
            $response = [
                'answer' => 'تعذّر إكمال الإجابة الآن بسبب خطأ داخلي. لم نعتبر أي إجراء منجزاً ولم يتغير أي سجل محاسبي.',
                'intent' => 'error', 'confidence' => 0, 'action_state' => 'read_only', 'sources' => [],
            ];
        }
        $response['duration_ms'] = max(1, (int) round((microtime(true) - $t0) * 1000));
        $this->recordAudit($c, (int) $user->id, $data['question'], $response);
        if (empty($response['monitor_logged'])) $this->recordInteractionMonitor($c, $user, $data['question'], $response);
        unset($response['monitor_logged']);
        return response()->json($response);
    }

    public function confirmAction(Request $request, WebAssistantService $assistant)
    {
        $t0 = microtime(true);
        $data = $request->validate(['code' => ['required', 'string', 'regex:/^[0-9]{6}$/D']]);
        $c = $this->companyId();
        $user = $request->user();
        try {
            $response = $assistant->confirmAction($user, $data['code'], $c);
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::warning('assistant.confirm_failed', ['company_id' => $c, 'user_id' => $user->id, 'exception' => get_class($e), 'at' => basename($e->getFile()).':'.$e->getLine()]);
            return response()->json([
                'intent' => 'confirm_error', 'action_state' => 'read_only',
                'answer' => 'تعذّر إتمام التأكيد بسبب خطأ تقني. أعد المحاولة بنفس رمز التأكيد فلن يتكرر التسجيل.',
            ], 500);
        }
        $response['duration_ms'] = max(1, (int) round((microtime(true) - $t0) * 1000));
        $this->recordAudit($c, (int) $user->id, '[تأكيد إجراء] '.$data['code'], $response);
        $this->recordInteractionMonitor($c, $user, '[تأكيد إجراء]', $response);
        return response()->json($response);
    }

    public function cancelAction(Request $request, WebAssistantService $assistant)
    {
        $t0 = microtime(true);
        $c = $this->companyId();
        $user = $request->user();
        try {
            $response = $assistant->cancelAction($user, $c);
        } catch (Throwable $e) {
            Log::warning('assistant.cancel_failed', ['company_id' => $c, 'user_id' => $user->id, 'exception' => get_class($e)]);
            return response()->json(['intent' => 'cancel_error', 'action_state' => 'read_only', 'answer' => 'تعذّر إلغاء المسودة الآن. حاول مجدداً.'], 500);
        }
        $response['duration_ms'] = max(1, (int) round((microtime(true) - $t0) * 1000));
        $this->recordAudit($c, (int) $user->id, 'إلغاء المسودة', $response);
        $this->recordInteractionMonitor($c, $user, 'إلغاء المسودة', $response);
        return response()->json($response);
    }

    private function recordInteractionMonitor(int $c, $user, string $question, array $response): void
    {
        try {
            if (!\Illuminate\Support\Facades\Schema::hasTable('agent_interactions')) return;
            $redact = fn (string $s) => \App\Support\AgentOperations::redactForLog($s);
            $state = in_array($response['action_state'] ?? '', ['read_only', 'proposed', 'completed', 'cancelled'], true) ? $response['action_state'] : 'read_only';
            $rec = $response['record'] ?? null;
            \App\Models\AgentInteraction::create([
                'company_id' => $c, 'channel' => 'web',
                'conversation_id' => 'w'.substr(hash('sha256', 'web:'.$c.':'.$user->id), 0, 14),
                'user_id' => (int) $user->id, 'linked_status' => 'session_verified',
                'principal_role' => mb_substr((string) $user->role, 0, 40),
                'intent' => mb_substr($redact((string) ($response['intent'] ?? 'general')), 0, 60),
                'message' => mb_substr($redact($question), 0, 2000),
                'response' => mb_substr($redact((string) ($response['answer'] ?? '')), 0, 4000),
                'action_state' => $state, 'action_status' => null,
                'record_ref' => is_array($rec) ? mb_substr((string) ($rec['reference'] ?? $rec['id'] ?? ''), 0, 120) : null,
                'db_verified' => $state === 'completed' && is_array($rec),
                'duration_ms' => max(0, (int) ($response['duration_ms'] ?? 0)),
                'trace_id' => substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($response['trace_id'] ?? bin2hex(random_bytes(6)))), 0, 24),
            ]);
        } catch (Throwable) {
            // Monitoring must never break a user answer.
        }
    }

    private function recordAudit(int $c, int $userId, string $question, array $response): void
    {
        $meta = ['action_state' => $response['action_state'] ?? 'read_only'];
        $srcs = [];
        foreach ((array) ($response['sources'] ?? []) as $s) {
            if (is_array($s) && str_starts_with((string) ($s['url'] ?? ''), '/') && !str_starts_with((string) $s['url'], '//')) {
                $srcs[] = ['label' => mb_substr((string) ($s['label'] ?? 'المصدر'), 0, 100), 'url' => $s['url']];
            }
        }
        if ($srcs) $meta['sources'] = array_slice($srcs, 0, 10);
        if (!empty($response['record']) && is_array($response['record'])) {
            $meta['record'] = array_intersect_key($response['record'], array_flip(['type', 'id', 'reference', 'status']));
        }
        AssistantMessage::create([
            'company_id' => $c, 'user_id' => $userId,
            'question' => mb_substr($question, 0, 500),
            'answer' => mb_substr((string) ($response['answer'] ?? ''), 0, 60000),
            'intent' => mb_substr((string) ($response['intent'] ?? 'general'), 0, 70),
            'confidence' => (float) ($response['confidence'] ?? 1),
            'meta' => $meta,
        ]);
    }
}
