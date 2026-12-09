# TEST REPORT — V13 (post-meeting 2026-12-09)

Base: `main @ afd96ee758872e32d8fd6929fc0088f28d8429e8`. Environment: Linux sandbox, PHP 8.3.6 (sodium, sqlite, gd, mbstring), Composer, Node 22. **No MariaDB/MySQL, no browser.**

## Commands actually run
| Command | Result |
|---|---|
| `git clone … && git rev-parse HEAD && git log -3 --oneline` | `afd96ee v12`, `c3ba723 v11`, `8e3f2a8 v11` |
| `composer install` | OK |
| `php -l` on every new/modified PHP file | no syntax errors |
| `php vendor/bin/phpunit` (full suite, SQLite in-memory, includes the new migration) | **OK (206 tests, 2067 assertions)** — 198 pre-existing V10/V11/V12 tests + 8 new V13 tests |
| `php vendor/bin/phpunit tests/Feature/V13PropertyOperationsTest.php` | OK (8 tests) |
| `php artisan view:cache` | all Blade templates compile |
| `php artisan route:list` | 211 routes registered |
| `git diff --check` | clean |
| `node --check public/assets/js/asab-v13.js` | OK |

## V13 automated scenarios (`tests/Feature/V13PropertyOperationsTest.php`)
1. Rent 2500 paid 1000 + 1500 via Quick Receipt with no manual invoice → one due, paid; commission 1000 + deposit 1500 as separate balances; revenue 3500, deposit liability 1500, rent category 2500; deposit over-refund refused, full refund → liability 0, operating expense 0.
2. Commission receipt without lease/invoice; double submit → one voucher; print has no "فاتورة"; void → reversing entry, revenue nets to 0; second void refused.
3. Electricity (property), maintenance (ticket → unit), office (general): one ledger entry each, right place on property/unit files, unit of another property refused, general scope list.
4. Company isolation: show/void/foreign account/foreign property/operations page → 404 or validation error.
5. Worker without login, WhatsApp normalisation, guard assignment, field worker sees only own tasks/tickets, 403 on finance/vouchers/dashboard, cannot report on non-assigned property.
6. Contract template approval requirements, frozen clauses unchanged by v2, approved version immutable, internal print disclaimer, Ejar reference validation.
7. Ticket form rejects unit of another property; dependent unit attributes rendered; maintenance board/ops page load.
8. Owner trust money not revenue and not over-paid; approval threshold (pending → manager approve); advance payment refused while policy is off.

## Not tested (must be checked locally)
- Migration and queries on **MariaDB/MySQL** (locking behaviour, JSON column, index names).
- Visual check (RTL, dark/light, mobile), keyboard navigation of folded menu groups, `asab-v13.js` behaviour in a real browser.
- PDF rendering (mPDF) of the new voucher and lease prints; pre-printed paper templates (not added for direct vouchers).
- Real file uploads on Windows paths (attachments, Ejar PDF).
- Scheduled alert command over real data volumes.

---

# V12 Test Report — النتائج الفعلية

تاريخ التحقق: 2026-12-08
الأساس: `c3ba7231f76047a96652c89644ce2f36a2a4b4db`

## البيئة

- PHP CLI فعلي: `8.4.15`
- Laravel: `12.72.0`
- PHPUnit: `11.5.57`
- قاعدة الاختبارات: SQLite `:memory:` وفق `phpunit.xml`
- ثُبّتت dependencies من `composer.lock` داخل نسخة العمل المعزولة فقط.
- لم تتغير `composer.json` أو `composer.lock` أو `.env`، ولم تُستخدم بيانات Production.

## 1. اختبارات V12 المستهدفة

الأمر:

```bash
php vendor/phpunit/phpunit/phpunit tests/Feature/V12SmartAnalyticsTest.php --colors=never
```

النتيجة النهائية:

```text
.........                                                           9 / 9 (100%)
OK (9 tests, 50 assertions)
```

التغطية تشمل:

