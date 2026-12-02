# ASAB SOFT Real Estate & Construction — V10.0 Release Notes

التاريخ: 2026-12-02  
النطاق: Customer Feedback, Data Protection & Professional Reporting — بناءً على ملاحظات عميل التجربة الأستاذ عمر.

## ملخص الإصدار
V10.0 تحديث تراكمي غير هدّام فوق خط V7/V8/V9-A/V9-B. لا يحذف أي وظيفة قائمة، ولا يعيد بناء المشروع، ولا يلمس بيانات الإنتاج، ولا يستخدم `migrate:fresh` أو `db:wipe`. جميع التعديلات تعمل مع RTL والعربية، والتحقق من الصلاحيات والمدخلات يتم server-side.

## حالة الخصائص
| الخاصية | الحالة | ملاحظات |
|---|---|---|
| V10-F01 PWA | IMPLEMENTED & TESTED (static/security) — MANUAL VERIFICATION REQUIRED on real device | Manifest + Service Worker + أيقونات + زر «تثبيت تطبيق عصب سوفت». اختبارات تؤكد عدم تخزين صفحات العملاء/المالية/الدخول في الكاش. تجربة beforeinstallprompt الفعلية تحتاج جهاز/متصفح حقيقي. |
| V10-F02 Status Integrity | IMPLEMENTED & TESTED | أمر `realestate:audit-status` مع dry-run افتراضي و`--fix` و`--company/--property/--unit`. لا تفعيل عشوائي؛ maintenance لا تُعاد كتابتها تلقائياً. تحسينات استيراد Excel: معاينة/تحقق/كشف تكرار داخل الملف/معاملات. |
| V10-F03 Documents & Reporting | IMPLEMENTED & TESTED | سند قبض/صرف، كشف حساب، تقارير عقار/وحدة/عداد، طباعة عقد وفاتورة HTML/PDF. A4 RTL، شعار، ترقيم صفحات، بدون sidebars في الطباعة. إعادة الطباعة لا تكرر payments/postings (مختبر). ملاحظة تقنية: تم إيقاف `useOTL` في mPDF لأن إصدارات Amiri الحالية تستخدم GSUB/GPOS lookup formats غير مدعومة في mPDF 8.3.x؛ تم التحقق بصرياً وآلياً أن النص العربي متصل وغير معكوس. |
| V10-F04 Data Protection | IMPLEMENTED & TESTED | Soft deletes للعقارات والوحدات وجهات الاتصال فقط (وليس للسجلات المالية)، سلة محذوفات، منع الحذف عند وجود عقود/فواتير/مدفوعات/عدادات، بدون cascade، استرجاع مفحوص، purge لأعلى صلاحية مع typed confirmation. |
| V10-F05 Safe Data Entry | IMPLEMENTED & TESTED (browser JS covered by markup/static tests; full interactive UX يحتاج مراجعة يدوية قصيرة) | ملخص مراجعة قبل الحفظ، عودة للتعديل، تأكيد للتغييرات الحساسة، منع double-submit، عدم تعديل العقود/الفواتير التاريخية بأثر رجعي. |
| V10-F06 Audit Trail | IMPLEMENTED & TESTED | تسجيل create/update/delete/restore/status/imports/voucher/backup مع company/user/action/entity/old/new، استبعاد الأسرار، صفحة «سجل النشاطات» بفلاتر، منع تعديل/حذف السجلات للمستخدمين العاديين، عزل الشركات. |
| V10-F07 Backup | IMPLEMENTED & TESTED للتصدير والحماية — MANUAL VERIFICATION REQUIRED للـ MySQL dump على الخادم | نسخ مجدول + يدوي، manifests بتاريخ/حجم/حالة/sha256، retention، تخزين خارج public، دعم أمر نسخ خارجي عبر `BACKUP_REMOTE_CMD`، تصدير شركة لا يحتوي شركات أخرى. لا يوجد زر restore ويب؛ الاستعادة موثقة فقط. |
| V10-F08 AI Assistant | IMPLEMENTED & TESTED | بقي المساعد محلياً. أضيفت intents: الوحدات المؤجرة، غير النشطة، العقارات النشطة، تفاصيل الوحدة، مع استبعاد المحذوفات وعدم عرض المحذوف/المشغول كمتاح. لا AI خارجي ولا إعادة بناء. |

## عناصر تحتاج تحقق يدوي قبل الإنتاج
- تثبيت PWA على Android/iOS ومتصفحات العميل الفعلية.
- تشغيل `php artisan asab:backup` و`asab:backup --company=<id>` على قاعدة MySQL/MariaDB الفعلية وتجربة استعادة على بيئة staging.
- مراجعة UX لتدفق «مراجعة قبل الحفظ» على أهم الشاشات مع المستخدم النهائي.
- بعد `composer install` على الخادم، التأكد من توفر `mysqldump` أو ضبط `MYSQLDUMP_PATH`.
