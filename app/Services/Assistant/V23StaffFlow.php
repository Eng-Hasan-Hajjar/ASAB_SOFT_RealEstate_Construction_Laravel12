<?php

namespace App\Services\Assistant;

use App\Http\Controllers\WorkerController;
use App\Models\{MaintenanceTicket, User, Worker, WorkerTask};
use App\Services\LocalAssistant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{Auth, DB};
use RuntimeException;
use Throwable;

/**
 * Natural multi-turn flow + explicit confirmation for V23 staff writes and field-worker self tasks.
 * Session keys are always partitioned by company_id and authenticated user id.
 */
class V23StaffFlow
{
    private const FLOW_SESSION = 'assistant.v23flows';
    private const WORKER_DRAFTS = 'assistant.vw_drafts';
    private const WORKER_RECEIPTS = 'assistant.vw_receipts';

    public function __construct(private V23WebBridge $bridge) {}

    private function key(User $u): string
    {
        return (int) $u->company_id.':'.(int) $u->id;
    }

    public function reset(User $user): void
    {
        $this->putFlow($user, null);
        $this->putWorkerDraft($user, null);
    }

    private function getFlow(User $u): ?array
    {
        $all = session()->get(self::FLOW_SESSION, []);
        if (!is_array($all)) return null;
        $f = $all[$this->key($u)] ?? null;
        if (!is_array($f) || ($f['expires'] ?? 0) < time()) {
            unset($all[$this->key($u)]);
            session()->put(self::FLOW_SESSION, $all);
            return null;
        }
        return $f;
    }

    private function putFlow(User $u, ?array $f): void
    {
        $all = session()->get(self::FLOW_SESSION, []);
        if (!is_array($all)) $all = [];
        if ($f === null) unset($all[$this->key($u)]);
        else $all[$this->key($u)] = array_merge($f, ['expires' => time() + 600]);
        if (count($all) > 20) $all = array_slice($all, -20, null, true);
        session()->put(self::FLOW_SESSION, $all);
    }

    private static function resp(string $intent, string $answer, string $state, array $extra = []): array
    {
        return array_merge([
            'intent' => $intent, 'answer' => $answer, 'confidence' => 1.0,
            'action_state' => $state, 'sources' => [],
        ], $extra);
    }

    public static function internalPath(string $routeName, array $params = []): string
    {
        return route($routeName, $params, false);
    }

    /** Entry for staff roles (everything except field_worker). Returns null to fall back to LocalAssistant. */
    public function handleStaff(User $user, string $question): ?array
    {
        $cmd = V23StaffParser::detect($question);
        if ($cmd !== null && $cmd['type'] === 'confirm') return $this->confirmStaff($user, $cmd['code']);
        if ($cmd !== null && $cmd['type'] === 'cancel') return $this->cancelStaff($user);

        $staffCmdTypes = ['report', 'list', 'lookup', 'ticket_create', 'ticket_assign', 'ticket_update', 'task_create', 'task_update'];
        if ($cmd !== null && in_array($cmd['type'], $staffCmdTypes, true)) {
            if (!$this->bridge->canPropose($user)) {
                $this->putFlow($user, null);
                return $this->staffPermissionReply($user);
            }
            switch ($cmd['type']) {
                case 'report':
                    $this->putFlow($user, null);
                    return $this->reportReply($user);
                case 'list':
                    $this->putFlow($user, null);
                    return $this->listReply($user, $cmd['list'], $cmd['page']);
                case 'lookup':
                    $this->putFlow($user, null);
                    return $this->lookupReply($user, $cmd['kind'], $cmd['query']);
                default:
                    $flow = $this->startFlow($cmd);
                    return $this->advance($user, $flow, null);
            }
        }

        $active = $this->getFlow($user);
        if ($active !== null) {
            if (!$this->bridge->canPropose($user)) {
                $this->putFlow($user, null);
                return $this->staffPermissionReply($user);
            }
            return $this->advance($user, $active, $question);
        }
        return null;
    }

    private function staffPermissionReply(User $user): array
    {
        $role = (string) $user->role;
        $msg = match (true) {
            $this->bridge->available($user) && \App\Support\PropertyAccess::restricted($user) => 'نطاق عقاراتك مقيّد بصلاحية محددة؛ تنفيذ المهام عبر وكيل V23 متاح للمدير غير المقيّد فقط. يمكنك الاستعلام عن العقارات والصيانة ضمن نطاقك المسموح.',
            in_array($role, ['agent', 'viewer'], true) => 'دورك الحالي ('.($role === 'agent' ? 'مساعد إداري' : 'مشاهدة').') يتيح الاستعلام التشغيلي للقراءة فقط عبر المساعد، ولا يمنح كتابة أو تأكيد إجراءات إدارية من هنا. استخدم قسم الصيانة للعمليات المسموح بها ضمن صلاحيتك.',
            in_array($role, ['accountant'], true) => 'دور المحاسب يشمل الاستعلامات المالية والسندات والتسليم المالي للقراءة هنا. عمليات كتابة المهام والبلاغات الإدارية غير متاحة لدورك عبر V23.',
            default => 'مسار كتابة V23 التشغيلي مرتبط بمساحة «أسوار الخليج» ودور المدير المخول. يمكنك استخدام الأسئلة للقراءة فقط ضمن بيانات شركتك المصرح بها.',
        };
        return self::resp('v23_permission', $msg, 'read_only', [
            'sources' => [['label' => 'صفحة الصيانة', 'url' => in_array($role, ['company_admin', 'manager', 'agent'], true) ? self::internalPath('maintenance.index') : self::internalPath('field.index')]],
        ]);
    }

