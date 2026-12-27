<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentInteraction extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'db_verified' => 'boolean',
        'duration_ms' => 'integer',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public const ACTION_STATES = [
        'read_only' => 'قراءة / بدون تغيير',
        'proposed' => 'مسودة مقترحة',
        'completed' => 'منفذ ومتحقق منه',
        'cancelled' => 'ملغي',
        'denied' => 'مرفوض (صلاحية)',
        'failed' => 'فشل',
    ];

    public const LINKED_LABELS = [
        'linked' => 'مرتبط ومعتمد',
        'unlinked' => 'غير مرتبط',
        'session_verified' => 'جلسة ويب مسجّلة',
    ];
}
