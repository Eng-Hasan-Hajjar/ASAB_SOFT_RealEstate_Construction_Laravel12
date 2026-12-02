# V10.0 Installation Guide — ASAB SOFT Real Estate

> هدّام؟ لا. التحديث نسخ ملفات فوق المشروع الحالي + migration إضافية آمنة. لا ترفع إلى الإنتاج قبل نسخة احتياطية وموافقة المالك.

## المتطلبات
- نفس بيئة المشروع الحالية: Laravel 12 / PHP 8.2+ (تم الاختبار على PHP 8.4.15).
- صلاحيات كتابة على `storage/` و`bootstrap/cache/`.
- Composer لتثبيت اعتماد mPDF الجديد.
- على الإنتاج: `mysqldump` إن رغبت بالنسخ الكامل الآلي، أو استخدم تصدير الشركة JSON.

## خطوات التثبيت على بيئة staging أولاً
1. خذ نسخة احتياطية كاملة من الكود وقاعدة البيانات قبل أي شيء.
2. انسخ محتويات الحزمة إلى جذر المشروع مع الحفاظ على المسارات.
3. ثبّت الاعتمادات:
   ```bash
   composer install --no-dev --optimize-autoloader
   ```
4. نفّذ migration الإضافية فقط:
   ```bash
   php artisan migrate --force
   ```
   Migration V10 تضيف أعمدة nullable/JSON فقط مع `Schema::hasColumn` guards؛ لا تحذف جداول أو بيانات.
5. أعد بناء الكاش:
   ```bash
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```
6. راجع إعدادات النسخ في `.env` دون مشاركة القيم:
   ```env
   BACKUP_PATH=/absolute/path/outside/public/backups
   BACKUP_RETENTION=14
   BACKUP_REMOTE_CMD=
   MYSQLDUMP_PATH=mysqldump
   ```
7. فعّل scheduler الموجود أصلاً (cron) ليشغل:
   ```bash
   * * * * * cd /path/to/project && php artisan schedule:run >> /dev/null 2>&1
   ```
   V10 يسجل `asab:backup` يومياً 03:00 عبر `routes/console.php`.
8. تحقق يدوياً: تسجيل دخول، فتح سلة المحذوفات، سجل النشاطات، طباعة سند قبض HTML/PDF، تقرير عداد، أمر `php artisan realestate:audit-status` dry-run.

## Rollback
- أعد نسخة الكود الاحتياطية، ثم:
  ```bash
  php artisan migrate:rollback --path=database/migrations/2026_12_01_000011_v10_data_protection_and_documents.php
  ```
- `composer install` من `composer.lock` السابق إن لزم.
- لا تحذف سجلات `activity_logs` أو بيانات soft-deleted إلا بقرار موثق.
