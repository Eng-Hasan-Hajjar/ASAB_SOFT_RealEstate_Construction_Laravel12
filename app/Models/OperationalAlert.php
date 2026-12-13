<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OperationalAlert extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['route_params' => 'array', 'payload' => 'array', 'financial' => 'boolean', 'detected_at' => 'datetime', 'resolved_at' => 'datetime', 'last_detected_at' => 'datetime'];

    public function company() { return $this->belongsTo(Company::class); }
    public function property() { return $this->belongsTo(Property::class); }
    public function unit() { return $this->belongsTo(Unit::class); }
    public function states() { return $this->hasMany(OperationalAlertState::class); }
    public function userState() { return $this->hasOne(OperationalAlertState::class)->where('user_id', auth()->id()); }
    public function url(): string { return route($this->route_name, $this->route_params ?? []); }
}
