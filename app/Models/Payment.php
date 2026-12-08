<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model {
 protected $table='payments';
 protected $guarded=['id'];
 public function invoice() {return $this->belongsTo(Invoice::class);}
 public function ledgerEntry() {return $this->hasOne(LedgerEntry::class,'source_payment_id');}
 public function quickReceipt() {return $this->belongsTo(QuickReceipt::class);}
 public function reversal() {return $this->hasOne(Payment::class,'reverses_payment_id');}
}
