# V12 Install — مدخل مختصر

المرجع الكامل هو `README_V12_AR.md`، وقائمة الملفات في `V12_CHANGED_FILES.md`.

- Base: `main @ c3ba7231f76047a96652c89644ce2f36a2a4b4db` (`v11`).
- خذ نسخة احتياطية من الملفات وقاعدة البيانات، وراجع التعديلات المحلية قبل فك الحزمة في جذر Laravel.
- لم تتغير dependencies ولا يلزم `composer update`.
- على بيئة اختبار فقط:

```bash
php artisan migrate
php artisan optimize:clear
php artisan view:cache
php artisan asab:generate-alerts
php artisan test tests/Feature/V12SmartAnalyticsTest.php
```

لا تستخدم `migrate:fresh` أو `db:wipe`. لم يتم نشر الحزمة أو دفعها إلى GitHub.

للتراجع: استعد الملفات من النسخة الاحتياطية انتقائياً. وإذا كانت migration الخاصة بـV12 هي الأحدث فقط، يمكن `php artisan migrate:rollback --step=1` بعد نسخة احتياطية؛ تحذف هذه العملية بيانات التنبيهات وحالات قراءتها، فلا تنفذها عند وجود migrations لاحقة.

النتائج الفعلية والقيود في `TEST_REPORT.md`، والاختبار اليدوي في `V12_LOCAL_TEST_CHECKLIST_AR.md`.
