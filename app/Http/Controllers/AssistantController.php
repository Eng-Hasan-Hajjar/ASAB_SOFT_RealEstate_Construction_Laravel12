<?php
namespace App\Http\Controllers;

use App\Models\{AssistantMessage, OperationalAlert};
use App\Services\Assistant\ConversationContext;
use App\Services\LocalAssistant;
use App\Support\Workspace;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * V13-AI local assistant endpoint. Read-only: the only writes are the user's own audit row
 * (assistant_messages) and the bounded follow-up context in the user's session.
 */
class AssistantController extends CompanyBaseController
{
    public function index()
    {
        $c = $this->companyId();
        $messages = AssistantMessage::where('company_id', $c)->where('user_id', auth()->id())->latest()->limit((int) config('assistant.history', 20))->get()->reverse();
        $role = Workspace::role();
        $finance = in_array($role, ['company_admin', 'manager', 'accountant'], true);
        // Cheap, indexed count of active alerts visible to this user (no analytics run on page open).
        $alertQuery = OperationalAlert::where('company_id', $c)->where('status', 'active');
        NotificationCenterController::applyVisibility($alertQuery, auth()->user(), $role);
        $attention = (clone $alertQuery)->count();
        $suggestions = array_values(array_filter([
            'شو عندي يحتاج متابعة هذا الأسبوع؟',
            'كم شقة عندي فاضية؟',
            'شو العقارات المؤجرة؟',
            'ما نسبة الإشغال لكل عقار؟',
            'ما العقود التي تنتهي خلال 30 يوماً؟',
            $finance ? 'مين ما دفع إيجاره؟' : null,
            $finance ? 'كم صرفنا على الصيانة الشهر الماضي؟' : null,
            $finance ? 'ما السندات التي قبضناها اليوم؟' : null,
            $finance ? 'ما العمولة التي لم تُحصّل؟' : null,
            $finance ? 'ما التأمينات التي يجب إرجاعها؟' : null,
            $finance ? 'أي عقار يحقق أفضل صافي تدفق نقدي هذه السنة؟' : null,
            $finance ? 'هل مصروفات الصيانة زادت هذا الشهر؟' : null,
            'مين الحارس المسؤول عن المباني؟',
            'ما طلبات الصيانة المتأخرة؟',
            'هل توجد شقة استهلاك الكهرباء فيها غير طبيعي؟',
            'هل توجد أعطال متكررة؟',
            'كيف أسجل دفعة؟',
        ]));
        return view('assistant.index', compact('messages', 'suggestions', 'attention', 'finance'));
    }

    public function ask(Request $request, LocalAssistant $assistant)
    {
        $data = $request->validate(['question' => ['required', 'string', 'min:2', 'max:500'], 'reset_context' => ['nullable', 'boolean']]);
        $c = $this->companyId();
        if ($request->boolean('reset_context')) ConversationContext::forget(\App\Services\Assistant\AssistantScope::current($request->user()));
        try {
            $response = $assistant->reply($data['question'], $c, $request->user());
        } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            throw $e;
        } catch (Throwable $e) {
            // Never log the question or any figures: only the failure type and where it happened.
            Log::warning('assistant.failed', ['company_id' => $c, 'user_id' => auth()->id(), 'exception' => get_class($e), 'at' => basename($e->getFile()).':'.$e->getLine()]);
            $response = ['answer' => 'تعذر إكمال الإجابة بسبب خطأ داخلي. لم يتغير أي سجل. حاول بصياغة أخرى أو راجع المدير.', 'intent' => 'error', 'confidence' => 0];
        }
        $meta = array_intersect_key($response, array_flip(['title', 'sources', 'meta', 'details_url', 'table']));
        if (isset($meta['table']['rows'])) $meta['table']['rows'] = count($meta['table']['rows']); // audit keeps shape, not the row data
        AssistantMessage::create(['company_id' => $c, 'user_id' => auth()->id(), 'question' => $data['question'],
            'answer' => mb_substr((string) $response['answer'], 0, 60000), 'intent' => mb_substr((string) $response['intent'], 0, 70),
            'confidence' => (float) ($response['confidence'] ?? 0), 'meta' => $meta ?: null]);
        return response()->json($response);
    }
}
