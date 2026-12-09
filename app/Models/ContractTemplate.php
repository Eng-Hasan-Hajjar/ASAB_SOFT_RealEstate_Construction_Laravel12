<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * V13 — versioned INTERNAL contract clause template. An approved version is immutable; editing
 * creates a new version. It is never an official Ejar unified contract and never claims to be.
 */
class ContractTemplate extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['legal_reviewed_on' => 'date:Y-m-d', 'approved_at' => 'datetime'];
    public const STATUS_LABELS = ['draft' => 'مسودة', 'pending_legal_approval' => 'بانتظار الاعتماد القانوني', 'approved' => 'معتمد قانونياً (داخلي)', 'retired' => 'متقاعد'];
    public const APPLIES_TO = ['any' => 'جميع العقارات', 'residential' => 'سكني', 'commercial' => 'تجاري'];
    public function clauses() { return $this->hasMany(ContractTemplateClause::class)->orderBy('sequence'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }
    public function isEditable(): bool { return $this->status === 'draft'; }
}
