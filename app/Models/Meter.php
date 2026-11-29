<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Meter extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tariff_per_unit' => 'decimal:6'];
    }

    public const TYPES = ['electricity', 'water'];

    public static function typeLabels(): array
    {
        return ['electricity' => 'كهرباء', 'water' => 'ماء'];
    }

    public static function unitLabels(): array
    {
        return ['electricity' => 'ك.و.س', 'water' => 'م³'];
    }

    public static function statusLabels(): array
    {
        return ['active' => 'نشط', 'replaced' => 'مستبدل', 'inactive' => 'غير نشط'];
    }

    public function getUtilityTypeLabelAttribute(): string
    {
        return self::typeLabels()[$this->utility_type] ?? $this->utility_type;
    }

    public function getUnitLabelAttribute(): string
    {
        return self::unitLabels()[$this->utility_type] ?? 'وحدة';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::statusLabels()[$this->status] ?? $this->status;
    }

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function property()
    {
        return $this->belongsTo(Property::class);
    }

    public function unit()
    {
        return $this->belongsTo(Unit::class);
    }

    public function readings()
    {
        return $this->hasMany(MeterReading::class)->orderBy('reading_date')->orderBy('id');
    }

    /** آخر قراءة موثوقة قبل تاريخ معيّن (أساس احتساب القراءة التالية). */
    public function lastReadingBefore(string $date): ?MeterReading
    {
        return $this->readings()->whereDate('reading_date', '<', $date)
            ->orderByDesc('reading_date')->orderByDesc('id')->first();
    }

    public function scopeUtility(Builder $query, string $type): Builder
    {
        return $query->where('utility_type', $type);
    }
}
