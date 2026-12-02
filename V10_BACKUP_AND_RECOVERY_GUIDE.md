# V10 Backup & Recovery Guide

## المفاهيم
- **Full backup**: مسؤولية مالك المنصة `super_admin` فقط؛ ملف قاعدة بيانات كامل (mysqldump لـ MySQL/MariaDB، أو نسخ ملف sqlite للتطوير).
- **Company export**: JSON لشركة واحدة فقط، يجمع الجداول التي تحتوي `company_id` وتطابق الشركة، مع استبعاد الجداول في `backup.company_export_excluded`. آمن لتسليمه لشركة لأنه لا يمكن أن يحتوي tenant آخر.
- كل عملية تكتب ملف بيانات + sidecar manifest باسم `*.manifest.json` يحتوي: name/file/kind/company_id/created_at/created_by/status/size/sha256.

## التخزين والأمان
- الافتراضي `storage/app/backups`، ويُنصح بضبط `BACKUP_PATH` إلى مسار خارج `public/`.
- التنزيل من الويب للنسخ الكاملة فقط وبعد تحقق super_admin واسم ملف مطابق `^[A-Za-z0-9\-_]+$` وفحص realpath داخل مسار النسخ.
- لا توجد استعادة من زر ويب. الاستعادة عملية يدوية موثقة على staging أولاً.

## التشغيل اليدوي
```bash
php artisan asab:backup                 # full backup — مالك المنصة
php artisan asab:backup --company=123   # export لشركة واحدة فقط
```
المجدول المسجل: `asab:backup` يومياً 03:00 بدون overlap (مع scheduler cron الموجود في المشروع).

## التحقق من السلامة قبل الاستعادة
```bash
sha256sum /path/to/backups/<file>
cat /path/to/backups/<name>.manifest.json
```
طابق `sha256` في manifest مع ناتج الملف. إن اختلفا فالملف غير موثوق.

## استعادة Full MySQL/MariaDB (staging أولاً)
1. أوقف الكتابة على التطبيق (maintenance mode):
   ```bash
   php artisan down
   ```
2. أنشئ قاعدة استعادة منفصلة، مثلاً `asab_restore_test`.
3. استعد الملف:
   ```bash
   mysql -h HOST -P PORT -u USER -p asab_restore_test < /path/to/backups/asab-full-YYYY-mm-dd_HHMMSS-xxxxxx.sql
   ```
4. وجّه `.env` لبيئة staging إلى قاعدة الاستعادة واختبر تسجيل الدخول والتقارير الحرجة.
5. بعد نجاح الاختبار فقط، خطط لنافذة استعادة الإنتاج بموافقة المالك، ثم:
   ```bash
   php artisan up
   ```

## استعادة Company export
التصدير JSON مخصص للمراجعة/الاستيراد الانتقائي، وليس زر استعادة تلقائي. أي إعادة إدخال يجب أن تمر عبر validations العادية وبمعاملة، ولا تُستورد أرصدة مالية دون مطابقة مع القيود والفواتير.

## Retention والنسخ الخارجي
- `BACKUP_RETENTION` يحتفظ بأحدث N نسخ full ناجحة ويحذف الأقدم مع manifests.
- `BACKUP_REMOTE_CMD` يمكن أن يحتوي أمر server-side مثل `rclone copy {file} remote:asab-backups`؛ لا يوضع في الكود، بل في `.env` الخادم فقط.
