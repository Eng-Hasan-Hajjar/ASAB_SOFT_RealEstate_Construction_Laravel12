# CHANGELOG — Responsive & Visual Recovery V2

التاريخ: 2026-12-03  
النطاق: الصفحة الرئيسية العامة `/` فقط  
الأساس: `d0b14efef4bd933e22918fada942e31e108ee5b4` — `v10`

## Added

- أصول الشعار الرسمية من حزمة هوية ASAB SOFT المرفقة:
  - `asab-soft-logo-full-light.svg`
  - `asab-soft-logo-full-dark.svg`
  - `asab-soft-icon.svg`
- خطا IBM Plex Sans Arabic وManrope للصفحة الرئيسية، مع إبقاء خطوط الصفحات العامة الأخرى كما كانت.
- Design Tokens محلية للألوان والحواف والظلال والحركة ضمن `.home2027`.
- حالة Three.js قابلة للتحقق: `loading` / `ready` / `static` / `fallback`.
- اختبار Feature جديد يغطي بنية الصفحة، أسماء الفلاتر، الوصولية، الحالة الممتلئة، وEnglish LTR.
- وثائق التثبيت والتدقيق والاختبارات وحالة المشروع ولقطات Before/After.

## Changed — Layout & RTL

- إعادة تنظيم Hero إلى Copy وVisual وSearch وStats دون ارتفاع شاشة قسري.
- احتواء مدينة Three.js داخل Visual محدد الارتفاع بدل خلفية مطلقة ممتدة.
- تصحيح Selectors التي لم تكن تطابق Blade للفئات والعقارات والمدن وBento وProof وFAQ.
- استخدام `minmax(0, 1fr)` و`min-width: 0` وCSS Logical Properties لمنع Intrinsic Overflow.
- إعادة بناء شبكات الهاتف والتابلت والديسكتوب، بما فيها Bento وWorkflow وDashboard preview.
- تحويل Workflow إلى Timeline عمودي عند `760px` فما دون.
- تقليل الفراغات والارتفاعات غير المبررة وإزالة الأعمدة اليمنى الضيقة الناتجة عن القواعد غير المطابقة.
- ضبط العناوين العربية دون Negative Letter Spacing، وتحسين Line Height وText Wrapping.
- تحسين Header وFooter والقائمة المتنقلة للصفحة الرئيسية دون فرض شعارها الجديد على بقية الصفحات.
- منع تكرار `id="contact"`؛ أصبح مرتبطًا بقسم CTA فقط.

## Changed — Search & Content

- الحفاظ على Form الحقيقي ومسار `public.catalogue` وجميع أسماء Parameters.
- إبقاء البحث الأساسي والفلاتر المتقدمة وخيارات `intent` دون تغيير منطق الخادم.
- نقل زر البحث قبل الفلاتر المتقدمة في DOM لمنع دفعه إلى صف مستقل على الديسكتوب.
- تحويل أزرار `intent` إلى `role="group"` مع `aria-pressed` بدل دلالة Tablist غير المناسبة.
- عرض Metrics من الخادم مباشرة؛ العدادات المتحركة أصبحت Enhancement وليست شرطًا لظهور القيم.
- الإبقاء على Empty States الحقيقية، وعدم إضافة عقارات وهمية إلى التطبيق.
- رسائل WhatsApp التوضيحية موجودة في Blade حتى قبل JavaScript، مع إيضاح أنها محاكاة مستقبلية وليست ربطًا فعليًا.
- Dashboard preview أصبح رسمًا توضيحيًا بلا Metrics أو بيانات عملاء، وليس نسخة من لوحة التحكم.

## Changed — Accessibility & Interaction

- فتح وإغلاق القائمة مع تحديث `aria-expanded` و`aria-label`.
- دعم Escape مع إعادة Focus إلى زر القائمة، والنقر خارجها، والإغلاق عند اختيار رابط أو الانتقال إلى Desktop.
- إضافة Label مرتبط بحقل AI demo و`role="log"` و`aria-live` لسجل الرسائل.
- ربط أزرار Workflow بالوصف عبر `aria-controls` وتحديث `aria-pressed`.
- رفع مناطق اللمس المستهدفة في الصفحة الرئيسية إلى 44px على الأقل في الفحص النهائي.
- ظهور `:focus-visible` بوضوح، وإزالة الروابط العامة ذات المعرفات المكررة.
- عدم إخفاء المحتوى افتراضيًا عند غياب JavaScript أو فشل Observers.

## Changed — Motion & Three.js

- احترام `prefers-reduced-motion` في Reveal وWhatsApp وThree.js والحركات الانتقالية.
- إدارة مؤقتات WhatsApp وإيقافها خارج الشاشة وعند إخفاء التبويب.
- استخدام `ResizeObserver` على حاوية المشهد بدل الاعتماد على عرض النافذة وحده.
- ضبط Camera حسب Aspect Ratio وتحسين الإضاءة والخامات والـExposure.
- تحديد DPR بسقف `1.35` للحاويات الصغيرة و`1.75` لغيرها.
- تعطيل Shadows للحاويات الصغيرة.
- حلقة RAF واحدة مع `cancelAnimationFrame` ومنع تعدد الحلقات.
- إيقاف الرسم خارج الشاشة وعند `document.hidden` و`pagehide` و`webglcontextlost`.
- إظهار CSS fallback عند غياب WebGL، وإظهار Frame ثابت عند Reduced Motion.
- لم تُضف GSAP أو أي مكتبة جديدة؛ Three.js المحلي الموجود هو المستخدم.

## Verified

- 13 عرضًا للصفحة الرئيسية، من 320 إلى 2560px: لا Horizontal Overflow ولا قص نصي مرصود.
- فحص الحالة الممتلئة والفارغة، والبحث الفعلي، والقائمة، وWorkflow، وAI demo، وFAQ، وEnglish LTR.
- نجاح Reduced Motion وNo JavaScript وForced WebGL Fallback والنصوص الطويلة وResize دون Reload.
- نجاح Three.js فعليًا في جلسة ANGLE/SwiftShader مخصصة: `ready=true` وCanvas ظاهر.
- نجاح الاختبارات المستهدفة: `12 tests, 71 assertions`.
- لا أخطاء Console ولا Request Failures في تدقيق الصفحة الرئيسية النهائي.

## Preserved / Not Changed

- لم تتغير Migrations أو قاعدة البيانات أو Controllers أو Routes.
- لم تتغير الصلاحيات أو المصادقة أو Multi-Tenancy أو Public Gating.
- لم تتغير لوحة التحكم أو منطق العقود والفواتير والعقارات والوحدات.
- لم يُنفذ Push أو Merge أو Deployment أو نشر DNS/SSL.

## Known Pre-existing Issues — Out of Scope

1. المجموعة الكاملة تسجل فشلين قديمين في `PlatformSecurityTest` و`V10BackupTest` بسبب `Undefined variable $entries` في `resources/views/platform/index.blade.php`. لم تُعدّل ملفات Platform.
2. صفحة تفاصيل العقار ترث تجاوزًا أفقيًا من Honeypot مخفي بقاعدة `.hp-field { left:-9999px }` في `marketplace.css`. الملفان الخاصان بذلك لم يتغيرا في هذه الحزمة، ولم يُخفَ التجاوز بحل عام.

التفاصيل والأدلة في `TEST_REPORT.md` و`RESPONSIVE_AUDIT.md`.