    private function startFlow(array $cmd): array
    {
        $raw = [];
        $slots = [];
        $map = ['property' => 'property_id', 'worker' => 'worker_id', 'ticket' => 'ticket_id', 'task' => 'task_id'];
        foreach ($map as $ck => $sk) {
            if (!empty($cmd[$ck])) $raw[$sk] = (string) $cmd[$ck];
        }
        if (isset($cmd['title']) && trim((string) $cmd['title']) !== '') $slots['title'] = trim((string) $cmd['title']);
        if (isset($cmd['due']) && $cmd['due'] !== '') $slots['due'] = $this->normalizeDue((string) $cmd['due']);
        if (!empty($cmd['target'])) $slots['target'] = $cmd['target'];
        elseif (in_array($cmd['type'], ['ticket_update', 'task_update'], true)) $raw['target'] = '';
        return ['type' => $cmd['type'], 'raw' => $raw, 'slots' => $slots, 'ask' => null, 'cands' => null];
    }

    private function normalizeDue(string $d): string
    {
        $tz = 'Asia/Riyadh';
        $today = CarbonImmutable::now($tz);
        if ($d === 'today') return $today->toDateString();
        if ($d === 'tomorrow') return $today->addDay()->toDateString();
        return $d;
    }

    private static function requiredSlots(string $type): array
    {
        return match ($type) {
            'ticket_create' => ['property_id', 'title'],
            'ticket_assign' => ['ticket_id', 'worker_id'],
            'ticket_update' => ['ticket_id', 'target'],
            'task_create' => ['worker_id', 'property_id', 'title'],
            'task_update' => ['task_id', 'target'],
            default => [],
        };
    }

    private static function lookupKind(string $slot): ?string
    {
        return match ($slot) {
            'property_id' => 'property', 'worker_id' => 'worker', 'ticket_id' => 'ticket', 'task_id' => 'task', default => null,
        };
    }

