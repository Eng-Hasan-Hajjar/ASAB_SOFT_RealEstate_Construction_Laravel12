# V10.0 Test Report

التاريخ: 2026-12-02  
الأمر المنفذ فعلياً داخل بيئة العمل:
```bash
cd /tmp/work && /tmp/php artisan test
```
النتيجة الفعلية: **Tests: 106 passed (665 assertions)** — مدة التنفيذ 2.24s.  
البيئة: PHP 8.4.15 static CLI، Laravel 12، SQLite in-memory عبر `RefreshDatabase`.

## تغطية اختبارات V10 الجديدة (40 اختباراً)
- `V10RecycleBinTest` (8): soft delete/audit، منع الحذف بوجود عقد/فاتورة، استرجاع، منع استرجاع تحت أب محذوف، purge بصلاحية company_admin وtyped name، منع manager/viewer، عزل الشركات.
- `V10RentalStatusAuditTest` (6): dry-run لا يغير شيئاً، fix inactive→occupied مع audit old/new، stale occupied→available، maintenance لا تُعدّل تلقائياً، normalizing unknown status بحذر، `--company` scoping وشركة غير صالحة exit 1.
- `V10DocumentsTest` (7): سند قبض HTML برقم `RC-` ثابت ونص عربي، إعادة الطباعة لا تنشئ payments/postings/activity إضافية، PDF حقيقي `%PDF` وcontent-type، صلاحيات المالية 403 لـ viewer و200 لتقارير الوحدة/العقار، عزل الشركات 404، مجاميع كشف الحساب، تقرير الوحدة يعرض المستأجر الحالي.
- `V10ActivityLogTest` (5): create/update/delete/restore مع قيم، عزل الشركات، عدم تخزين الأسرار، صفحة السجل للإدارة فقط، الفلاتر.
- `V10BackupTest` (5): تصدير شركة يحتوي صفوفها فقط + sha256 manifest، المسار خارج public وحماية traversal، ترتيب manifests الأحدث أولاً، فشل النسخ الكامل على sqlite `:memory:` يسجل failed بصدق، routes لمالك المنصة فقط.
- `V10PwaTest` (4): manifest صالح مع أيقونات وmaskable، Service Worker يخزن static فقط ولا يحتوي مسارات tenant/finance/login/dashboard، صفحة offline بلا بيانات عملاء، layout يربط manifest/الزر/السكربت.
- `V10AssistantTest` (5): occupied مع أسماء المستأجرين، inactive مع تلميح audit-status، active properties، تفاصيل الوحدة بالكود وعدم العثور، المحذوفات تختفي من المتاح.

## إصلاح اختبارات سابقة (موثق، ليس حذفاً)
- `tests/Feature/AssistantUtilitiesTest.php`: أضيف `travelTo(now()->startOfMonth()->addDays(14))` لاختبارين كانا يفشلان يوم 1 من كل شهر بسبب تصادم `now()->startOfMonth()` مع `now()` في قيود قراءات العدادات (V9-B duplicate guard). لم يتم حذف أي اختبار ولم يتم إضعاف أي assertion.

## تحقق يدوي تم أثناء التنفيذ
- تم توليد PDF تجريبي بـ mPDF وتحويله إلى صورة؛ النص العربي ظهر متصل الحروف وباتجاه RTL صحيح. بقيت تجربة PWA install والـ MySQL dump على الخادم ضمن قائمة التحقق اليدوي.
