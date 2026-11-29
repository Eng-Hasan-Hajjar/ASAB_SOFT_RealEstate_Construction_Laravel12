# V9-A — عدادات الكهرباء والماء | دليل التثبيت والاختبار محلياً

المشروع: `ASAB_SOFT_RealEstate_Construction_Laravel12` (الفرع `main`، الأساس `c1823f9` — «v8»).
هذا الحزمة تحتوي **فقط الملفات الجديدة والمعدلة** لمهمة V9-A، مع الحفاظ على مساراتها داخل مشروع Laravel.

## 1) ما الذي أُضيف؟

- عدادات كهرباء/ماء لكل وحدة + قراءات شهرية مع منع التكرار والقيم السالبة وانخفاض القراءة (إلا بتصفير/استبدال صريح).
- احتساب الاستهلاك لفترة القياس الفعلية، وتكلفة تقديرية (استهلاك × تعرفة يحددها المستخدم بعملة الشركة) — تقدير للمراجعة وليس فاتورة ولا دفعة.
- ربط المستأجر بالفترة عبر العقود المعتمدة فقط، مع تنبيه عند تبديل المستأجر أو نقص البيانات (لا يُحسب النقص صفراً).
- صفحات عربية RTL: `/meters` (القائمة، إضافة عداد، تسجيل قراءة، استهلاك الوحدة).
- توسيع المساعد المحلي لأسئلة الاستهلاك والتكلفة والقراءات الناقصة (قراءة فقط، دون كسر وظائف V7/V8).

## 2) التثبيت على Windows 10 + XAMPP + Laravel 12

المتطلبات: XAMPP بإصدار **PHP 8.2 أو أحدث**، وComposer.

```bat
:: 1) فك ضغط الحزمة فوق جذر المشروع (تُكتب الملفات في مساراتها الصحيحة)
::    مثال: C:\xampp\htdocs\ASAB_SOFT_RealEstate_Construction_Laravel12

:: 2) داخل جذر المشروع — إن لم تكن الاعتماديات مثبتة سابقاً:
composer install

:: 3) تطبيق الجدولين الجديدين فقط (لا تعديل على الجداول الحالية):
php artisan migrate
```

سيعرض الأمر Migration واحدة جديدة: `2026_11_29_000009_create_utility_meters_and_readings`.

بعدها افتح: `http://localhost/.../meters` من قائمة «العقارات والتأجير ← عدادات الكهرباء والماء»،
وجرب المساعد: «كم استهلاك الكهرباء هذا الشهر؟»، «هل توجد قراءات ناقصة لهذا الشهر؟».

## 3) تشغيل الاختبارات

```bat
php artisan test
```

الاختبارات تعمل على **SQLite في الذاكرة** (حسب `phpunit.xml`) ولا تلمس قاعدة MySQL الحقيقية إطلاقاً.

**النتائج الفعلية المسجلة في بيئة التطوير** (PHP 8.4.15، Laravel 12.72.0، PHPUnit 11.5.57):

- قبل التطوير (خط الأساس v8): `OK (53 tests, 358 assertions)`
- بعد V9-A: `OK (66 tests, 461 assertions)` — جميعها ناجحة، ومنها اختبارات V7/V8 الأصلية دون كسر.

## 4) التراجع عن التعديل (Rollback)

على قاعدتك الحالية الـ Migration الجديدة تسجل كدفعة (batch) مستقلة، لذا:

```bat
:: 1) حذف الجدولين الجديدين فقط:
php artisan migrate:rollback

:: 2) استعادة الملفات المعدلة من Git:
git checkout -- app/Models/Unit.php app/Models/Property.php app/Services/LocalAssistant.php routes/web.php resources/views/layouts/app.blade.php resources/views/assistant/index.blade.php README.md

:: 3) حذف الملفات الجديدة:
rmdir /s /q resources\views\meters
del app\Models\Meter.php app\Models\MeterReading.php
del app\Services\MeterConsumption.php app\Services\AssistantUtilities.php
del app\Http\Controllers\UtilityMeterController.php
del database\migrations\2026_11_29_000009_create_utility_meters_and_readings.php
del tests\Feature\UtilityMetersTest.php tests\Feature\AssistantUtilitiesTest.php
del README_LOCAL_AR.md
```

ملاحظة: `migrate:rollback` على قاعدة **فارغة بالكامل** يحاول التراجع عن كل الـ Migrations وتوجد مشكلة قديمة معروفة في `down` للملف `2026_11_09_000002` (خارج نطاق V9-A ولم تُمسّ الملفات القديمة). على قاعدتك العاملة التراجع يخص V9-A فقط كما هو موضح أعلاه.

## 5) محتويات الحزمة

**جديدة:** الـ Migration أعلاه، `app/Models/{Meter,MeterReading}.php`، `app/Services/{MeterConsumption,AssistantUtilities}.php`، `app/Http/Controllers/UtilityMeterController.php`، `resources/views/meters/*` (4 صفحات)، `tests/Feature/{UtilityMetersTest,AssistantUtilitiesTest}.php`، وهذا الملف.

**معدلة (إضافات صغيرة دون حذف):** `app/Models/Unit.php` و`app/Models/Property.php` (علاقة `meters()`)، `app/Services/LocalAssistant.php` (ربط وحدة الاستهلاك + أمثلة المساعدة)، `routes/web.php` (مسارات `/meters`)، `resources/views/layouts/app.blade.php` (رابط القائمة)، `resources/views/assistant/index.blade.php` (سؤالان جاهزان)، `README.md` (ملخص V9-A وخطتا V9-B وV9-C المقترحتان — غير منفذتين).

## 6) حدود وضوابط مقصودة

- العقود المستوردة المسودة لا تُحسب إقامة ولا تتحول تلقائياً إلى عقود نشطة.
- التكلفة والتعرفة تُعرضان للأدوار المالية فقط (مدير شركة/مدير عمليات/محاسب)؛ الاستهلاك متاح لبقية الأدوار ضمن صلاحيات العقارات.
- استعلامات المساعد للقراءة فقط؛ لا ينفذ أي عملية مالية أو تعديل بيانات.
- لم تُستخدم أي خدمات ذكاء اصطناعي خارجية، ولم تُنفذ أي عملية على السيرفر أو GitHub أو قواعد بيانات العملاء.
