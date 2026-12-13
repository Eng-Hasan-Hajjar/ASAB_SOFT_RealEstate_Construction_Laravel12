<?php
namespace App\Services\Assistant;

/**
 * Concept vocabulary (Modern Standard Arabic + Saudi / Levantine colloquial + English).
 * Concepts, not answers: the classifier combines them, so a lone word such as «إيجار» never
 * returns a generic canned reply on its own.
 */
final class Lexicon
{
    public const CONCEPTS = [
        'unit' => ['وحده', 'وحدات', 'شقه', 'شقق', 'محل', 'محلات', 'مكتب', 'مكاتب', 'فيلا', 'استوديو', 'unit', 'units', 'apartment', 'apartments', 'flat'],
        'property' => ['عقار', 'عقارات', 'عماره', 'عمارات', 'مبنى', 'مبني', 'مباني', 'برج', 'بنايه', 'مجمع', 'building', 'property', 'properties'],
        'available' => ['متاح', 'متاحه', 'فاضي', 'فاضيه', 'فاضين', 'شاغر', 'شاغره', 'خاليه', 'خالي', 'فارغ', 'فارغه', 'available', 'vacant', 'empty'],
        'occupied' => ['موجر', 'موجره', 'المؤجره', 'مسكون', 'مسكونه', 'مشغول', 'مشغوله', 'rented', 'occupied', 'leased'],
        'inactive' => ['غير نشط', 'غير نشطه', 'معطل', 'معطله', 'موقوف', 'موقوفه', 'مجمد', 'مجمده', 'inactive'],
        'reserved' => ['محجوز', 'محجوزه', 'reserved'],
        'tenant' => ['مستاجر', 'مستاجرين', 'مستاجرون', 'مستاجره', 'ساكن', 'سكان', 'عميل', 'عملاء', 'tenant', 'tenants'],
        'former' => ['سابق', 'سابقين', 'السابقين', 'قديم', 'قدامى', 'طلعوا', 'former', 'previous'],
        'current' => ['حالي', 'حاليين', 'الحاليين', 'حاليا', 'current'],
        'lease' => ['عقد', 'عقود', 'العقود', 'تجديد', 'تجديدات', 'lease', 'leases', 'contract', 'contracts'],
        'expiring' => ['تنتهي', 'ينتهي', 'انتهاء', 'يخلص', 'بيخلص', 'بتخلص', 'تخلص', 'قريب', 'قريبه', 'expiring', 'expire'],
        'ended' => ['منتهي', 'منتهيه', 'المنتهيه', 'انتهت', 'خلصت', 'ended', 'expired'],
        'overdue' => ['متاخر', 'متاخره', 'متاخرات', 'متاخرين', 'ما دفع', 'مادفع', 'ما دفعوا', 'لم يدفع', 'لم يسدد', 'ما سدد', 'ماسدد', 'مديون', 'مديونين', 'متعثر', 'overdue', 'late'],
        'unpaid' => ['مستحق', 'مستحقات', 'غير مسدد', 'غير مسدده', 'غير مدفوع', 'باقي', 'ذمم', 'متبقي', 'unpaid', 'receivable', 'receivables'],
        'rent' => ['ايجار', 'ايجارات', 'اجار', 'الايجار', 'rent'],
        'payments' => ['دفعات', 'مدفوعات', 'الدفعات'],
        'receipt' => ['قبض', 'قبضنا', 'قبضت', 'مقبوض', 'مقبوضات', 'حصلنا', 'حصلت', 'تحصيل', 'التحصيل', 'محصل', 'دخل', 'ايراد', 'ايرادات', 'collected', 'collections', 'receipt', 'receipts', 'income', 'revenue'],
        'expense' => ['صرف', 'صرفت', 'صرفنا', 'صرفتوا', 'مصروف', 'مصروفات', 'مصاريف', 'المصاريف', 'نفقات', 'تكاليف', 'تكلفه', 'كلفه', 'كلفنا', 'دفعنا', 'spent', 'expense', 'expenses', 'cost', 'costs', 'spending'],
        'voucher' => ['سند', 'سندات', 'السندات', 'voucher', 'vouchers'],
        'electricity' => ['كهرباء', 'كهربا', 'الكهرباء', 'كهرب', 'electricity', 'power'],
        'water' => ['ماء', 'مياه', 'المياه', 'مويه', 'مي', 'water'],
        'consumption' => ['استهلاك', 'استهلكت', 'تستهلك', 'قراءه', 'قراءات', 'عداد', 'عدادات', 'consumption', 'meter', 'readings'],
        'maintenance' => ['صيانه', 'الصيانه', 'عطل', 'اعطال', 'الاعطال', 'بلاغ', 'بلاغات', 'تصليح', 'خراب', 'maintenance', 'repair', 'repairs'],
        'cleaning' => ['نظافه', 'تنظيف', 'cleaning'],
        'salary' => ['رواتب', 'راتب', 'اجور', 'salaries', 'salary', 'wages'],
        'recurring' => ['متكرر', 'متكرره', 'تتكرر', 'يتكرر', 'تكرار', 'recurring', 'repeated'],
        'guard' => ['حارس', 'حراس', 'الحارس', 'ناطور', 'نواطير', 'بواب', 'guard', 'guards', 'concierge'],
        'worker' => ['عامل', 'عمال', 'العمال', 'فني', 'فنيين', 'سباك', 'موظف', 'موظفين', 'worker', 'workers', 'technician', 'technicians'],
        'task' => ['مهمه', 'مهام', 'المهام', 'مهمات', 'task', 'tasks'],
        'commission' => ['عموله', 'عمولات', 'العموله', 'سعي', 'السعي', 'وساطه', 'commission', 'commissions', 'brokerage'],
        'deposit' => ['تامين', 'تامينات', 'التامين', 'التامينات', 'ضمان', 'ضمانات', 'الضمان', 'deposit', 'deposits'],
        'refund' => ['ارجاع', 'نرجع', 'يرجع', 'ترجع', 'نرده', 'رد', 'استرداد', 'استرجاع', 'refund', 'return'],
        'account' => ['صندوق', 'صناديق', 'الصندوق', 'بنك', 'البنك', 'بنوك', 'كاش', 'نقديه', 'cash', 'bank'],
        'balance' => ['رصيد', 'ارصده', 'balance', 'balances'],
        'ranking' => ['افضل', 'احسن', 'اعلى', 'اكثر', 'اقل', 'اسوا', 'ادنى', 'ترتيب', 'اداء', 'best', 'worst', 'top', 'ranking', 'performance'],
        'net' => ['صافي', 'ربح', 'ارباح', 'ربحيه', 'net', 'profit', 'cashflow'],
        'trend' => ['زاد', 'زادت', 'زياده', 'ارتفع', 'ارتفعت', 'ارتفاع', 'نقص', 'نقصت', 'انخفض', 'انخفضت', 'قارن', 'قارنها', 'مقارنه', 'compare', 'increase', 'increased', 'trend'],
        'anomaly' => ['غير طبيعي', 'مو طبيعي', 'مش طبيعي', 'غير معتاد', 'غير عادي', 'شاذ', 'غريب', 'مبالغ', 'unusual', 'abnormal', 'anomaly'],
        'approval' => ['اعتماد', 'معلق', 'معلقه', 'انتظار', 'بانتظار', 'pending', 'approval'],
        'summary' => ['ملخص', 'تلخيص', 'متابعه', 'يحتاج', 'تحتاج', 'تنبيه', 'تنبيهات', 'اشعار', 'اشعارات', 'انتباه', 'summary', 'alerts', 'attention'],
        'occupancy' => ['اشغال', 'الاشغال', 'شغور', 'الشغور', 'occupancy', 'vacancy'],
        'reservation' => ['حجز', 'حجوزات', 'الحجوزات', 'اقامه', 'اقامات', 'reservation', 'reservations', 'booking', 'bookings'],
        'count' => ['كم', 'عدد', 'how many', 'count'],
        'who' => ['مين', 'منو', 'من هو', 'من هم', 'who'],
        'gap' => ['فجوه', 'نسبه التحصيل', 'معدل التحصيل', 'gap'],
    ];

