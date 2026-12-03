# ASAB SOFT Real Estate — Responsive & Visual Recovery V2

## الغرض

حزمة تحديث جزئية للصفحة الرئيسية العامة `/` في نظام ASAB SOFT العقاري. تشمل تحسين التصميم المتجاوب، RTL والخط العربي، Header والقائمة المتنقلة، Hero والبحث، البطاقات والشبكات، الحركات، ومشهد Three.js، مع الحفاظ على وظائف البحث والروابط والأقسام السابقة.

هذه الحزمة **Patch فقط** وليست مشروع Laravel كاملًا، ولا تعمل مستقلة دون النسخة الأساسية من المشروع.

## الأساس المعتمد

- المستودع: `Eng-Hasan-Hajjar/ASAB_SOFT_RealEstate_Construction_Laravel12`
- الفرع: `main`
- Commit الأساس: `d0b14efef4bd933e22918fada942e31e108ee5b4`
- وصف الـCommit: `v10`
- وقت الـCommit: `2026-12-03 03:50:40 +0300`
- بيئة التحقق: Laravel 12.72.0 وPHP 8.4.15.

يجب مطابقة هذا الأساس أو مراجعة الفروقات يدويًا إذا كانت نسخة العمل أحدث. لا تطبق الحزمة فوق نسخة مجهولة دون نسخة احتياطية ومراجعة Diff.

## نطاق التعديل

الملفات المعدلة:

```text
public/assets/css/homepage.css
public/assets/js/homepage-city.js
public/assets/js/homepage.js
public/assets/js/marketplace.js
resources/views/public/home.blade.php
resources/views/public/layout.blade.php
```

الملفات الجديدة:

```text
public/assets/images/asab-soft-icon.svg
public/assets/images/asab-soft-logo-full-dark.svg
public/assets/images/asab-soft-logo-full-light.svg
tests/Feature/PublicHomepageResponsiveRecoveryTest.php
```

وتضاف وثائق التسليم ولقطات التحقق داخل الجذر ومجلد `verification/`.

## قبل التثبيت

1. خذ نسخة احتياطية من ملفات المشروع الحالية، وخصوصًا الملفات الستة المعدلة.
2. احتفظ بنسخة احتياطية من قاعدة البيانات وفق سياسة المشروع، رغم أن هذه الحزمة لا تحتاج أي Migration.
3. تأكد من عدم وجود تعديلات محلية غير محفوظة داخل الملفات نفسها.
4. راجع `TEST_REPORT.md`؛ توجد ملاحظتان قديمتان خارج نطاق الصفحة الرئيسية ولم تُصلحا في هذه الحزمة.

## التثبيت

من مكان الحزمة، ومع استبدال المسار بمسار جذر مشروع Laravel الفعلي:

```bash
unzip -o ASAB_SOFT_RealEstate_Responsive_Visual_Recovery_V2.zip -d /path/to/laravel-project
cd /path/to/laravel-project
php artisan optimize:clear
php artisan view:cache
```

لا حاجة إلى:

```text
composer install
npm install
php artisan migrate
php artisan migrate:fresh
```

لا تستخدم أوامر إعادة تهيئة قاعدة البيانات. الحزمة لا تغير Schema أو Migrations أو Seeders أو بيانات الإنتاج.

## التحقق بعد التثبيت

1. افتح `/` بالعربية وتأكد من ظهور Hero والبحث والأقسام كاملة.
2. افتح `/?lang=en` وتحقق من LTR في وضع English المحدود.
3. جرّب القائمة على الهاتف، وEscape، والنقر خارجها.
4. نفّذ بحثًا فعليًا وتحقق من انتقال الفلاتر إلى `/properties`.
5. جرّب Workflow وAI demo وFAQ.
6. اختبر عروض 390 و768 و1024 و1440px، وتحقق من عدم وجود Horizontal Overflow.
7. راجع Console والشبكة، ثم اختبر Three.js على جهاز يدعم WebGL؛ عند غيابه يجب أن يبقى الـfallback المرئي.

الاختبارات المستهدفة المضافة والموجودة ذات الصلة:

```bash
php vendor/bin/phpunit \
  tests/Feature/PublicHomepageRedesignTest.php \
  tests/Feature/PublicHomepageResponsiveRecoveryTest.php \
  tests/Feature/PublicMarketplaceTest.php
```

النتيجة الموثقة في بيئة التنفيذ: `OK (12 tests, 71 assertions)`.

## ما لم يتغير

- أسماء Parameters: `q, country, city, type, intent, min, max, rooms`.
- مسار البحث الحالي و`public.catalogue`.
- Controllers وRoutes ومنطق العقارات والوحدات والعقود والفواتير.
- قاعدة البيانات وMigrations.
- تسجيل الدخول والصلاحيات وMulti-Tenancy.
- المساعد الذكي المحلي الحقيقي؛ عرض الصفحة الرئيسية محلي وتوضيحي فقط.
- لوحة التحكم الفعلية وصفحات الإدارة.
- Public marketplace gating وعدم كشف بيانات الشركات الداخلية.

## التراجع

التراجع يكون باستعادة الملفات الستة من النسخة الاحتياطية، ثم إزالة الملفات الجديدة التي لم تكن موجودة لديك، وتشغيل:

```bash
php artisan optimize:clear
php artisan view:cache
```

لا يوجد سكربت تراجع تلقائي، ولا تنفذ الحزمة أي حذف أو Push أو Merge أو Deployment.

## بيانات ولقطات الاختبار

بعض لقطات `after-filled` تستخدم سجلات SQLite مؤقتة موسومة «اختبار محلي» لاختبار الحالة الممتلئة. هذه السجلات والأسعار ليست بيانات إنتاج أو أسعارًا معتمدة، وقاعدة SQLite غير مرفقة.

الصور الثلاث المذكورة في البرومبت الأصلي لم تكن موجودة ضمن الملفات المتاحة؛ لذلك أُنشئت لقطات Before من الـBaseline الحي، ولقطات After من النسخة المعدلة الفعلية.