    private function advance(User $user, array $flow, ?string $input): array
    {
        if (isset($flow['slots']['due']) && !preg_match('/^20\d\d-\d\d-\d\d$/', (string) $flow['slots']['due'])) {
            $this->putFlow($user, null);
            return self::resp('v23_invalid_date', 'صيغة التاريخ غير صالحة. استخدم YYYY-MM-DD أو كلمة «غداً».', 'read_only');
        }

        // Candidate selection from a numbered choice list returned in the previous turn.
        if (!empty($flow['cands']) && $input !== null) {
            $t = V23StaffParser::digits(trim($input));
            $opts = $flow['cands']['options'];
            $chosen = null;
            if (ctype_digit($t) && (int) $t >= 1 && (int) $t <= count($opts)) {
                $chosen = $opts[(int) $t - 1];
            } elseif (preg_match('/^#(\d{1,9})$/', $t, $m)) {
                foreach ($opts as $o) if ((int) $o['id'] === (int) $m[1]) $chosen = $o;
            }
            if ($chosen !== null) {
                $slot = $flow['cands']['slot'];
                $flow['slots'][$slot] = (int) $chosen['id'];
                $flow['cands'] = null;
                $flow['ask'] = null;
                unset($flow['raw'][$slot]);
                $input = null; // consumed
            }
        }

        $required = self::requiredSlots($flow['type']);
        $askSlot = $flow['ask'];
        foreach ($required as $slot) {
            if (isset($flow['slots'][$slot]) && $flow['slots'][$slot] !== null && $flow['slots'][$slot] !== '') continue;

            // Decide the candidate raw input for THIS slot (consume $input at most once per turn).
            $candidate = null;
            if (array_key_exists($slot, $flow['raw'])) {
                $candidate = $flow['raw'][$slot];
                unset($flow['raw'][$slot]);
            } elseif ($askSlot === $slot && $input !== null) {
                $candidate = $input;
                $input = null;
            }

            if ($slot === 'title') {
                if ($candidate === null) return $this->askSlot($user, $flow, $slot);
                $title = trim((string) $candidate);
                if (mb_strlen($title) < 3 || mb_strlen($title) > 190 || preg_match('/[\p{C}\p{Zl}\p{Zp}]/u', $title)) {
                    return $this->askSlot($user, $flow, $slot, 'الوصف قصير جداً أو يحتوي محارف غير صالحة. ');
                }
                $flow['slots']['title'] = $title;
                $flow['ask'] = null;
                continue;
            }

            if ($slot === 'target') {
                if ($candidate === null || $candidate === '') {
                    if (!empty($flow['raw']['target'])) { $candidate = $flow['raw']['target']; unset($flow['raw']['target']); }
                    else return $this->askSlot($user, $flow, $slot);
                }
                $map = $flow['type'] === 'task_update' ? V23StaffParser::TARGET_TASK : V23StaffParser::TARGET_TICKET;
                $mapped = is_string($candidate) ? V23StaffParser::mapStatus($candidate, $map) : null;
                if (!$mapped) return $this->askSlot($user, $flow, $slot, 'لم أتعرف على الحالة المطلوبة. ');
                $flow['slots']['target'] = $mapped;
                $flow['ask'] = null;
                continue;
            }

            // Lookup slots (resolved strictly through V23 staff_lookup, scoped to company + property grants).
            if ($candidate === null) return $this->askSlot($user, $flow, $slot);
            $query = trim((string) $candidate);
            if ($query === '' || mb_strlen($query) > 180 || preg_match('/[\p{C}]/u', $query)) {
                return $this->askSlot($user, $flow, $slot, 'النص المدخل غير صالح. ');
            }
            $kind = self::lookupKind($slot);
            $res = $this->bridge->execute($user, 'staff_lookup', ['kind' => $kind, 'query' => $query, 'property' => 0]);
            if (($res['status'] ?? '') === 'staff_matches') {
                $items = $res['items'] ?? [];
                if (count($items) === 1) {
                    $flow['slots'][$slot] = (int) $items[0]['id'];
                    $flow['cands'] = null;
                    $flow['ask'] = null;
                    continue;
                }
                if (count($items) > 1) {
                    $flow['cands'] = ['slot' => $slot, 'options' => array_map(fn ($it) => [
                        'id' => (int) $it['id'], 'label' => (string) $it['label'], 'detail' => (string) ($it['detail'] ?? ''),
                    ], array_slice($items, 0, 5))];
                    $flow['ask'] = $slot;
                    $this->putFlow($user, $flow);
                    $lines = [];
                    foreach ($flow['cands']['options'] as $i => $o) {
                        $lines[] = ($i + 1).') '.$o['label'].' (#'.$o['id'].')'.($o['detail'] !== '' ? ' — '.$o['detail'] : '');
                    }
                    return self::resp('v23_disambiguate', "وجدت عدة نتائج مطابقة لـ «{$query}». لم أختر أي سجل تلقائياً. اكتب رقم الخيار (مثلاً 1) أو (#رقم) للمتابعة:\n".implode("\n", $lines)."\n(اكتب «إلغاء المسودة» للتراجع.)", 'read_only');
                }
                $flow['cands'] = null;
                $flow['ask'] = $slot;
                $this->putFlow($user, $flow);
                return self::resp('v23_not_found', "لم أجد مطابقة لـ «{$query}» ضمن سجلات شركتك ونطاق صلاحيتك. اكتب اسماً أو مرجعاً آخر، أو «إلغاء المسودة».", 'read_only');
            }
            if (($res['status'] ?? '') === 'staff_lookup_too_many') {
                $this->putFlow($user, $flow);
                return self::resp('v23_lookup_broad', 'النتائج كثيرة جداً. حدّد اسماً أو جزءاً أوضح للبحث.', 'read_only');
            }
            $this->putFlow($user, null);
            return self::resp('v23_lookup_failed', 'تعذّر إجراء البحث التشغيلي الآن (قد تكون الكتابة أو الاشتراك مقيّداً). لم يُنشأ أي تغيير.', 'read_only');
        }

        // All required slots resolved -> build exact V23 payload and prepare a non-writing draft.
        $s = $flow['slots'];
        $payload = match ($flow['type']) {
            'ticket_create' => ['action' => 'ticket_create', 'subject_type' => 'common_area', 'subject' => (int) $s['property_id'], 'title' => $s['title'], 'due' => (string) ($s['due'] ?? '')],
            'ticket_assign' => ['action' => 'ticket_assign', 'ticket' => (int) $s['ticket_id'], 'worker' => (int) $s['worker_id']],
            'ticket_update' => ['action' => 'ticket_update', 'ticket' => (int) $s['ticket_id'], 'target' => (string) $s['target']],
            'task_create' => ['action' => 'create', 'worker' => (int) $s['worker_id'], 'subject_type' => 'property', 'subject' => (int) $s['property_id'], 'title' => $s['title'], 'due' => (string) ($s['due'] ?? '')],
            'task_update' => ['action' => 'update', 'task' => (int) $s['task_id'], 'target' => (string) $s['target']],
            default => [],
        };
        if (!$payload) {
            $this->putFlow($user, null);
            return self::resp('v23_invalid_action', 'تعذّر تكوين مسودة صالحة. حاول مرة أخرى بوصف أوضح.', 'read_only');
        }
        $res = $this->bridge->execute($user, 'staff_prepare', $payload);
        $this->putFlow($user, null);
        return $this->draftReply($res);
    }

