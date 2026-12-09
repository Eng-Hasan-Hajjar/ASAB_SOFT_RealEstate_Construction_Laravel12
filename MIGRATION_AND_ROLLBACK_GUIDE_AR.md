# دليل الترحيل والاستعادة — V13

## الترحيل الوحيد المضاف
`database/migrations/2026_12_10_000016_v13_property_operations_vouchers_workers_contracts.php`

**إضافي بالكامل (additive):** جداول جديدة وأعمدة جديدة nullable/بقيم افتراضية فقط، وكل خطوة محمية بـ `hasTable/hasColumn` فإعادة التشغيل آمنة. لا يُحذف عمود ولا يُعاد كتابة أي صف.

| النوع | الاسم |
|---|---|
| جداول جديدة | `vouchers`, `brokerage_commissions`, `security_deposits`, `deposit_deductions`, `workers`, `worker_assignments`, `worker_tasks`, `maintenance_ticket_attachments`, `contract_templates`, `contract_template_clauses`, `lease_contract_snapshots` |
| أعمدة جديدة | `ledger_entries.voucher_id` (+ فهرس `company_id,property_id,unit_id,posted_on`)، `maintenance_tickets.{reporter_source, reporter_name, reporter_phone, category, worker_id, responsible_worker_id, scheduled_on, estimated_cost, cost_bearer, cost_bearer_reference}`، `leases.{company_capacity, owner_contact_id, ejar_contract_number, ejar_registered_on, ejar_status, ejar_document_path, ejar_note}`، `properties.{company_capacity, owner_contact_id}` |
| قيود فريدة | `vouchers (company_id, voucher_type, number)`، `vouchers (company_id, idempotency_key)`، `contract_templates (company_id, template_key, version)`، `lease_contract_snapshots (lease_id)`، `workers (company_id, user_id)` |

القيم القديمة لحالات الصيانة (`open/in_progress/waiting/resolved/closed`) تبقى صالحة؛ أُضيفت `under_review/assigned/cancelled` فقط (Mapping بلا تحويل بيانات).

## خطوات آمنة قبل أي بيئة غير محلية
1. نسخة احتياطية كاملة للقاعدة + نسخة منفصلة لـ `storage/app` (الملفات الخاصة).
2. استعادة النسخة في بيئة اختبار منفصلة ثم `php artisan migrate --pretend` لمراجعة SQL ثم `php artisan migrate`.
3. تشغيل قائمة الفحص اليدوي. لم يُختبر الترحيل على MariaDB/MySQL في بيئة التطوير (SQLite فقط) — **الفحص على MariaDB إلزامي قبل أي نشر.**

## الاستعادة (Rollback)
- **قبل إنشاء أي سند/عمولة/تأمين:** يمكن `php artisan migrate:rollback --step=1` على قاعدة الاختبار، ثم استعادة الكود إلى `afd96ee`.
- **بعد تسجيل سندات حقيقية:** لا تُنفذ rollback للمخطط (يحذف الجداول الجديدة وبياناتها). استعد **الكود فقط** إلى `afd96ee`؛ الأعمدة والجداول الإضافية لا تكسر V12 لأنها غير مقروءة منه. قيود `ledger_entries` التي أنشأتها السندات تبقى صحيحة ومتوازنة (كل سند ملغى له قيد عكسي).
- لا تحذف سجلات حقيقية لإصلاح خطأ: ألغِ السند بقيد عكسي من الواجهة.

## الملفات المرفقة
- تُحفظ مرفقات السندات والصيانة ونسخ «إيجار» PDF في `storage/app/private/companies/{company_id}/…` (قرص `local` الخاص) وتُخدم عبر مسارات مخوّلة فقط. ضمّنها في نسخ `storage` الاحتياطية.
