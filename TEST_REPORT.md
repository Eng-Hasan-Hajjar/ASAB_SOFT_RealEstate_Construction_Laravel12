# TEST REPORT — ASAB SOFT Real Estate Homepage V2

التاريخ: 2026-12-03  
الأساس: `d0b14efef4bd933e22918fada942e31e108ee5b4`  
النطاق: الصفحة الرئيسية العامة `/`، مع اختبار ترابط البحث والكتالوج وعدم كسر رابط تفاصيل العقار.

## 1. بيئة التنفيذ وحدودها

- Laravel 12.72.0، PHP 8.4.15، PHPUnit 11.5.57.
- Chromium / Chrome for Testing عبر تشغيل متصفح فعلي آلي.
- العروض المختبرة هي Browser Viewports حقيقية داخل Chromium، وليست أجهزة مادية أو اختبار Safari/Firefox مستقلًا.
- SQLite مؤقتة محلية للاختبارات والمتصفح؛ لم تُستخدم بيانات إنتاج.
- الحالة الممتلئة استخدمت شركة وثلاثة عقارات وثلاث وحدات موسومة «اختبار محلي». الأسعار الظاهرة في اللقطات اختبارية وليست أسعارًا معتمدة.
- لم تدخل قاعدة SQLite أو أي بيانات اختبار في الحزمة.
- الصور الثلاث المشار إليها في البرومبت لم تكن موجودة ضمن الملفات المتاحة؛ تم إنتاج Before/After من البيئة الحية بدل الادعاء بفحص صور غير واصلة.

## 2. فحوص الكود والـBlade

| الفحص | النتيجة |
|---|---|
| JavaScript syntax للملفات `homepage.js` و`homepage-city.js` و`marketplace.js` | ناجح |
| `php artisan view:cache` | ناجح؛ تم Compiling لقوالب Blade |
| `git diff --check` | ناجح |
| الروابط ذات `href="#"` غير المقصودة | لا يوجد |
| الأهداف الداخلية المفقودة | لا يوجد |
| المعرفات المكررة | لا يوجد |
| الحقول المرئية دون Label أو تسمية ARIA | لا يوجد |
| مناطق اللمس الأصغر من 44px في الفحص النهائي | لا يوجد عند 390 و768 و1440px |

## 3. PHPUnit

### الاختبارات المستهدفة

الأمر:

```bash
php vendor/bin/phpunit \
  tests/Feature/PublicHomepageRedesignTest.php \
  tests/Feature/PublicHomepageResponsiveRecoveryTest.php \
  tests/Feature/PublicMarketplaceTest.php
```

النتيجة النهائية:

```text
OK (12 tests, 71 assertions)
```

تشمل التغطية:

- الحفاظ على أسماء الفلاتر ومسار البحث.
- بنية Body والشعار و`role="group"` و`aria-pressed`.
- AI Label وLive Log وعدم تكرار `contact`.
- Metrics ورسائل WhatsApp المعروضة من الخادم.
- ظهور عقار منشور مؤهل في الحالة الممتلئة.
- English LTR والـAction الحقيقي ووصف Dashboard التوضيحي.
- اختبارات Marketplace السابقة ذات الصلة.

### المجموعة الكاملة

```text
Tests: 111, Assertions: 708, Failures: 2.
```

الفشلان:

1. `Tests\Feature\PlatformSecurityTest::test_only_platform_owner_can_open_platform`
2. `Tests\Feature\V10BackupTest::test_backup_routes_are_platform_owner_only`

السبب الظاهر في كليهما:

```text
Undefined variable $entries
View: resources/views/platform/index.blade.php
```

هذان الفشلان ظهرا في Baseline قبل تعديلات الصفحة الرئيسية، وبقيا بعدها. لم تُعدّل Controllers أو Platform Views أو الصلاحيات لأنها خارج النطاق. لذلك لا تُقدّم هذه الحزمة باعتبار Full Suite ناجحة بالكامل.

## 4. التجاوب والحالة الممتلئة

نُفذ تدقيق آلي متتابع على العروض:

```text
320, 360, 375, 390, 414, 430, 480, 768, 1024, 1280, 1440, 1920, 2560
```

معيار النجاح:

```js
document.documentElement.scrollWidth <= document.documentElement.clientWidth + 1
```

النتيجة النهائية للحالة الممتلئة:

| Viewport | Scroll Width | Overflow | Offenders | Clipped Text |
|---:|---:|---|---:|---:|
| 320 | 320 | لا يوجد | 0 | 0 |
| 360 | 360 | لا يوجد | 0 | 0 |
| 375 | 375 | لا يوجد | 0 | 0 |
| 390 | 390 | لا يوجد | 0 | 0 |
| 414 | 414 | لا يوجد | 0 | 0 |
| 430 | 430 | لا يوجد | 0 | 0 |
| 480 | 480 | لا يوجد | 0 | 0 |
| 768 | 768 | لا يوجد | 0 | 0 |
| 1024 | 1024 | لا يوجد | 0 | 0 |
| 1280 | 1280 | لا يوجد | 0 | 0 |
| 1440 | 1440 | لا يوجد | 0 | 0 |
| 1920 | 1920 | لا يوجد | 0 | 0 |
| 2560 | 2560 | لا يوجد | 0 | 0 |

كما اجتازت الحالة الفارغة التدقيق السابق على العروض نفسها. تفاصيل القياسات موجودة في ملفات JSON داخل `verification/`.

## 5. التفاعلات الفعلية

