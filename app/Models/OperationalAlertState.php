<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalAlertState extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['read_at' => 'datetime', 'archived_at' => 'datetime'];
    public $timestamps = true;
    public function alert() { return $this->belongsTo(OperationalAlert::class, 'operational_alert_id'); }
    public function user() { return $this->belongsTo(User::class); }
}
