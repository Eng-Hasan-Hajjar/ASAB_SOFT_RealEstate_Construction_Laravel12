# CHANGELOG

## V13 — post-meeting 2026-12-09 (base: `main @ afd96ee758872e32d8fd6929fc0088f28d8429e8`, V12)

Incremental update on top of V12. No V11/V12 feature removed; one additive migration.

### Finance — direct vouchers, commission, deposit
- **New** direct receipt vouchers (commission, refundable deposit, owner collection, service fee, other income; advance payment gated by policy) and disbursement vouchers (maintenance, electricity, water, cleaning, guarding, salaries, wages, materials, services, government services, purchases, office, commission paid, deposit refund, receipt refund, owner payout, other + company-defined categories). `VoucherController`, `VoucherPoster`, `VoucherKinds`, `vouchers/*`, `documents/voucher-direct`.
- One transaction, idempotency key, per-company sequential numbers `RV-…`/`SV-…`, exactly one ledger entry per posted voucher (`ledger_entries.voucher_id`), void by reversing entry, approval threshold (pending vouchers touch no balance), private attachments.
- **New** `FinanceClassification`: ledger categories → revenue / operating expense / deposit liability / owner trust / advance / refund. Used by Finance, Reports, V12 analytics, insights and alerts.
- **Rent without manual invoice**: Quick Receipt can issue due installments from the lease schedule (single `LeaseSchedule::issueInvoice` path, horizon setting) inside the receipt transaction. Default behaviour without the option is unchanged.
- **New** brokerage commissions and security deposits (holder, received/refunded from posted vouchers, documented deduction with second-person approval, settlement). `CommissionDepositController`, `leasing/*`.
- Lease page: three separate balances (rent / commission / deposit), direct vouchers, clause snapshot, Ejar reference, company capacity & owner.

### Workers, guards, maintenance
- **New** `workers` (no login required, E.164 WhatsApp, optional User link), dated `worker_assignments` (primary/backup guard…), `worker_tasks`. `WorkerController`, `workers/*`.
- **New** role `field_worker` + field portal (own properties/tasks/tickets only, can report issues, no finance). `FieldWorkController`, `field/index`.
- Maintenance tickets: reporter source/name/phone, category, executor and responsible worker, schedule, estimated vs actual cost (from vouchers), cost bearer (tenant only with documented reference), attachments, new statuses (under review, assigned, cancelled). Property → unit filtering in every picker (`asab-v13.js`, `modules/form`).
- **New** property / unit operations file with period filters (maintenance, vouchers, costs by nature, common parts, meters estimate kept apart, guards, tasks, leases). `PropertyOperationsController`, `operations/show`.

### Contracts
- **New** versioned internal clause templates (draft → pending legal approval → approved with reviewer/date/source → retired), frozen per-lease clause snapshot, Ejar number/date/status/PDF reference (manual, no API). Internal print states it is not the Ejar unified/registered contract. `ContractTemplateController`, `contracts/*`, `documents/lease`.

### UI / IA
- Sidebar: 4 primary sections + folded groups with remembered state; maintenance under properties; "construction" shown as "المشاريع والأعمال (وحدة اختيارية)"; "الفواتير" → "المستحقات الإيجارية"; "الصناديق" → "الحركات المالية"; quick actions in the top bar.

### V12 analytics & alerts
- New analytics group (vouchers, commissions, deposits, workers, tasks) with same-filter drill-down; finance group split by accounting nature; insights/expense-spike alerts use operating figures only; new alerts: commission overdue, deposit needing settlement, worker task overdue, subscription ending.

### Files
New: `app/Http/Controllers/{VoucherController,CommissionDepositController,WorkerController,FieldWorkController,PropertyOperationsController,ContractTemplateController}.php`, `app/Models/{Voucher,BrokerageCommission,SecurityDeposit,DepositDeduction,Worker,WorkerAssignment,WorkerTask,MaintenanceTicketAttachment,ContractTemplate,ContractTemplateClause,LeaseContractSnapshot}.php`, `app/Services/VoucherPoster.php`, `app/Support/{FinanceClassification,VoucherKinds,PropertyScope}.php`, migration `2026_12_10_000016_…`, views `vouchers/ leasing/ workers/ field/ operations/ contracts/ leases/v13-panels documents/voucher-direct`, `public/assets/{css/asab-v13.css,js/asab-v13.js}`, `tests/Feature/V13PropertyOperationsTest.php`.
Modified: Auth/Mfa (field redirect), Documents, Finance, Invoice, Lease, Maintenance, Module, NotificationCenter, QuickReceipt, Reports, Settings, Staff controllers; Lease/LedgerEntry/MaintenanceTicket/Property models; MaintenanceTicketObserver; SmartAnalytics/SmartInsight/OperationalAlertGenerator/LocalAssistant services; ReferenceLists; `config/modules.php`; `routes/web.php`; layout, dashboard, login, finance, invoices, leases, maintenance, modules, quick-receipt, reports, settings, staff, documents views.

---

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
