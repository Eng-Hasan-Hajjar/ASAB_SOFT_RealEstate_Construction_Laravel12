<?php

namespace App\Services\Assistant;

use App\Services\LocalAssistant;

/**
 * Deterministic Arabic/English parser for V23 staff operations. Never outputs database IDs:
 * all names/numbers become lookup strings resolved through V23 staff_lookup, and all writes
 * remain proposals until an explicit server-side confirmation code is confirmed.
 */
final class V23StaffParser
{
    public const TARGET_TASK = [
        'in_progress' => ['قيد التنفيذ', 'جاري التنفيذ', 'جاري', 'ابدا', 'ابدأ', 'in_progress', 'in progress'],
        'done' => ['منجزة', 'مكتملة', 'تمت', 'انجزت', 'أنجزت', 'انجاز', 'done', 'completed'],
        'cancelled' => ['ملغاة', 'ملغية', 'الغاء المهمه', 'cancelled', 'canceled'],
    ];

    public const TARGET_TICKET = [
        'under_review' => ['قيد المراجعة', 'مراجعة', 'under_review', 'under review'],
        'in_progress' => ['قيد التنفيذ', 'جاري التنفيذ', 'in_progress', 'in progress'],
        'waiting' => ['بانتظار', 'انتظار', 'waiting'],
        'resolved' => ['منجز', 'تم الحل', 'تم الاصلاح', 'تم الإصلاح', 'resolved'],
        'closed' => ['مغلق', 'اغلاق', 'إغلاق', 'closed'],
        'cancelled' => ['ملغي', 'ملغى', 'cancelled', 'canceled'],
    ];

