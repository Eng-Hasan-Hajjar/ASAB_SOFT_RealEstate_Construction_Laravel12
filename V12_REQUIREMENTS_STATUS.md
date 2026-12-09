# V12 Requirements Status

الأساس: `main @ c3ba7231f76047a96652c89644ce2f36a2a4b4db` — التقييم يخص الكود الموجود في الحزمة، وليس جاهزية Production.

## ملخص المصفوفة

| المعرّف | الحالة | المنفذ فعلياً | الجزئي / المؤجل صراحةً |
|---|---|---|---|
| V12-STAT | جزئي | لوحة موحدة؛ فترة/عقار/وحدة؛ مجموعات عقارات ووحدات وعقود وتحصيل وصيانة وعدادات وحجوزات ومقاولات؛ بطاقات مرتبطة بأدلة؛ `occupancy()` للوحدات؛ روابط الفلاتر الحقيقية | لا يوجد فلتر مدينة مستقل أو snapshots تاريخية للحالات، ولا مجموعة اشتراكات تحليلية جديدة لمالك المنصة. بعض مؤشرات الملخص المالي تفتح الرقابة المالية بدلاً من قائمة واحدة لأنها تجمع طرفي التدفق |
| V12-ALERT | جزئي | فواتير متأخرة، عقود قريبة/منتهية، صيانة عاجلة/متأخرة، زيادة مصروف، تفاوت استهلاك؛ severity؛ قراءة/أرشفة لكل مستخدم؛ deduplication؛ automatic resolution؛ أمر مجدول؛ عزل الشركة والعقار والدور | لم تُضف تنبيهات الرصيد السالب/التسويات أو انتهاء اشتراكات مالك المنصة. لا WhatsApp/SMS/Email خارجي، وهو قرار مقصود |
| V12-INTEL | جزئي | قواعد deterministic للوحدات غير النشطة، المتأخرات، انخفاض المقبوضات، زيادة المصروف، وتفاوت الاستهلاك؛ النتيجة والأرقام والمقارنة والثقة والإجراء والدليل؛ رسالة نقص البيانات المطلوبة | لم تُضف كل القواعد الاختيارية مثل تكرار الأعطال وتمدد الشغور وجميع فرص خفض المصروف. لا AI خارجي ولا إجراء آلي |
| V12-UTIL | جزئي | تجميع الاستهلاك من القراءات المحسوبة؛ كهرباء/ماء؛ تكلفة تقديرية منفصلة؛ تحليل أربعة أشهر كاملة؛ استبعاد incomplete/reset من استنتاج الشذوذ | لا يوجد مخطط اتجاه يومي/شهري جديد داخل لوحة V12. تفاصيل العداد الحالية هي مرجع فحص القراءة التأسيسية والتصفير والاستبدال. التقدير يستخدم التعرفة الحالية للعداد كما هو موضح في التعريف |
| V12-FIN | جزئي | وارد/صادر/صافي من القيود المرحلة؛ استبعاد `transfer_group`؛ تصنيفات وتدفق حسب العقار؛ فترة سابقة متساوية؛ سجل دفعات read-only؛ تحذير دفعات بلا قيد؛ رصيد كل فاتورة مستقلاً | لا ميزانيات أو سقوف إنفاق جديدة، ولا تفعيل رصيد دائن أو multi-currency أو ضرائب جديدة. لا نظام قبض بديل ولا ترحيل تلقائي للمستورد |
| V12-BRAND | جزئي | اسم تطبيق لكل شركة؛ اسم الصفحة وزر التنزيل؛ Manifest ديناميكي مخول؛ منع cache للبيانات الديناميكية؛ إبقاء SW للأصول الثابتة | شعار الشركة المخصص غير مضاف إلى Manifest. تغيير اسم تطبيق مثبت سابقاً أو استقلال تثبيت عدة شركات ليس مضموناً ولم يُدَّع |
| V12-ADMIN | منفذ ضمن نطاق التكامل | إبقاء أدوار V11 وPropertyAccess والاشتراكات والدعم؛ حماية التحليلات المالية على Route وService؛ منع تغيير الشركة من query string؛ حماية التنبيهات والعقارات | لم تُستبدل إدارة مالك المنصة ولم تُضف صلاحيات مالية جديدة. توسعات الاشتراكات التحليلية/التنبيهية موثقة أعلاه كغير منفذة |
| V12-UX | منفذ | فلاتر الحالات التشغيلية وروابط الأدلة؛ الإبقاء على روابط عرض/تعديل الوحدة الموجودة؛ فلاتر إضافية للقوائم؛ إرشاد تعريف حساب مالي عند الفراغ حسب الصلاحية | لا تفعيل جماعي للوحدات ولا تغيير تلقائي للحالات |
| V12-QA | جزئي | PHP lint فعلي؛ Blade cache؛ Routes؛ SQLite migrations عبر الاختبارات؛ V12 واختبارات توافق؛ فحص SW وwhitespace؛ نتائج موثقة | خطآن في Full Suite بسبب غياب Sodium في بيئة PHP المعزولة. لا MySQL/MariaDB runtime ولا اختبار بصري شامل بالمتصفح؛ يلزم الاختبار المحلي قبل النشر |

## الملفات الأساسية لكل مجموعة

### STAT / INTEL / UTIL / FIN

- `app/Services/Analytics/AnalyticsContext.php`
- `app/Services/Analytics/SmartAnalyticsService.php`
- `app/Services/Analytics/SmartInsightService.php`
- `app/Http/Controllers/AnalyticsController.php`
- `resources/views/analytics/*`
- تعديلات controllers وviews الخاصة بالفواتير والعقود والصيانة والحجوزات والعدادات والحركات و`ModuleController`.

### ALERT

- `database/migrations/2026_12_08_000015_v12_operational_alerts.php`
- `app/Models/OperationalAlert.php`
- `app/Models/OperationalAlertState.php`
- `app/Services/OperationalAlertGenerator.php`
- `app/Http/Controllers/NotificationCenterController.php`
- `app/Console/Commands/GenerateOperationalAlerts.php`
- `resources/views/notifications/index.blade.php`
- `routes/console.php`, `routes/web.php`

### BRAND / UX / QA

- `app/Http/Controllers/PwaController.php`
- `app/Http/Controllers/SettingsController.php`
- `resources/views/settings/index.blade.php`
- `resources/views/layouts/app.blade.php`
- `public/assets/css/asab-v12.css`
- `public/sw.js`
- `tests/Feature/V12SmartAnalyticsTest.php`
- `tests/Feature/V10PwaTest.php`

## قرارات لم تُفعّل تلقائياً

- لا AI أو بحث خارجي ولا API مدفوع.
- لا دفع أو إلغاء عقد أو ترحيل قيد أو تعديل وحدة بناءً على توصية.
- لا WhatsApp/SMS.
- لا رصيد دائن أو عملات محاسبية متعددة أو سياسة ضريبية جديدة.
- لا تغيير لبيانات Production أو `.env` أو مفاتيح التشفير.