    /** @return array<string,bool> concepts present in the normalized question */
    public static function concepts(string $normalized): array
    {
        $found = [];
        foreach (self::CONCEPTS as $concept => $words) {
            if (ArabicText::hasAny($normalized, $words)) $found[$concept] = true;
        }
        // «ضمان/تأمين» inside «رد» questions are deposits, never maintenance; «كهربائي» is a technician.
        if (preg_match('/(?:^|\s)(?:ال)?كهربائي(?:\s|$)/u', $normalized)) { $found['worker'] = true; unset($found['electricity']); }
        // «غير نشطة» must not also count as «نشطة/active»; «موجر» never means «available».
        if (isset($found['inactive'])) unset($found['available']);
        return $found;
    }

    /** Expense / utility category requested, mapped to ledger categories. */
    public static function expenseCategories(array $c): ?array
    {
        return match (true) {
            isset($c['electricity']) => ['key' => 'electricity', 'label' => 'الكهرباء', 'categories' => ['electricity']],
            isset($c['water']) => ['key' => 'water', 'label' => 'الماء', 'categories' => ['water']],
            isset($c['maintenance']) => ['key' => 'maintenance', 'label' => 'الصيانة', 'categories' => ['maintenance']],
            isset($c['cleaning']) => ['key' => 'cleaning', 'label' => 'النظافة', 'categories' => ['cleaning']],
            isset($c['salary']) => ['key' => 'salary', 'label' => 'الرواتب والأجور', 'categories' => ['salary', 'wages']],
            isset($c['guard']) => ['key' => 'security_guard', 'label' => 'الحراسة', 'categories' => ['security_guard']],
            default => null,
        };
    }
}
