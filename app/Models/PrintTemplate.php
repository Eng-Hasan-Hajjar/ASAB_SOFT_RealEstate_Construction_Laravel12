<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** V11-F38–F42 — field positions (mm) for printing variable data onto a company's pre-printed receipt paper. */
class PrintTemplate extends Model {
 protected $guarded=['id'];
 protected $casts=['fields'=>'array','is_default'=>'boolean','paper_width_mm'=>'float','paper_height_mm'=>'float','offset_x_mm'=>'float','offset_y_mm'=>'float','font_size_pt'=>'float'];
 /** Printable fields: key => label. Positions are measured from the paper's top-right corner (RTL forms). */
 public static function fieldLabels():array{return [
  'number'=>'رقم السند','date'=>'التاريخ','payer'=>'استلمنا من (اسم الدافع)','amount'=>'المبلغ رقماً','amount_words'=>'المبلغ كتابةً',
  'method'=>'طريقة الدفع','reference'=>'مرجع العملية','invoices'=>'الفواتير / البيان','unit'=>'العقار / الوحدة','contract'=>'رقم العقد','receiver'=>'المستلم',
 ];}
 public static function defaultFields():array{return [
  'number'=>['on'=>true,'x'=>20,'y'=>22,'w'=>45],'date'=>['on'=>true,'x'=>150,'y'=>22,'w'=>40],
  'payer'=>['on'=>true,'x'=>40,'y'=>45,'w'=>130],'amount'=>['on'=>true,'x'=>150,'y'=>60,'w'=>40],
  'amount_words'=>['on'=>true,'x'=>40,'y'=>60,'w'=>105],'method'=>['on'=>true,'x'=>40,'y'=>75,'w'=>60],
  'reference'=>['on'=>false,'x'=>110,'y'=>75,'w'=>60],'invoices'=>['on'=>true,'x'=>40,'y'=>90,'w'=>130],
  'unit'=>['on'=>false,'x'=>40,'y'=>105,'w'=>80],'contract'=>['on'=>false,'x'=>130,'y'=>105,'w'=>50],'receiver'=>['on'=>false,'x'=>140,'y'=>130,'w'=>50],
 ];}
}
