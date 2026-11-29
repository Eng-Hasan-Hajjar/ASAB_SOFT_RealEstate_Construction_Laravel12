<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// V9-A: عدادات الكهرباء والماء وقراءاتها. جداول جديدة فقط — لا تعديل على الجداول القائمة.
return new class extends Migration {
    public function up(): void
    {
        Schema::create('meters', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('property_id')->constrained()->restrictOnDelete();
            $t->foreignId('unit_id')->constrained()->restrictOnDelete();
            $t->string('utility_type', 20); // electricity | water
            $t->string('meter_number', 90);
            // تعرفة يحددها المستخدم بعملة الشركة — قابلة للمراجعة وليست قيداً مالياً.
            $t->decimal('tariff_per_unit', 15, 6)->nullable();
            $t->string('status', 20)->default('active'); // active | replaced | inactive
            $t->text('notes')->nullable();
            $t->timestamps();
            $t->unique(['company_id', 'meter_number']);
            $t->index(['company_id', 'unit_id', 'utility_type']);
        });
        Schema::create('meter_readings', function (Blueprint $t) {
            $t->id();
            $t->foreignId('company_id')->constrained()->cascadeOnDelete();
            $t->foreignId('meter_id')->constrained()->cascadeOnDelete();
            $t->date('reading_date');
            $t->decimal('value', 15, 3);
            // القراءة السابقة الموثوقة وقت التسجيل؛ فارغة للقراءة التأسيسية الأولى.
            $t->decimal('previous_value', 15, 3)->nullable();
            // الفرق المحسوب؛ فارغ عندما لا يمكن الاحتساب (قراءة أولى) — لا يُفترض صفراً.
            $t->decimal('consumption', 15, 3)->nullable();
            // معالجة صريحة لاستبدال العداد أو تصفيره — تسمح بانخفاض القراءة عن السابقة.
            $t->boolean('is_reset')->default(false);
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            // منع القراءات المكررة لنفس العداد في نفس اليوم على مستوى قاعدة البيانات.
            $t->unique(['meter_id', 'reading_date']);
            $t->index(['company_id', 'reading_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meter_readings');
        Schema::dropIfExists('meters');
    }
};
