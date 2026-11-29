<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MeterReading extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'reading_date' => 'date',
            'value' => 'decimal:3',
            'previous_value' => 'decimal:3',
            'consumption' => 'decimal:3',
            'is_reset' => 'boolean',
        ];
    }

    public function meter()
    {
        return $this->belongsTo(Meter::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