| المسار أو التفاعل | النتيجة |
|---|---|
| فتح القائمة على 390px وظهور الروابط وتحديث `aria-expanded` | ناجح |
| Escape وإغلاق القائمة وإعادة Focus إلى الزر | ناجح |
| النقر خارج القائمة | ناجح |
| Intent Sale وRent وتحديث القيمة المخفية وARIA | ناجح |
| فتح Advanced Filters | ناجح |
| إرسال بحث GET فعلي إلى `/properties` | ناجح |
| انتقال `q,country,city,type,intent,min,max,rooms` بالقيم المدخلة | ناجح |
| ظهور نتيجة الاختبار المطابقة في الكتالوج | ناجح |
| عدم وجود Overflow في الكتالوج عند العرض المختبر | ناجح |
| Workflow وتحديث الوصف و`aria-pressed` | ناجح |
| AI demo المحلي وإضافة رسالتي السؤال والجواب | ناجح |
| FAQ عبر `details/summary` | ناجح |
| English `dir="ltr"` وعدم وجود Overflow | ناجح |
| Resize من 1440 إلى390 دون Reload | ناجح |
| النصوص العربية الطويلة والالتفاف | ناجح |
| Reduced Motion وظهور المحتوى دون Entrance Animation | ناجح |
| JavaScript Disabled وظهور H1 ورسائل WhatsApp الأربع وسلامة العرض | ناجح |
| Forced WebGL Failure وإظهار fallback وإخفاء Canvas | ناجح |
| فتح صفحة العقار وظهور كود الوحدة الاختباري | ناجح |
| Console Page Errors في الجولة النهائية | 0 |
| Failed Requests في الجولة النهائية | 0 |

لم يرسل AI demo أي Network Request؛ إجاباته محلية وتوضيحية ولا يمثل اتصالًا بخدمة خارجية.

## 6. إعادة التدفق عند 200%

تم اختبار المكافئ الهندسي لتكبير نافذة 1280px إلى 200%، أي Reflow عند عرض `640 CSS px`:

```text
clientWidth=640
scrollWidth=640
pass=true
```

لم يُعتمد `document.body.style.zoom=2` كدليل على Browser Zoom، لأن CSS Zoom لا يحدّث Media Queries بالطريقة نفسها. النتيجة الموثقة هنا هي **اختبار Reflow مكافئ**، وليس ادعاء تشغيل Zoom من واجهة متصفح مادية.

## 7. Three.js / WebGL

### الجلسة الافتراضية

- `state=fallback` و`ready=false`.
- Canvas مخفي وCSS fallback ظاهر.
- الفحص المباشر أثبت أن `webgl2=false` و`webgl=false` في تلك الجلسة.
- لا توجد أخطاء Console أو طلبات فاشلة؛ لم يُسجل ذلك كنجاح WebGL.

### جلسة ANGLE / SwiftShader المخصصة

باستخدام Backend برمجي صريح لاختبار التصيير:

- `state=ready` و`ready=true`.
- Canvas ظاهر بمقاس Buffer مسجل `567×410`.
- CSS fallback مخفي.
- لا يوجد Horizontal Overflow.
- أخطاء JavaScript: 0؛ Failed Requests: 0.
- تمت مراجعة لقطة Hero الفعلية والتأكد من ظهور المدينة والمباني والإضاءة، وليس Canvas أسود فارغًا.

كما نجح اختبار فرض فشل WebGL للتأكد من أن الواجهة لا تعتمد على توفر GPU.

## 8. قياسات محلية مساندة

في آخر تدقيق محلي:

- Resource entries: `21`.
- مجموع `transferSize` المسجل للموارد: `811178` bytes.
- آخر Navigation Load محلي مسجل: نحو `405.7ms`.

هذه أرقام بيئة محلية لقطة واحدة، وليست Benchmark للإنتاج أو قياس FPS أو وعدًا بأداء الشبكة الحقيقية. التحسينات الدائمة تشمل DPR Cap، إيقاف RAF خارج الشاشة، وتعطيل Shadows للحاويات الصغيرة.

## 9. ملاحظة خارج النطاق — صفحة تفاصيل العقار

صفحة التفاصيل ترجع HTTP 200 وتعرض العقار وكود الوحدة الاختباري، لكن فحصها الأفقي عند 390px سجل:

```text
clientWidth=390
scrollWidth=10389
```

العنصر المسبب المرصود:

```text
input.hp-field[name="website"]
```

والقاعدة الأساسية الموجودة قبل هذه المهمة:

```css
.hp-field { position:absolute!important; left:-9999px; }
```

ملفا `resources/views/public/property.blade.php` و`public/assets/css/marketplace.css` لم يتغيرا. لم يُستخدم `overflow-x:hidden` لإخفاء المشكلة، ولم تُوسّع الحزمة إلى صفحة التفاصيل. يلزم إصلاح مستقل بموافقة ونطاق مستقلين.

## 10. الأدلة المرفقة

- لقطات Before وAfter مختارة للهاتف والتابلت والديسكتوب.
- `verification/before/audit.json`.
- `verification/after-empty/audit.json` للحالة الفارغة.
- `verification/after-filled/audit.json` للتدقيق النهائي الممتلئ.
- `verification/after-filled/interactions.json`.
- `verification/after-filled/integrity.json`.
- نتائج WebGL ولقطة التصيير الفعلي.

جميع النتائج أعلاه مما نُفذ فعليًا؛ لم يُنفذ نشر أو Push أو Merge، ولم يُختبر جهاز مادي أو متصفح غير Chromium.