    private function askSlot(User $user, array $flow, string $slot, string $prefix = ''): array
    {
        $flow['ask'] = $slot;
        $flow['cands'] = null;
        $this->putFlow($user, $flow);
        $prompt = match ($slot) {
            'property_id' => 'في أي عقار؟ اكتب اسم العقار (أو #رقمه التعريفي) ضمن شركتك.',
            'worker_id' => 'من الفني / العامل المسؤول؟ اكتب اسمه (أو #رقمه التعريفي).',
            'ticket_id' => 'أي بلاغ تقصد؟ اكتب #رقمه التعريفي أو مرجعه أو جزءاً من عنوانه.',
            'task_id' => 'أي مهمة تقصد؟ اكتب #رقمها التعريفي أو جزءاً من عنوانها.',
            'title' => 'اكتب وصفاً موجزاً وواضحاً للعمل المطلوب (3 إلى 190 حرفاً) — مثل «تسريب مياه في الممر».',
            'target' => $flow['type'] === 'task_update'
                ? 'اكتب الحالة الجديدة للمهمة: «قيد التنفيذ» أو «منجزة» أو «ملغاة».'
                : 'اكتب الحالة الجديدة للبلاغ: «قيد المراجعة»، «قيد التنفيذ»، «بانتظار»، «منجز»، «مغلق» أو «ملغي» (حسب انتقالات الحالة المسموح بها).',
            default => 'أكمل البيانات المطلوبة.',
        };
        $filled = [];
        foreach ($flow['slots'] as $k => $v) {
            if ($v !== null && $v !== '') $filled[] = $k;
        }
        $hint = $flow['type'] === 'ticket_create' ? ' (بلاغ صيانة مشترك — مسودة غير محفوظة)' : ' (مسودة غير محفوظة)';
        return self::resp('v23_need_input', $prefix.$prompt.$hint."\nيمكنك الكتابة بالعربية أو الإنجليزية، واكتب «إلغاء المسودة» في أي وقت للتوقف دون حفظ أي شيء.", 'read_only');
    }

    private function draftReply(array $res): array
    {
        return match ($res['status'] ?? '') {
            'staff_drafted' => self::resp('v23_action_proposed',
                "مسودة إجراء مقترحة — لم يتم حفظ أي تغيير في قاعدة البيانات بعد.\n".$res['summary']."\n\nرمز التأكيد: {$res['code']} (صالح لمدة 10 دقائق). اضغط «تأكيد التنفيذ» أو اكتب «تأكيد الإجراء {$res['code']}». للإلغاء اكتب «إلغاء المسودة».",
                'proposed', ['draft' => ['code' => (string) $res['code'], 'summary' => (string) $res['summary'], 'expires_seconds' => 600]]),
            'staff_disabled' => self::resp('v23_disabled', 'الكتابة متوقفة حالياً وفق إعدادات اشتراك أو ترخيص الشركة. لم يتم حفظ أي تغيير.', 'read_only'),
            'staff_target_invalid' => self::resp('v23_target_invalid', 'السجل المستهدف غير صالح أو الحالة الحالية لا تسمح بهذا الانتقال (مثلاً: البلاغ الجديد يُنقل أولاً إلى «قيد المراجعة» أو «إسناد البلاغ»). لم يتم إنشاء مسودة أو حفظ أي تغيير. راجع قائمة البلاغات أو المهام ثم أعد الطلب.', 'read_only'),
            default => self::resp('v23_prepare_denied', 'لم يتم إنشاء مسودة بسبب عدم توفر الصلاحية أو تحقق بيانات الإجراء. لا توجد كتابة في السجلات.', 'read_only'),
        };
    }

    public function confirm(User $user, string $code): array
    {
        if ($user->role === 'field_worker') {
            $w = Worker::where('company_id', (int) $user->company_id)->where('user_id', (int) $user->id)->where('status', 'active')->first();
            if (!$w) return self::resp('worker_profile_missing', 'لم يُربط حسابك بملف عامل نشط.', 'read_only');
            return $this->confirmWorker($user, $w, $code);
        }
        return $this->confirmStaff($user, $code);
    }

    public function cancel(User $user): array
    {
        if ($user->role === 'field_worker') {
            $this->putWorkerDraft($user, null);
            return self::resp('v23_action_cancelled', 'تم إلغاء المسودة — لم يُحفظ أي تغيير على مهمتك.', 'cancelled');
        }
        return $this->cancelStaff($user);
    }

