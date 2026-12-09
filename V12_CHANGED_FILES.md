# V12 Changed / New Files

الأساس: `c3ba7231f76047a96652c89644ce2f36a2a4b4db` (`main`, `v11`).  
لا توجد ملفات مطلوب حذفها من المشروع عند التركيب.

## ملفات PHP والمسارات والقاعدة

| الحالة | المسار | السبب |
|---|---|---|
| معدل | `app/Http/Controllers/FinanceController.php` | فلاتر اتجاه/تصنيف/عقار/وحدة واستبعاد التحويلات مع PropertyAccess |
| معدل | `app/Http/Controllers/InvoiceController.php` | فلاتر الحالات والاستحقاق والعقار/الوحدة، واستبعاد void من `collectable` |
| معدل | `app/Http/Controllers/LeaseController.php` | أدلة العقود الحالية والقريبة والمنتهية والمستقبلية والملغاة والتجديدات |
| معدل | `app/Http/Controllers/MaintenanceController.php` | أدلة المفتوح/المتأخر/المكتمل والأولوية العاجلة والعقار/الوحدة والفترة |
| معدل | `app/Http/Controllers/ModuleController.php` | أدلة جهات الاتصال والمشاريع والعقارات، و`unit_scope`، مع إبقاء `f[status]` |
| معدل | `app/Http/Controllers/ReservationController.php` | فلاتر الحالة والفترة والعقار/الوحدة وتطبيق نطاق العقارات |
| معدل | `app/Http/Controllers/SettingsController.php` | اسم التطبيق وعتبات V12 مع fallback متوافق مع طلبات V11 |
| معدل | `app/Http/Controllers/UtilityMeterController.php` | فلتر `unit_id` لأدلة العدادات |
| جديد | `app/Http/Controllers/AnalyticsController.php` | صفحات الإحصائيات والتحليل والرقابة والتحصيلات read-only |
| جديد | `app/Http/Controllers/NotificationCenterController.php` | قائمة التنبيهات والقراءة/الأرشفة والتوليد والعزل |
| جديد | `app/Http/Controllers/PwaController.php` | Manifest ديناميكي حسب الشركة المخولة |
| جديد | `app/Console/Commands/GenerateOperationalAlerts.php` | أمر `asab:generate-alerts` |
| جديد | `app/Models/OperationalAlert.php` | نموذج التنبيه وعلاقاته ورابط الدليل |
| جديد | `app/Models/OperationalAlertState.php` | حالة القراءة والأرشفة لكل مستخدم |
| جديد | `app/Services/Analytics/AnalyticsContext.php` | مركز عزل الشركة والعقار والفترة واستعلامات النطاق |
| جديد | `app/Services/Analytics/SmartAnalyticsService.php` | المؤشرات والأدلة والملخص المالي والاستهلاك |
| جديد | `app/Services/Analytics/SmartInsightService.php` | قواعد التحليل deterministic القابلة للتفسير |
| جديد | `app/Services/OperationalAlertGenerator.php` | توليد idempotent والحل التلقائي للتنبيهات |
| جديد | `database/migrations/2026_12_08_000015_v12_operational_alerts.php` | جدولا التنبيهات وحالات المستخدم بصورة إضافية |
| معدل | `routes/web.php` | مسارات التحليلات والتنبيهات وManifest مع Role middleware |
| معدل | `routes/console.php` | جدولة توليد التنبيهات كل ساعة |

## الواجهات والأصول

| الحالة | المسار | السبب |
|---|---|---|
| جديد | `resources/views/analytics/_filters.blade.php` | فلاتر الفترة والعقار والوحدة وإزالتها |
| جديد | `resources/views/analytics/_tabs.blade.php` | التنقل بين أقسام V12 |
| جديد | `resources/views/analytics/index.blade.php` | الإحصائيات الشاملة والبطاقات |
| جديد | `resources/views/analytics/insights.blade.php` | نتائج التحليل والثقة والأدلة ونقص البيانات |
| جديد | `resources/views/analytics/finance.blade.php` | الرقابة المالية والمقارنات والتصنيفات |
| جديد | `resources/views/analytics/collections.blade.php` | سجل الدفعات read-only |
| جديد | `resources/views/notifications/index.blade.php` | مركز التنبيهات وإجراءات المستخدم |
| معدل | `resources/views/invoices/index.blade.php` | نموذج فلاتر الفواتير |
| معدل | `resources/views/leases/index.blade.php` | نموذج أدلة العقود والتجديدات |
| معدل | `resources/views/maintenance/index.blade.php` | نموذج فلاتر الصيانة |
| معدل | `resources/views/reservations/index.blade.php` | عرض الفلاتر المحفوظة |
| معدل | `resources/views/finance/index.blade.php` | فلاتر الحركات وإرشاد الحساب الفارغ |
| معدل | `resources/views/settings/index.blade.php` | اسم التطبيق وإعدادات عتبات التحليل |
| معدل | `resources/views/layouts/app.blade.php` | تنقل V12 والجرس واسم الشركة وManifest وCSS |
| معدل | `resources/views/components/ops-icon.blade.php` | أيقونة الجرس |
| جديد | `public/assets/css/asab-v12.css` | تنسيقات RTL وResponsive للوحات V12 والوضعان |
| معدل | `public/sw.js` | رفع cache version وإضافة CSS الثابت فقط |

## الاختبارات

| الحالة | المسار | السبب |
|---|---|---|
| جديد | `tests/Feature/V12SmartAnalyticsTest.php` | 9 اختبارات و50 assertions للعزل والمحاسبة والأدلة والتنبيهات وPWA |
| معدل | `tests/Feature/V10PwaTest.php` | تحديث cache version ونص التنزيل المتوقعين عمداً لـV12 |

## الوثائق والحالة

| الحالة | المسار | الغرض |
|---|---|---|
| معدل | `ASAB_SOFT_PROJECT_STATE.md` | إضافة حالة V12 مع الاحتفاظ بالسجل السابق |
| جديد | `README_V12_AR.md` | التركيب والتشغيل والقيود والتراجع |
| جديد | `README_INSTALL.md` | مدخل تركيب مختصر وفق سياسة التسليم |
| جديد | `CHANGELOG.md` | ملخص تغييرات الإصدار |
| جديد | `V12_REQUIREMENTS_STATUS.md` | حالة كل مجموعة متطلبات وما لم يكتمل |
| جديد | `V12_CHANGED_FILES.md` | هذه القائمة |
| جديد | `V12_LOCAL_TEST_CHECKLIST_AR.md` | الاختبار اليدوي المحلي |
| جديد | `TEST_REPORT.md` | الأوامر والنتائج الفعلية والقيود |

## ملفات غير مضمنة عمداً

لا تتضمن الحزمة `.env` أو `vendor` أو `node_modules` أو `storage` أو قواعد البيانات أو ملفات cache أو أدوات الاختبار المؤقتة أو بيانات حقيقية. لم تتغير dependencies أو lockfiles.