    public static function digits(string $s): string
    {
        return strtr($s, ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9',
            '۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9']);
    }

    private static function norm(string $s): string
    {
        return LocalAssistant::normalize(self::digits($s));
    }

    public static function mapStatus(string $text, array $map): ?string
    {
        $n = self::norm($text);
        foreach ($map as $code => $phrases) {
            foreach ($phrases as $p) {
                if (str_contains($n, self::norm($p))) return $code;
            }
        }
        return null;
    }

    /** Returns a command array or null. */
    public static function detect(string $q): ?array
    {
        $q = trim(self::digits($q));
        if ($q === '') return null;
        $n = self::norm($q);

        // Explicit confirmation with optional 6-digit code (never bare "تمام"/"نعم").
        if (preg_match('/^(?:تأكيد|اكد|أكد)\s+(?:الإجراء|الاجراء|التنفيذ|المسودة|المسوده|الحفظ)(?:\s+([0-9]{6}))?\s*$/u', $q, $m)
            || preg_match('/^confirm(?:\s+(?:action|execution|draft))?(?:\s+(\d{6}))?$/i', $q, $m2)) {
            return ['type' => 'confirm', 'code' => ($m[1] ?? $m2[1] ?? '') ?: null];
        }
        if (preg_match('/^(?:الغاء|إلغاء)\s+(?:الإجراء|الاجراء|المسودة|المسوده|العملية)\s*$/u', $q)
            || preg_match('/^cancel(?:\s+(?:draft|action))?$/i', $q)) {
            return ['type' => 'cancel'];
        }

        // V23 staff reports and lists (phrased distinctly from V13 analytics questions).
        if (str_contains($n, self::norm('التقرير التشغيلي')) || str_contains($n, self::norm('تقرير تشغيلي'))
            || str_contains($n, 'daily operations report') || str_contains($n, self::norm('تقرير وكيل المهام'))) {
            return ['type' => 'report'];
        }
        $page = 1;
        if (preg_match('/صفحة\s+(\d{1,3})/u', $q, $pm)) $page = max(1, min(1000, (int) $pm[1]));
        foreach ([
            'properties' => ['قائمة العقارات', 'قائمة عقارات', 'قائمة العمائر'],
            'workers' => ['قائمة الفنيين', 'قائمة العمال', 'الفنيين المتاحين للمهام'],
            'tasks' => ['قائمة المهام', 'مهام الوكيل'],
            'tickets' => ['قائمة البلاغات', 'قائمة بلاغات', 'بلاغات الوكيل المفتوحة'],
        ] as $list => $phrases) {
            foreach ($phrases as $p) {
                if (str_contains($n, self::norm($p))) return ['type' => 'list', 'list' => $list, 'page' => $page];
            }
        }

        if (preg_match('/^ابحث\s+(?:عن\s+)?(عقار|عقارات|فني|عامل|مهمة|بلاغ)\s+(.+)$/u', $q, $lm)) {
            $kind = match ($lm[1]) {
                'عقار', 'عقارات' => 'property', 'فني', 'عامل' => 'worker', 'مهمة' => 'task', default => 'ticket',
            };
            return ['type' => 'lookup', 'kind' => $kind, 'query' => trim($lm[2])];
        }

        // Ticket assignment: «أسند البلاغ #12 إلى أحمد» / «assign ticket #12 to Ahmed».
        if (preg_match('/(?:اسند|أسند|اعهد|أعهد)\s+(?:ال)?بلاغ\s+(.+?)\s+(?:الى|إلى|للفني|للعامل|لعامل)\s+(.+)$/u', $q, $am)) {
            return ['type' => 'ticket_assign', 'ticket' => self::cleanRef($am[1]), 'worker' => self::cleanTail($am[2])];
        }
        if (preg_match('/assign\s+ticket\s+(.+?)\s+to\s+(.+)$/i', $q, $am)) {
            return ['type' => 'ticket_assign', 'ticket' => self::cleanRef($am[1]), 'worker' => self::cleanTail($am[2])];
        }

        // Ticket status update.
        if (str_contains($n, 'بلاغ') && preg_match('/(?:حول|حوّل|غير|غيّر|حدث|حدّث|اجعل|خلّي|خلي)\s+(?:حالة\s+)?(?:ال)?بلاغ\s+(.+?)\s+(?:الى|إلى)\s+(.+)$/u', $q, $tm)) {
            return ['type' => 'ticket_update', 'ticket' => self::cleanRef($tm[1]), 'target' => self::mapStatus($tm[2], self::TARGET_TICKET)];
        }
        if (preg_match('/update\s+ticket\s+(.+?)\s+to\s+(.+)$/i', $q, $tm)) {
            return ['type' => 'ticket_update', 'ticket' => self::cleanRef($tm[1]), 'target' => self::mapStatus($tm[2], self::TARGET_TICKET)];
        }

        // Maintenance ticket creation (common area per V23 contract — explicit confirmation required).
        if (preg_match('/(?:بلاغ\s+صيانة\s*[:：]|(?:أنشئ|انشئ|سجل|تسجيل|أضف|افتح|فتح|إنشاء)\s+(?:لي\s+)?(?:بلاغ\s+صيانة|بلاغ)|(?:أريد|اريد|أبغى|ابغي|أبي|ابي|بدي)\s+تقديم\s+(?:لي\s+)?(?:بلاغ\s+صيانة|طلب\s+صيانة)|^تقديم\s+بلاغ\s+صيانة\s*$)/u', $q)) {
            $rest = preg_replace('/^(?:أنشئ|انشئ|سجل|تسجيل|أضف|افتح|فتح|إنشاء)\s+(?:لي\s+)?/u', '', $q);
            $rest = preg_replace('/^بلاغ(?:\s+صيانة)?\s*[:：]?\s*/u', '', (string) $rest);
            return ['type' => 'ticket_create'] + self::extractTicketFields($rest);
        }
        if (preg_match('/create\s+(?:maintenance\s+)?ticket[:\s]+(.+)$/i', $q, $cm)) {
            return ['type' => 'ticket_create'] + self::extractTicketFields($cm[1]);
        }

        // Worker task creation: «أنشئ مهمة للفني أحمد في عقار النور بعنوان فحص المضخة».
        if (preg_match('/(?:أنشئ|انشئ|أضف|اضف|أسند|اسند|سجل)\s+(?:لي\s+)?مهمة|مهمة\s+للفني/u', $q)) {
            $worker = null;
            if (preg_match('/(?:للفني|لعامل|للعامل|لموظف|لفني|فني)\s+([^،,:\n]+?)(?=\s+(?:في|في\s+عقار|بعنوان|بموعد)\b|$|[،,])/u', $q, $wm)) {
                $worker = trim($wm[1]);
            }
            $prop = null;
            if (preg_match('/(?:في|داخل)\s+(?:عقار|مبنى|عمارة)\s+([^،,:\n]+?)(?=\s+(?:بعنوان|عنوان|بموعد)|$|[،,:])/u', $q, $pm2)) {
                $prop = trim($pm2[1]);
            }
            $title = null;
            if (preg_match('/(?:بعنوان|عنوانها|المهمة)\s*[:：]?\s*(.+?)(?:\s+(?:بموعد|موعد)\s+\S+)?$/u', $q, $tm2)) {
                $title = trim($tm2[1]);
            } elseif (preg_match('/[:：]\s*([^:：]+)$/u', $q, $tm3)) {
                $title = trim($tm3[1]);
            }
            return ['type' => 'task_create', 'worker' => $worker, 'property' => $prop, 'title' => $title, 'due' => self::extractDue($q)];
        }
        if (preg_match('/create\s+task\s+for\s+(.+)$/i', $q, $cm2)) {
            return ['type' => 'task_create', 'worker' => trim($cm2[1]), 'property' => null, 'title' => null, 'due' => null];
        }

        // Worker task update: «حدّث المهمة #15 إلى منجزة» / «غيّر حالة المهمة 15 الى قيد التنفيذ».
        if (str_contains($n, 'مهمه') || str_contains($n, 'مهمة') || str_contains($n, 'task')) {
            if (preg_match('/(?:المهمة|مهمة)\s+(?:رقم\s+)?(#?\d{1,9})\s+(?:الى|إلى|→)\s+(.+)$/u', $q, $um)
                || preg_match('/(?:حدث|حدّث|غير|غيّر|حول)\s+(?:حالة\s+)?(?:المهمة|مهمة)\s+(#?\d{1,9})\s+(?:الى|إلى)\s+(.+)$/u', $q, $um)) {
                return ['type' => 'task_update', 'task' => self::cleanRef($um[1]), 'target' => self::mapStatus($um[2], self::TARGET_TASK)];
            }
            if (preg_match('/update\s+task\s+#?(\d{1,9})\s+to\s+(.+)$/i', $q, $um)) {
                return ['type' => 'task_update', 'task' => '#'.((int) $um[1]), 'target' => self::mapStatus($um[2], self::TARGET_TASK)];
            }
            // Also accept «أنجزت المهمة #12» / «المهمة #12 منجزة».
            if (preg_match('/(?:المهمة|مهمة)\s*(#\d{1,9}|\d{1,9})\s*(منجزه|منجزة|مكتمله|مكتملة|تمت)/u', $q, $um2)) {
                return ['type' => 'task_update', 'task' => self::cleanRef($um2[1]), 'target' => 'done'];
            }
        }

        return null;
    }

    private static function cleanRef(string $s): string
    {
        $s = trim(self::digits($s));
        if (preg_match('/#(\d{1,9})/', $s, $m)) return '#'.((int) $m[1]);
        if (preg_match('/^(\d{1,9})$/', $s, $m)) return '#'.((int) $m[1]);
        return mb_substr($s, 0, 120);
    }

    private static function cleanTail(string $s): string
    {
        $s = preg_replace('/\s+(?:بموعد|بتاريخ|اليوم|غداً|غدا|tomorrow|today)\b.*$/iu', '', trim($s));
        $clean = preg_replace('/^[\s.,،:：\-]+|[\s.,،:：\-]+$/u', '', (string) $s);
        return mb_substr((string) $clean, 0, 120);
    }

    private static function extractDue(string $q): string
    {
        $q = self::digits($q);
        if (preg_match('/\b(20\d{2}-\d{2}-\d{2})\b/', $q, $m)) return $m[1];
        $n = self::norm($q);
        if (str_contains($n, 'غدا') || str_contains($n, 'tomorrow')) return 'tomorrow';
        if (str_contains($n, 'اليوم') || str_contains($n, 'today')) return 'today';
        return '';
    }

    private static function extractTicketFields(string $rest): array
    {
        $prop = null;
        if (preg_match('/(?:في|داخل)\s+(?:عقار|مبنى|عمارة)\s+([^،,:\n]+?)(?=\s+(?:بعنوان|عنوان|بموعد)|$|[،,:])/u', $rest, $pm)) {
            $prop = trim($pm[1]);
        } elseif (preg_match('/عقار\s*(#\d+|\d{1,6})/u', $rest, $pm2)) {
            $prop = $pm2[1][0] === '#' ? $pm2[1] : '#'.$pm2[1];
        }
        $title = null;
        if (preg_match('/(?:بعنوان|عنوانه|الوصف)\s*[:：]?\s*(.+)$/u', $rest, $tm)) {
            $title = trim($tm[1]);
        } else {
            $title = trim($rest);
        }
        if ($title !== null) {
            if ($prop !== null) $title = preg_replace('/(?:في|داخل)\s+(?:عقار|مبنى|عمارة)\s+'.preg_quote($prop, '/').'\s*$/u', '', $title);
            $title = trim((string) preg_replace('/\s+(?:بموعد|موعد)\s+(?:20\d{2}-\d{2}-\d{2}|اليوم|غداً|غدا).*$/u', '', (string) $title));
            $title = (string) preg_replace('/^[\s.,،:：\-]+|[\s.,،:：\-]+$/u', '', (string) $title);
        }
        return ['title' => $title !== '' ? mb_substr((string) $title, 0, 190) : null, 'property' => $prop, 'due' => self::extractDue($rest)];
    }
}
