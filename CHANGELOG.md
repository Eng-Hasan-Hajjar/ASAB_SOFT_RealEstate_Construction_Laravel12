# Changelog — ASAB SOFT Real Estate V12

## V12.0 — 2026-12-08

### Added

- لوحة إحصائيات شاملة بفلاتر الفترة والعقار والوحدة وبطاقات أدلة تشغيلية ومالية.
- تحليل deterministic داخلي للوحدات غير النشطة والمتأخرات والتحصيل والمصروفات وشذوذ الاستهلاك.
- مركز تنبيهات داخلي مع جدولين جديدين، deduplication، حل تلقائي، وقراءة/أرشفة لكل مستخدم.
- أمر `asab:generate-alerts` وجدولة كل ساعة دون رسائل خارجية.
- استهلاك الكهرباء والماء وتكلفة تقديرية مستقلة عن الدفتر.
- رقابة مالية وسجل تحصيلات read-only واستبعاد التحويلات الداخلية.
- اسم تطبيق لكل شركة وManifest ديناميكي بخصوصية `private, no-store`.
- تنسيقات V12 responsive وRTL واختبارات أمن/محاسبة مستهدفة.

### Changed

- أضيفت فلاتر أدلة للفواتير والعقود والصيانة والحجوزات والحركات والعدادات و`ModuleController`.
- استخدمت الوحدات `scopeOccupancy()` والفلتر الفعلي `f[status]`، مع `unit_scope` للدليل المطابق.
- حُسب رصيد الفواتير بحد أدنى صفر لكل فاتورة مستقلة، لا على الإجمالي المشترك.
- أضيفت عتبات التنبيهات إلى إعدادات الشركة مع توافق طلبات V11 القديمة.
- تحديث PWA static cache إلى `asab-static-v12.0.0` ونص زر التنزيل.

### Preserved

- `InvoicePaymentPoster`, `QuickReceiptController`, reversal postings، أدوار V11، PropertyAccess، الاشتراكات، والدعم المفوض.
- لا AI خارجي، لا API مدفوع، لا نظام قبض بديل، لا إجراء مالي آلي.

### Verification

- V12: `OK (9 tests, 50 assertions)`.
- توافق مستهدف: `OK (58 tests, 607 assertions)`.
- Full Suite: `198 tests, 1900 assertions, 2 errors` بسبب غياب Sodium في بيئة PHP المعزولة.
- نجح PHP lint لـ38 ملفاً، وBlade compilation، وRoutes، و`git diff --check`، وفحص Service Worker.

راجع `TEST_REPORT.md` و`V12_REQUIREMENTS_STATUS.md` قبل النشر.