    public function confirmStaff(User $user, ?string $code): array
    {
        if (!$this->bridge->available($user)) return $this->staffPermissionReply($user);
        if ($code === null || $code === '') $code = $this->bridge->pendingDraftCode($user);
        if ($code === null || !preg_match('/^\d{6}$/', (string) $code)) {
            return self::resp('action_no_draft', 'لا توجد مسودة معلّقة صالحة للتأكيد (ربما نُفذت أو انتهت صلاحيتها بعد 10 دقائق). أنشئ مسودة جديدة أولاً.', 'read_only');
        }
        $res = $this->bridge->execute($user, 'staff_confirm', ['code' => (string) $code]);
        $status = $res['status'] ?? '';
        if ($status !== 'staff_saved') {
            return match ($status) {
                'wrong_code' => self::resp('action_wrong_code', 'رمز التأكيد غير مطابق للمسودة المعلقة — لم يتم تنفيذ أي كتابة.', 'read_only'),
                'staff_no_draft' => self::resp('action_no_draft', 'لا توجد مسودة معلّقة بهذا الرمز أو انتهت صلاحيتها — لم يتم تنفيذ أي كتابة. إذا كنت نفّذتها سابقاً فهي محفوظة ولا تتكرر.', 'read_only'),
                'staff_disabled' => self::resp('v23_disabled', 'الكتابة متوقفة وفق اشتراك أو ترخيص الشركة — لم يُحفظ شيء.', 'read_only'),
                'staff_target_invalid' => self::resp('v23_target_changed', 'تغيّرت بيانات أو حالة السجل منذ إعداد المسودة فلم يتم الحفظ. أعد إعداد مسودة جديدة بعد مراجعة السجل.', 'read_only'),
                default => self::resp('v23_permission', 'لا تملك صلاحية تأكيد هذا الإجراء — لم يتم أي حفظ.', 'read_only'),
            };
        }

        $this->putFlow($user, null);
        $cid = (int) $user->company_id;
        // Independent DB verification: only report completed when the row exists in this company with expected state.
        if (!empty($res['ticket'])) {
            $t = MaintenanceTicket::where('company_id', $cid)->with('worker:id,name')->whereKey((int) $res['ticket'])->first();
            $expected = (string) ($res['target'] ?? '');
            if (!$t || ($expected !== '' && $t->status !== $expected)) return $this->verifyFailed();
            $labels = MaintenanceTicket::statusLabels();
            $line = match ($res['action'] ?? '') {
                'ticket_create' => "تم إنشاء بلاغ الصيانة رقم {$t->reference} (سجل #{$t->id})\nالعنوان: {$t->title}\nالحالة المسجّلة: ".($labels[$t->status] ?? $t->status),
                'ticket_assign' => 'تم إسناد البلاغ '.$t->reference.' (#'.$t->id.')'.($t->worker ? ' إلى الفني: '.$t->worker->name : '').' — الحالة: '.($labels[$t->status] ?? $t->status),
                default => 'أصبحت حالة البلاغ '.$t->reference.' (#'.$t->id.'): '.($labels[$t->status] ?? $t->status),
            };
            $url = self::internalPath('maintenance.show', ['ticket' => (int) $t->id]);
            return self::resp('v23_action_completed', "تم التنفيذ بنجاح بعد التأكيد الصريح، وتم التحقق من السجل في قاعدة البيانات.\n{$line}\n(إعادة نفس التأكيد لا تكرر السجل.)", 'completed', [
                'details_url' => $url,
                'sources' => [['label' => 'فتح بلاغ الصيانة '.$t->reference, 'url' => $url]],
                'record' => ['type' => 'maintenance_ticket', 'id' => (int) $t->id, 'reference' => (string) $t->reference, 'status' => (string) $t->status],
            ]);
        }
        if (!empty($res['task'])) {
            $t = WorkerTask::where('company_id', $cid)->whereKey((int) $res['task'])->first();
            $expected = (string) ($res['target'] ?? '');
            if (!$t || ($expected !== '' && $t->status !== $expected)) return $this->verifyFailed();
            $stLabel = WorkerTask::STATUS_LABELS[$t->status] ?? $t->status;
            $url = self::internalPath('workers.tasks');
            return self::resp('v23_action_completed', "تم التنفيذ بنجاح بعد التأكيد الصريح، وتم التحقق من السجل في قاعدة البيانات.\nالمهمة «{$t->title}» (#{$t->id}) — الحالة المسجّلة: {$stLabel}", 'completed', [
                'details_url' => $url,
                'sources' => [['label' => 'فتح قائمة مهام العاملين', 'url' => $url]],
                'record' => ['type' => 'worker_task', 'id' => (int) $t->id, 'status' => (string) $t->status],
            ]);
        }
        return $this->verifyFailed();
    }

    private function verifyFailed(): array
    {
        return self::resp('action_verification_failed', 'تعذّر التحقق من السجل الناتج في قاعدة البيانات ضمن شركتك؛ لذلك لا أؤكد اكتمال الإجراء. راجع السجل المرتبط قبل أي محاولة جديدة.', 'read_only');
    }

    public function cancelStaff(User $user): array
    {
        $this->putFlow($user, null);
        if ($this->bridge->available($user)) $this->bridge->execute($user, 'staff_cancel');
        return self::resp('v23_action_cancelled', 'تم إلغاء المسودة وبيانات الإكمال الجارية — لم تُكتب أي تغييرات في سجلات الشركة.', 'cancelled');
    }

    private function reportReply(User $user): array
    {
        $r = $this->bridge->execute($user, 'staff_report');
        if (($r['status'] ?? '') !== 'staff_report') {
            return self::resp('v23_disabled', 'التقرير التشغيلي متوقف أو غير متاح حسب حالة الاشتراك والصلاحية.', 'read_only');
        }
        $t = $r['tasks'] ?? []; $k = $r['tickets'] ?? [];
        $txt = "التقرير التشغيلي اليومي ({$r['date']}) من محرك V23:\n"
            .'• المهام المفتوحة: '.($t['open'] ?? 0).' — اليوم: '.($t['today'] ?? 0).' — المتأخرة: '.($t['overdue'] ?? 0)."\n"
            .'• البلاغات المفتوحة: '.($k['open'] ?? 0).' — اليوم: '.($k['today'] ?? 0).' — المتأخرة: '.($k['overdue'] ?? 0)."\n"
            .'• بلاغات بلا عامل مسند: '.($r['unassigned'] ?? 0).' — فنيون نشطون: '.($r['workers'] ?? 0);
        $rows = array_merge(
            array_map(fn ($id) => ['مهمة متأخرة', '#'.$id], $t['overdue_ids'] ?? []),
            array_map(fn ($id) => ['بلاغ متأخر', '#'.$id], $k['overdue_ids'] ?? [])
        );
        return self::resp('v23_staff_report', $txt, 'read_only', [
            'table' => ['columns' => ['النوع', 'المعرّف'], 'rows' => $rows, 'total' => count($rows)],
            'details_url' => self::internalPath('workers.tasks'),
            'sources' => [
                ['label' => 'مهام العاملين', 'url' => self::internalPath('workers.tasks')],
                ['label' => 'لوحة الصيانة', 'url' => self::internalPath('maintenance.index')],
            ],
        ]);
    }

