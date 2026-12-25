<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V13 — staff member / worker / building guard. May exist WITHOUT a User login (user_id optional). */
class Worker extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['started_on' => 'date:Y-m-d'];
    public const ROLES = ['guard' => 'حارس / ناطور', 'maintenance_worker' => 'عامل صيانة', 'electrician' => 'فني كهرباء', 'plumber' => 'سباك',
        'cleaner' => 'عامل نظافة', 'property_manager' => 'مدير عقار', 'maintenance_supervisor' => 'مشرف صيانة', 'accountant' => 'محاسب',
        'admin' => 'إداري', 'external_provider' => 'مزود خدمة خارجي', 'technician' => 'فني عام',
        'office_manager' => 'مدير المكتب', 'admin_assistant' => 'مساعد إداري', 'carpenter' => 'نجار'];
    public const STATUS_LABELS = ['active' => 'على رأس العمل', 'inactive' => 'متوقف'];

    public function user() { return $this->belongsTo(User::class); }
    public function assignments() { return $this->hasMany(WorkerAssignment::class)->orderByDesc('starts_on'); }
    public function activeAssignments() { return $this->hasMany(WorkerAssignment::class)->whereNull('ends_on'); }
    public function tasks() { return $this->hasMany(WorkerTask::class); }
    public function tickets() { return $this->hasMany(MaintenanceTicket::class, 'worker_id'); }
    public function roleLabel(): string { return self::ROLES[$this->job_role] ?? $this->job_role; }
    /** wa.me link — a plain link the human opens; the platform never sends WhatsApp messages itself. */
    public function whatsappLink(): ?string { return $this->whatsapp ? 'https://wa.me/'.ltrim($this->whatsapp, '+') : null; }

    /** Normalise a Saudi/Bahraini/international number to E.164 (+9665…); null when not a plausible number. */
    public static function normalizeWhatsapp(?string $raw, string $country = 'SA'): ?string
    {
        if ($raw === null || trim($raw) === '') return null;
        $digits = preg_replace('/\D+/', '', strtr(trim($raw), ['٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']));
        $plus = str_starts_with(trim($raw), '+') || str_starts_with($digits, '00');
        if (str_starts_with($digits, '00')) $digits = substr($digits, 2);
        if (!$plus) {
            if ($country === 'SA' && preg_match('/^05\d{8}$/', $digits)) $digits = '966'.substr($digits, 1);
            elseif ($country === 'SA' && preg_match('/^5\d{8}$/', $digits)) $digits = '966'.$digits;
            elseif ($country === 'BH' && preg_match('/^[36]\d{7}$/', $digits)) $digits = '973'.$digits;
        }
        return preg_match('/^[1-9]\d{7,14}$/', $digits) ? '+'.$digits : null;
    }
}
