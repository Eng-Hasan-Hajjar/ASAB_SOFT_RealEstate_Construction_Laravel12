# ASAB SOFT — تحديث ما بعد اجتماع 9 ديسمبر 2026 (V13) — دليل التركيب المحلي

**نقطة البداية (SHA الأساس):** `afd96ee758872e32d8fd6929fc0088f28d8429e8` (commit `v12` على `main`).
هذا التحديث **تراكمي فوق V12 الموجود في GitHub**. لا تُعِد دمج ZIP الخاص بـ V12، ولا ترجع إلى V11.

> ⚠️ لم يُنفَّذ أي Push أو Merge أو Deploy، ولم تُلمس أي قاعدة بيانات حقيقية. جرّب على نسخة محلية وقاعدة اختبار فقط.

## 1) تجهيز نسخة نظيفة

```bash
git clone https://github.com/Eng-Hasan-Hajjar/ASAB_SOFT_RealEstate_Construction_Laravel12.git asab-v13
cd asab-v13
git checkout main
git rev-parse HEAD        # يجب أن يكون afd96ee… أو أحدث منه (إن كان أحدث راجع التعارضات أدناه)
git checkout -b v13-post-meeting
```

## 2) فك الحزمة فوق جذر المشروع

فك `ASAB_SOFT_POST_MEETING_2026_12_09_FULL_UPDATE.zip` في **جذر Laravel** مع السماح بالاستبدال. كل ملف بمساره النسبي الكامل.
على Windows (PowerShell):

```powershell
Expand-Archive -Path .\ASAB_SOFT_POST_MEETING_2026_12_09_FULL_UPDATE.zip -DestinationPath . -Force
git status   # راجع الملفات المعدلة والجديدة
```

الحزمة لا تحتوي `vendor/` ولا `node_modules/` ولا `.env` ولا `storage/` ولا أي نسخة SQL.

## 3) الاعتماديات وقاعدة اختبار

```bash
composer install
copy .env.example .env      # فقط لنسخة الاختبار المحلية — لا تغيّر .env الإنتاج
php artisan key:generate    # فقط لنسخة الاختبار المحلية الجديدة
# اضبط DB_* في .env إلى قاعدة اختبار MariaDB/MySQL منفصلة (نسخة من بيانات الاختبار، لا الإنتاج)
php artisan migrate         # ترحيل واحد جديد إضافي فقط: 2026_12_10_000016_v13_…
php artisan view:clear && php artisan route:clear && php artisan config:clear
php artisan serve
```

**ممنوع**: `migrate:fresh`، `db:wipe`، `db:seed` على أي قاعدة تحتوي بيانات حقيقية.

## 4) فحص سريع بعد التشغيل

```bash
php vendor/bin/phpunit                       # 206 اختباراً (SQLite في الذاكرة) — نجحت كلها في بيئة التطوير
php vendor/bin/phpunit tests/Feature/V13PropertyOperationsTest.php
php artisan route:list | findstr /I "vouchers commissions deposits workers field operations contracts"
```

ثم اتبع `MANUAL_TEST_CHECKLIST_AR.md`.

## 5) إعدادات جديدة (الإعدادات ← الوحدات والتنبيهات)

- **حد اعتماد السندات**: فارغ افتراضياً (بلا خطوة اعتماد). إن حُدد، فسند يتجاوزه ويُنشئه محاسب ينتظر اعتماد المدير.
- **إصدار مستحق الإيجار تلقائياً حتى (يوماً)**: افتراضياً 31.
- **تصنيفات صرف إضافية**: الإعدادات ← القوائم ← «تصنيفات إضافية لسند الصرف».
- **دور جديد**: «حارس / فني ميداني» (`field_worker`) من شاشة الموظفين، ثم اربط الحساب بملف العامل.

## 6) إن كان `main` أحدث من afd96ee

راجع `git diff afd96ee..HEAD -- <الملف>` لكل ملف معدّل في `CHANGELOG.md` قبل الاستبدال؛ الملفات الجديدة لا تتعارض.