    private function listReply(User $user, string $kind, int $page): array
    {
        $r = $this->bridge->execute($user, 'staff_list', ['list' => $kind, 'page' => $page]);
        if (($r['status'] ?? '') !== 'staff_list') return self::resp('v23_list_denied', 'تعذّر عرض القائمة (قد تكون الكتابة أو الاشتراك مقيّداً).', 'read_only');
        $names = ['properties' => 'العقارات', 'workers' => 'الفنيون', 'tasks' => 'المهام المفتوحة', 'tickets' => 'البلاغات المفتوحة'];
        $lines = [];
        foreach ($r['items'] as $it) {
            $extra = [];
            foreach ($it as $k => $v) if (!in_array($k, ['id', 'name'], true)) $extra[] = $v;
            $lines[] = '• #'.($it['id'] ?? '').' '.($it['name'] ?? $it['reference'] ?? ($it['title'] ?? '')).($extra ? ' — '.implode('، ', $extra) : '');
        }
        $url = match ($kind) {
            'properties' => self::internalPath('property-units.index'),
            'workers' => self::internalPath('workers.index'),
            'tasks' => self::internalPath('workers.tasks'),
            default => self::internalPath('maintenance.index'),
        };
        return self::resp('v23_staff_list', 'قائمة '.($names[$kind] ?? $kind)." (صفحة {$page} — حتى 10 عناصر".(($r['more'] ?? false) ? '، توجد صفحات أخرى أرسل «صفحة '.($page + 1).'»' : '')."):\n".(implode("\n", $lines) ?: 'لا توجد عناصر.'), 'read_only', [
            'details_url' => $url, 'sources' => [['label' => 'فتح القائمة الكاملة', 'url' => $url]],
        ]);
    }

    private function lookupReply(User $user, string $kind, string $query): array
    {
        $r = $this->bridge->execute($user, 'staff_lookup', ['kind' => $kind, 'query' => $query, 'property' => 0]);
        if (($r['status'] ?? '') !== 'staff_matches') return self::resp('v23_lookup_failed', 'لم يكتمل البحث التشغيلي أو النتائج واسعة جداً.', 'read_only');
        $labels = ['property' => 'عقار', 'worker' => 'فني/عامل', 'task' => 'مهمة', 'ticket' => 'بلاغ'];
        $items = $r['items'] ?? [];
        $lines = array_map(fn ($it) => '• #'.$it['id'].' '.$it['label'].(!empty($it['detail']) ? ' — '.$it['detail'] : ''), $items);
        return self::resp('v23_lookup', 'نتائج البحث عن '.($labels[$kind] ?? $kind)." «{$query}»:\n".(implode("\n", $lines) ?: 'لا توجد مطابقة ضمن نطاق صلاحيتك.').(($r['more'] ?? false) ? "\n(توجد نتائج أخرى — حدّد البحث أكثر.)" : ''), 'read_only');
    }

    // ---------------- Field worker (own tasks/tickets only, never LocalAssistant/company-wide data) ----------------

    public function handleFieldWorker(User $user, string $question): array
    {
        $cid = (int) $user->company_id;
        $w = Worker::where('company_id', $cid)->where('user_id', (int) $user->id)->where('status', 'active')->first();
        if (!$w) {
            return self::resp('worker_profile_missing', 'لم يُربط حسابك بملف عامل نشط. تواصل مع مدير الشركة لربط الحساب قبل عرض المهام.', 'read_only');
        }
        $cmd = V23StaffParser::detect($question);
        if ($cmd !== null && $cmd['type'] === 'confirm') return $this->confirmWorker($user, $w, $cmd['code']);
        if ($cmd !== null && $cmd['type'] === 'cancel') {
            $this->putWorkerDraft($user, null);
            return self::resp('v23_action_cancelled', 'تم إلغاء المسودة — لم يُحفظ أي تغيير على مهمتك.', 'cancelled');
        }

        $n = LocalAssistant::normalize($question);
        $isTasks = str_contains($n, 'مهامي') || str_contains($n, 'المهام المطلوبة مني') || str_contains($n, 'my tasks');
        $isTickets = str_contains($n, 'بلاغاتي') || str_contains($n, 'البلاغات المسندة الي') || str_contains($n, 'my tickets');

        if ($isTasks || (!$isTickets && ($cmd === null) && str_contains($n, 'مهام'))) {
            $tasks = WorkerTask::where('company_id', $cid)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress'])
                ->with('property:id,name')->orderBy('due_on')->limit(20)->get(['id', 'title', 'property_id', 'status', 'due_on']);
            $lines = $tasks->map(fn ($t) => '• #'.$t->id.' '.$t->title.' — '.($t->property?->name ?? '').' — '.(WorkerTask::STATUS_LABELS[$t->status] ?? $t->status).($t->due_on ? ' — الموعد '.$t->due_on->format('Y-m-d') : ''))->all();
            $url = self::internalPath('field.index');
            return self::resp('field_my_tasks', 'مهامك المفتوحة فقط ('.count($tasks).' ظاهرة من إجمالي '.WorkerTask::where('company_id', $cid)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress'])->count()."):\n".(implode("\n", $lines) ?: 'لا توجد مهام مفتوحة مسندة إليك.'), 'read_only', [
                'details_url' => $url, 'sources' => [['label' => 'صفحة مهامي', 'url' => $url]],
            ]);
        }