- `Unit::scopeOccupancy('available')` وفلتر `f[status]=available` و`unit_scope`.
- إخفاء التحليلات المالية عن `agent` و`viewer` على الواجهة والمسارات.
- منع تغيير الشركة/العقار خارج الصلاحية عبر query string.
- استبعاد التحويلات من التدفق والفواتير الملغاة من مقام التحصيل.
- عدم السماح لفائض دفعة فاتورة بإخفاء رصيد فاتورة أخرى.
- deduplication والحالة المستقلة لكل مستخدم والحل التلقائي للتنبيه.
- خصوصية التنبيهات المالية وعزل الشركات.
- رسالة نقص البيانات دون اختلاق تحليل.
- تخصيص Manifest وخصوصية محتواه وCache-Control.

## 2. اختبارات التوافق المستهدفة V10/V11

الملفات:

```text
tests/Feature/V10PwaTest.php
tests/Feature/V11P2MaintenanceTest.php
tests/Feature/V11P2SettingsPrintingTest.php
tests/Feature/V11P3RoleAndIsolationMatrixTest.php
tests/Feature/PropertyAccessPermissionsTest.php
tests/Feature/UtilityMetersTest.php
tests/Feature/V11QuickReceiptTest.php
tests/Feature/V11P3ReceiptPrivacyTest.php
```

النتيجة:

```text
..........................................................        58 / 58 (100%)
OK (58 tests, 607 assertions)
```

يشمل ذلك طلب إعدادات V11 القديم دون حقول V12، وQuick Receipt، والعدادات، وعزل الأدوار والعقارات.

## 3. المجموعة الكاملة

الأمر:

```bash
php vendor/phpunit/phpunit/phpunit --colors=never
```

النتيجة النهائية:

```text
Tests: 198, Assertions: 1900, Errors: 2.
```

الخطآن فقط:

```text
Tests\Feature\V11P3MfaBackupTest::test_backups_are_encrypted_at_rest_when_a_key_is_configured
Error: Call to undefined function ... sodium_crypto_secretstream_xchacha20poly1305_keygen()

Tests\Feature\V11P3SubscriptionsLicenseTest::test_installed_edition_licence_is_verified_offline_with_ed25519
Error: Call to undefined function ... sodium_crypto_sign_keypair()
```

سببهما المباشر أن PHP CLI الثابت المستخدم لا يتضمن Sodium؛ لذلك لا يُسجلان كنجاح ولا كفشل منطقي مثبت في الكود. لم تُنفذ مقارنة Baseline كاملة على PHP آخر. يلزم تشغيل المجموعة محلياً على PHP يتضمن Sodium للبت فيهما.

## 4. فحوص الصياغة والتكامل

| الفحص | النتيجة |
|---|---|
| `php -l` على ملفات PHP الجديدة/المعدلة | نجح: 38 ملفاً، بلا syntax errors |
| `php artisan view:cache` | نجح: Blade templates cached successfully |
| `php artisan route:list --path=analytics` | نجح: 4 مسارات |
| `php artisan route:list --path=notifications` | نجح: 6 مسارات |
| `php artisan route:list --path=app-manifest` | نجح: مسار واحد |
| `node --check public/sw.js` | نجح |
| `git diff --check` | نجح |
| migrations | نُفذت ضمن `RefreshDatabase` على SQLite للاختبارات السابقة |

## 5. ما لم يُختبر

- لم تُنفذ تجربة بصرية شاملة بالمتصفح ولا لقطات responsive نهائية؛ الاختبار البصري المحلي الشامل مطلوب من المستخدم.
- لم تُختبر MySQL/MariaDB، ولا Scheduler عبر Cron حقيقي، ولا تثبيت PWA على أجهزة فعلية.
- لم تُنفذ أي اختبارات على Production أو بيانات حقيقية.
- لم يُنفذ Push أو Merge أو Deployment.

## 6. ملاحظات نظافة بيئة الاختبار

أحد اختبارات V11 القائم يغيّر/يحذف ملف logo تجريبياً tracked أثناء المجموعة الكاملة؛ استُعيد الملف من Commit الأساس بعد الاختبار ولم يُدرج أي artifact من `storage` أو `vendor` أو قواعد البيانات في الحزمة.
