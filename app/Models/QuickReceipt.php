<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** V11 — header of a quick receipt (سند قبض سريع). Financial record: never deleted. */
class QuickReceipt extends Model
{
    protected $guarded = ['id'];
    protected $casts = ['paid_on' => 'date:Y-m-d', 'coverage_from' => 'date:Y-m-d', 'coverage_to' => 'date:Y-m-d', 'amount' => 'decimal:3', 'voided_at' => 'datetime'];
    public function voider() { return $this->belongsTo(User::class, 'voided_by'); }
    public function isVoided(): bool { return $this->voided_at !== null; }

    public function payments() { return $this->hasMany(Payment::class); }
    public function contact() { return $this->belongsTo(Contact::class)->withTrashed(); }
    public function lease() { return $this->belongsTo(Lease::class); }
    public function account() { return $this->belongsTo(FinancialAccount::class, 'financial_account_id'); }
    public function creator() { return $this->belongsTo(User::class, 'created_by'); }

    /** Labels of the current company's payment methods (V11-F32), falling back to the built-in four. */
    public static function methodLabels(): array
    {
        $c = \App\Support\Workspace::companyId();
        return $c ? \App\Support\PaymentMethods::labels($c) : \App\Support\PaymentMethods::BUILT_IN_LABELS;
    }
}