        if ($isTickets) {
            $tickets = \App\Models\MaintenanceTicket::where('company_id', $cid)
                ->where(fn ($q) => $q->where('worker_id', $w->id)->orWhere('responsible_worker_id', $w->id))
                ->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->with('property:id,name')->orderBy('due_on')->limit(20)->get(['id', 'reference', 'title', 'status', 'property_id', 'due_on']);
            $labels = MaintenanceTicket::statusLabels();
            $lines = $tickets->map(fn ($t) => '• '.$t->reference.' — '.$t->title.' ('.($t->property?->name ?? '').') — '.($labels[$t->status] ?? $t->status))->all();
            $url = self::internalPath('field.index');
            return self::resp('field_my_tickets', 'البلاغات المسندة إليك فقط ('.count($tickets)."):\n".(implode("\n", $lines) ?: 'لا توجد بلاغات مفتوحة مسندة إليك.'), 'read_only', [
                'details_url' => $url, 'sources' => [['label' => 'صفحة مهامي وبلاغاتي', 'url' => $url]],
            ]);
        }

        if ($cmd !== null && $cmd['type'] === 'task_update') {
            $target = $cmd['target'];
            if (!$target) return self::resp('field_need_status', 'حدّد الحالة الجديدة لمهمتك: «قيد التنفيذ» أو «منجزة». لا يمكنك تغيير مهمة عامل آخر.', 'read_only');
            $q = WorkerTask::where('company_id', $cid)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress']);
            $rawTask = (string) ($cmd['task'] ?? '');
            if (str_starts_with($rawTask, '#')) $t = (clone $q)->whereKey((int) substr($rawTask, 1))->first();
            else $t = (clone $q)->where('title', 'like', '%'.mb_substr($rawTask, 0, 60).'%')->limit(1)->first();
            if (!$t) return self::resp('field_task_denied', 'المهمة غير موجودة ضمن مهامك المفتوحة المسندة إليك (أو مكتملة بالفعل). لا يمكن تحديث مهام زملائك أو مهام خارج شركتك.', 'read_only');
            if ($t->status === $target) return self::resp('field_already_status', 'المهمة #'.$t->id.' («'.$t->title.'») في حالة «'.(WorkerTask::STATUS_LABELS[$t->status] ?? $t->status).'» مسبقاً — لا يوجد تغيير مطلوب.', 'read_only');

            $code = (string) random_int(100000, 999999);
            $summary = 'تحديث مهمتك «'.$t->title.'» (#'.$t->id.') من «'.(WorkerTask::STATUS_LABELS[$t->status] ?? $t->status).'» إلى «'.(WorkerTask::STATUS_LABELS[$target] ?? $target).'»';
            $this->putWorkerDraft($user, [
                'code' => $code, 'task_id' => (int) $t->id, 'target' => $target, 'summary' => $summary,
                'snapshot' => hash('sha256', json_encode($t->getRawOriginal(), JSON_THROW_ON_ERROR)),
            ]);
            return self::resp('field_action_proposed', "مسودة تحديث لمهمتك فقط — لم يُحفظ أي تغيير بعد.\n{$summary}\n\nاضغط «تأكيد التنفيذ» أو اكتب «تأكيد الإجراء {$code}» خلال 10 دقائق. للإلغاء: «إلغاء المسودة».", 'proposed', [
                'draft' => ['code' => $code, 'summary' => $summary, 'expires_seconds' => 600],
            ]);
        }

        $openTasks = WorkerTask::where('company_id', $cid)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress'])->count();
        $openTickets = \App\Models\MaintenanceTicket::where('company_id', $cid)->where(fn ($q) => $q->where('worker_id', $w->id)->orWhere('responsible_worker_id', $w->id))->whereIn('status', MaintenanceTicket::OPEN_STATUSES)->count();
        $url = self::internalPath('field.index');
        return self::resp('field_help', "أهلاً {$w->name}. هذه الواجهة تعرض لك مهامك وبلاغاتك المسندة إليك فقط (لا ترى المبالغ المالية أو بيانات المستأجرين أو مهام الآخرين).\nلديك الآن {$openTasks} مهام مفتوحة و{$openTickets} بلاغات مسندة إليك.\nاسأل: «مهامي» أو «بلاغاتي»، أو لتحديث حالة مهمتك اكتب: «حدّث المهمة #رقم إلى قيد التنفيذ» أو «إلى منجزة» — سأعرض مسودة لن تُحفظ إلا بعد تأكيدك الصريح.", 'read_only', [
            'details_url' => $url, 'sources' => [['label' => 'صفحة مهامي', 'url' => $url]],
        ]);
    }

    private function getWorkerDraft(User $u): ?array
    {
        $all = session()->get(self::WORKER_DRAFTS, []);
        $d = is_array($all) ? ($all[$this->key($u)] ?? null) : null;
        if (!is_array($d) || ($d['expires'] ?? 0) < time()) {
            $this->putWorkerDraft($u, null);
            return null;
        }
        return $d;
    }

    private function putWorkerDraft(User $u, ?array $d): void
    {
        $all = session()->get(self::WORKER_DRAFTS, []);
        if (!is_array($all)) $all = [];
        if ($d === null) unset($all[$this->key($u)]);
        else $all[$this->key($u)] = $d + ['expires' => time() + 600];
        session()->put(self::WORKER_DRAFTS, $all);
    }

    private function confirmWorker(User $user, Worker $w, ?string $code): array
    {
        $cid = (int) $user->company_id;
        $receipts = session()->get(self::WORKER_RECEIPTS, []);
        if (!is_array($receipts)) $receipts = [];
        $draft = $this->getWorkerDraft($user);
        $code = ($code === null || $code === '') ? ($draft['code'] ?? null) : $code;
        if (!is_string($code) || !preg_match('/^\d{6}$/', $code)) {
            return self::resp('action_no_draft', 'لا توجد مسودة تحديث مهمة صالحة حالياً. أرسل «مهامي» ثم اختر المهمة وحالتها.', 'read_only');
        }
        $rKey = $this->key($user).'.'.$code;
        $prior = $receipts[$rKey] ?? null;
        if (is_array($prior) && isset($prior['task_id'], $prior['target'])) {
            $t = WorkerTask::where('company_id', $cid)->where('worker_id', $w->id)->whereKey((int) $prior['task_id'])->first();
            if ($t && $t->status === $prior['target']) return $this->workerCompleted($t, true);
            return self::resp('v23_target_changed', 'حالة المهمة تغيرت لاحقاً — لم يُنفّذ أي تعديل جديد.', 'read_only');
        }
        if (!$draft) return self::resp('action_no_draft', 'لا توجد مسودة تحديث مهمة صالحة حالياً (أو نُفذت سابقاً). أرسل «مهامي» لعرض المهام المفتوحة.', 'read_only');
        if (!hash_equals($draft['code'], $code)) {
            return self::resp('action_wrong_code', 'رمز التأكيد غير صحيح — لم يُحفظ أي تغيير.', 'read_only');
        }

        try {
            $result = DB::transaction(function () use ($user, $w, $draft, $cid) {
                $t = WorkerTask::where('company_id', $cid)->where('worker_id', $w->id)->whereIn('status', ['pending', 'in_progress'])->whereKey($draft['task_id'])->lockForUpdate()->first();
                if (!$t || !in_array($draft['target'], ['in_progress', 'done'], true)) throw new RuntimeException('invalid_task');
                if (!hash_equals((string) $draft['snapshot'], hash('sha256', json_encode($t->getRawOriginal(), JSON_THROW_ON_ERROR)))) throw new RuntimeException('changed_task');
                if ($draft['target'] === 'in_progress' && $t->status !== 'pending' && $t->status !== 'in_progress') throw new RuntimeException('invalid_transition');
                Auth::setUser($user);
                WorkerController::applyTaskUpdate($t, ['status' => $draft['target']]);
                $t = $t->fresh();
                if (!$t || $t->status !== $draft['target']) throw new RuntimeException('verify_failed');
                return $t;
            });
        } catch (Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('assistant.worker_confirm_failed', ['company_id' => $user->company_id, 'user_id' => $user->id, 'code' => $e instanceof RuntimeException ? $e->getMessage() : get_class($e), 'at' => basename($e->getFile()).':'.$e->getLine()]);
            $this->putWorkerDraft($user, null);
            return self::resp('v23_target_changed', 'تغيّرت حالة المهمة أو تعذّر التحقق من التحديث فلم يُحفظ شيء. راجع «مهامي» وأعد المسودة.', 'read_only');
        }

        $this->putWorkerDraft($user, null);
        $receipts[$rKey] = ['task_id' => (int) $result->id, 'target' => $result->status, 'ts' => time()];
        if (count($receipts) > 10) $receipts = array_slice($receipts, -10, null, true);
        session()->put(self::WORKER_RECEIPTS, $receipts);
        return $this->workerCompleted($result, false);
    }

    private function workerCompleted(WorkerTask $t, bool $repeat): array
    {
        $url = self::internalPath('field.index');
        return self::resp('v23_action_completed', "تم تحديث مهمتك والتحقق من الحالة في قاعدة البيانات".($repeat ? ' (هذا تأكيد مكرر لنفس العملية ولم يتكرر التعديل)' : '').":\n«{$t->title}» (#{$t->id}) — الحالة المسجّلة: ".(WorkerTask::STATUS_LABELS[$t->status] ?? $t->status), 'completed', [
            'details_url' => $url, 'sources' => [['label' => 'فتح صفحة مهامي', 'url' => $url]],
            'record' => ['type' => 'worker_task', 'id' => (int) $t->id, 'status' => (string) $t->status],
        ]);
    }
}
