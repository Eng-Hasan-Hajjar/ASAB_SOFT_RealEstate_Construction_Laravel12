<?php
namespace App\Http\Controllers;
use App\Models\{Lease,Unit,Contact,LeaseInstallment,Reservation};
use App\Services\LeaseSchedule;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class LeaseController extends CompanyBaseController {
 private function canWrite():void {abort_unless(in_array($this->role(),['company_admin','manager','agent'],true),403);}
 public function index(Request $request){
  $c=$this->companyId();$f=$request->validate([
   'alert'=>['nullable',Rule::in(['current','expiring','expired_open','upcoming','cancelled','renewals'])],
   'property_id'=>['nullable','integer',Rule::exists('properties','id')->where('company_id',$c)],
   'unit_id'=>['nullable','integer',Rule::exists('units','id')->where('company_id',$c)],
   'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
  ]);
  $days=(int)\App\Support\Workspace::company()->setting('lease_alert_days',45);$today=today()->toDateString();
  $q=Lease::where('company_id',$c)->with(['unit.property','contact']);
  if(($ids=$this->restrictedPropertyIds())!==null)$q->whereHas('unit',fn($u)=>$u->whereIn('property_id',$ids)); // V11-P3 privacy
  if(!empty($f['property_id'])){$this->assertPropertyVisible((int)$f['property_id']);$q->whereHas('unit',fn($u)=>$u->where('property_id',$f['property_id']));}
  if(!empty($f['unit_id']))$q->where('unit_id',$f['unit_id']);
  // V11-F20 + V12 drill-down: every alert is also a reproducible record-list filter.
  $scopes=[
   'current'=>fn($q)=>$q->current(),
   'expiring'=>fn($q)=>$q->where('status','active')->whereDate('ends_on','>=',$today)->whereDate('ends_on','<=',today()->addDays($days)->toDateString()),
   'expired_open'=>fn($q)=>$q->where('status','active')->whereDate('ends_on','<',$today),
   'upcoming'=>fn($q)=>$q->where('status','active')->whereDate('starts_on','>',$today),
   'cancelled'=>fn($q)=>$q->where('status','cancelled'),
   'renewals'=>fn($q)=>$q->whereNotNull('renewed_from_id'),
  ];
  $base=fn()=>($ids=$this->restrictedPropertyIds())!==null?Lease::where('company_id',$c)->whereHas('unit',fn($u)=>$u->whereIn('property_id',$ids)):Lease::where('company_id',$c);
  $counts=collect($scopes)->except('renewals')->map(fn($fn)=>$fn($base())->count());
  if(!empty($f['alert']))$scopes[$f['alert']]($q);
  if(($f['alert']??null)==='renewals'){
   if(!empty($f['from']))$q->where('created_at','>=',$f['from'].' 00:00:00');
   if(!empty($f['to']))$q->where('created_at','<=',$f['to'].' 23:59:59');
  }
  $leases=$q->latest('id')->paginate(12)->withQueryString();$alert=$f['alert']??null;
  return view('leases.index',compact('leases','counts','alert','days','f'));
 }
 public function create(Request $request){ $this->canWrite();$c=$this->companyId();$units=Unit::where('company_id',$c)->with('property')->withOccupancy()->orderBy('code')->get();$contacts=Contact::where('company_id',$c)->where('type','tenant')->orderBy('name')->get();$prefill=$request->validate(['unit_id'=>['nullable','integer'],'contact_id'=>['nullable','integer']]);return view('leases.create',compact('units','contacts','prefill'));}
 public function store(Request $request){
  $this->canWrite();$c=$this->companyId();
  $data=$request->validate([
   'unit_id'=>['required','integer',Rule::exists('units','id')->where('company_id',$c)],
   'contact_id'=>['required','integer',Rule::exists('contacts','id')->where('company_id',$c)->where('type','tenant')],
   'contract_number'=>['required','string','max:90',Rule::unique('leases','contract_number')->where('company_id',$c)],
   'starts_on'=>['required','date_format:Y-m-d'],'ends_on'=>['required','date_format:Y-m-d','after_or_equal:starts_on'],
   'rent_amount'=>['required','numeric','gt:0','max:999999999999.999','decimal:0,3'],'deposit'=>['nullable','numeric','min:0','max:999999999999.999','decimal:0,3'],
   'billing_cycle'=>['required',Rule::in(['monthly','quarterly','semiannual','yearly'])],
   'status'=>['required',Rule::in(['draft','active','ended'])],'notes'=>['nullable','string','max:3000'],
   'legacy_receipt_number'=>['nullable','string','max:120'],
  ]);
  if($data['status']==='ended'){
   abort_unless(in_array($this->role(),['company_admin','manager'],true),403);
   if($data['ends_on']>=today()->toDateString())throw ValidationException::withMessages(['ends_on'=>'العقد التاريخي الموثّق يجب أن يكون قد انتهى قبل اليوم.']);
  }
  $lease=DB::transaction(function()use($data,$c){
   $unit=Unit::where('company_id',$c)->lockForUpdate()->findOrFail($data['unit_id']);
   if(in_array($data['status'],['active','ended'],true))$this->assertPeriod($unit,$data['starts_on'],$data['ends_on'],$data['status']==='ended');
   $lease=Lease::create([...$data,'company_id'=>$c,'created_by'=>auth()->id(),'deposit'=>$data['deposit']??0]);
   if($lease->effective_status==='active')$unit->update(['status'=>'occupied']);
   return $lease;
  });
  // V11-F18: an approved operational lease gets its payment schedule (planning only, no invoices/money).
  if($lease->status==='active')LeaseSchedule::generate($lease);
  Audit::record('created','leases',$lease->id,'إنشاء عقد إيجار '.$lease->contract_number);
  return redirect()->route('leases.show',$lease)->with('success','تم تسجيل عقد الإيجار.');
 }
 public function show(int $lease){
  $c=$this->companyId();$record=Lease::where('company_id',$c)->with(['unit.property','contact','invoices.payments','installments.invoice','renewedFrom'])->findOrFail($lease);
  $this->assertPropertyVisible($record->unit?->property_id);
  $renewals=Lease::where('company_id',$c)->where('renewed_from_id',$record->id)->get();
  $nextReservations=Reservation::where('company_id',$c)->where('unit_id',$record->unit_id)->whereIn('status',['pending','confirmed'])->whereDate('check_out','>',today()->toDateString())->orderBy('check_in')->take(5)->get();
  $alertDays=(int)\App\Support\Workspace::company()->setting('lease_alert_days',45);
  // V13: commission, deposit and direct vouchers are shown SEPARATELY from rent; clause snapshot; Ejar reference.
  $record->load(['commissions','securityDeposits','contractSnapshot','owner','vouchers'=>fn($q)=>$q->orderByDesc('id')->limit(30)]);
  $templates=\App\Models\ContractTemplate::where('company_id',$c)->whereIn('status',['approved','pending_legal_approval'])->orderBy('name')->orderByDesc('version')->get();
  $owners=\App\Models\Contact::where('company_id',$c)->where('type','owner')->orderBy('name')->limit(300)->get(['id','name']);
  return view('leases.show',compact('record','renewals','nextReservations','alertDays','templates','owners'));
 }
 private function planner():void {abort_unless(in_array($this->role(),['company_admin','manager'],true),403,'تعديل جدول الدفعات متاح لمدير الشركة والمدير فقط.');}
 public function generateSchedule(int $lease){
  $this->planner();$record=Lease::where('company_id',$this->companyId())->findOrFail($lease);
  abort_unless(in_array($record->status,['draft','active','ended'],true),422);
  $rows=LeaseSchedule::generate($record);
  Audit::record('created','lease_installments',$record->id,'توليد جدول دفعات العقد '.$record->contract_number.' ('.$rows->count().' قسط)');
  return back()->with('success','تم توليد جدول الدفعات ('.$rows->count().' قسط). لم تُصدر أي مطالبات مالية أو دفعات.');
 }
 public function updateSchedule(Request $request,int $lease){
  $this->planner();$c=$this->companyId();$record=Lease::where('company_id',$c)->findOrFail($lease);
  $data=$request->validate(['rows'=>['required','array','min:1','max:600'],'rows.*.due_on'=>['required','date_format:Y-m-d'],
   'rows.*.amount'=>['required','numeric','gt:0','max:999999999999.999','decimal:0,3'],'rows.*.note'=>['nullable','string','max:255']]);
  LeaseSchedule::replaceScheduled($record,array_values($data['rows']));
  Audit::record('updated','lease_installments',$record->id,'تعديل جدول دفعات العقد '.$record->contract_number);
  return back()->with('success','تم حفظ الجدول المخصص دون تغيير قيمة العقد.');
 }
 public function issueInstallment(int $lease,int $installment){
  abort_unless(in_array($this->role(),['company_admin','manager','accountant'],true),403);
  $c=$this->companyId();$record=Lease::where('company_id',$c)->findOrFail($lease);
  $inst=LeaseInstallment::where('company_id',$c)->where('lease_id',$record->id)->findOrFail($installment);
  $invoice=LeaseSchedule::issueInvoice($record,$inst);
  Audit::record('created','invoices',$invoice->id,'إصدار استحقاق إيجار من جدول الدفعات '.$invoice->number);
  return back()->with('success','تم إصدار الاستحقاق الإيجاري '.$invoice->number.'.');
 }
 /** V11-F21/F23: renewal is always an explicit new lease, checked against later leases and confirmed bookings. */
 public function renew(Request $request,int $lease){
  $this->canWrite();$c=$this->companyId();$source=Lease::where('company_id',$c)->findOrFail($lease);
  abort_unless(in_array($source->status,['active','ended'],true),422,'يمكن تجديد العقود المعتمدة أو المنتهية فقط.');
  $data=$request->validate([
   'contract_number'=>['required','string','max:90',Rule::unique('leases','contract_number')->where('company_id',$c)],
   'starts_on'=>['required','date_format:Y-m-d','after:'.$source->ends_on],'ends_on'=>['required','date_format:Y-m-d','after_or_equal:starts_on'],
   'rent_amount'=>['required','numeric','gt:0','max:999999999999.999','decimal:0,3'],
   'billing_cycle'=>['required',Rule::in(['monthly','quarterly','semiannual','yearly'])],
   'status'=>['required',Rule::in(['draft','active'])],
  ]);
  $new=DB::transaction(function()use($c,$source,$data){
   $unit=Unit::where('company_id',$c)->lockForUpdate()->findOrFail($source->unit_id);
   if($data['status']==='active')$this->assertPeriod($unit,$data['starts_on'],$data['ends_on']);
   // Even a draft renewal must not be planned over a confirmed booking of the next guest.
   elseif($unit->reservations()->where('status','confirmed')->where('check_in','<=',$data['ends_on'])->where('check_out','>',$data['starts_on'])->exists())
    throw ValidationException::withMessages(['starts_on'=>'فترة التجديد تتعارض مع حجز مؤكد على الوحدة.']);
   return Lease::create([...$data,'company_id'=>$c,'unit_id'=>$source->unit_id,'contact_id'=>$source->contact_id,'deposit'=>$source->deposit,
    'created_by'=>auth()->id(),'renewed_from_id'=>$source->id,'notes'=>'تجديد للعقد '.$source->contract_number]);
  });
  if($new->status==='active')LeaseSchedule::generate($new);
  Audit::record('created','leases',$new->id,'تجديد العقد '.$source->contract_number.' بعقد '.$new->contract_number);
  return redirect()->route('leases.show',$new)->with('success','تم إنشاء عقد التجديد '.$new->contract_number.'.');
 }
 private function assertPeriod(Unit $unit,string $from,string $to,bool $historical=false):void {
  if(!$historical && in_array($unit->status,['maintenance','inactive'],true))throw ValidationException::withMessages(['unit_id'=>'الوحدة غير قابلة للتأجير حالياً.']);
  if($unit->leases()->whereIn('status',['active','ended'])->where('starts_on','<=',$to)->where('ends_on','>=',$from)->exists()
     || $unit->reservations()->where('status','confirmed')->where('check_in','<=',$to)->where('check_out','>',$from)->exists()){
   throw ValidationException::withMessages(['unit_id'=>'الفترة تتداخل مع عقد معتمد أو حجز مؤكد.']);
  }
 }
 public function activate(int $lease){
  $this->canWrite();$c=$this->companyId();
  $stub=Lease::where('company_id',$c)->findOrFail($lease);
  DB::transaction(function()use($c,$lease,$stub){
   $unit=Unit::where('company_id',$c)->lockForUpdate()->findOrFail($stub->unit_id);
   $record=Lease::where('company_id',$c)->lockForUpdate()->findOrFail($lease);
   abort_unless($record->status==='draft',422);
   if($record->billing_cycle==='custom' || $record->rent_amount<=0 || $record->ends_on<today()->toDateString()){
    throw ValidationException::withMessages(['lease'=>'مسودة تاريخية أو منتهية. أنشئ عقداً تشغيلياً بدورية ومبلغ وفترة متحقق منها.']);
   }
   $this->assertPeriod($unit,$record->starts_on,$record->ends_on);
   $record->update(['status'=>'active']);
   if($record->effective_status==='active')$unit->update(['status'=>'occupied']);
  },3);
  LeaseSchedule::generate($stub->fresh());
  Audit::record('activated','leases',$lease,'اعتماد عقد إيجار');
  return back()->with('success','تم اعتماد العقد.');
 }
 public function close(int $lease){
  $this->canWrite();$c=$this->companyId();
  $stub=Lease::where('company_id',$c)->findOrFail($lease);
  $record=DB::transaction(function()use($c,$lease,$stub){
   $unit=Unit::where('company_id',$c)->lockForUpdate()->findOrFail($stub->unit_id);
   $record=Lease::where('company_id',$c)->lockForUpdate()->findOrFail($lease);
   $wasApproved=$record->status==='active';
   $wasCurrent=$record->effective_status==='active';
   abort_unless(in_array($record->status,['active','draft'],true),422);
   $record->update(['status'=>!$wasApproved||$record->effective_status==='upcoming'?'cancelled':'ended','ends_on'=>$wasCurrent?today()->toDateString():$record->ends_on]);
   if($wasApproved && !$unit->currentLeases()->exists() && $unit->status==='occupied')$unit->update(['status'=>'available']);
   LeaseSchedule::cancelAfter($record,$record->status==='cancelled'?'1900-01-01':$record->ends_on);
   return $record;
  });
  Audit::record('closed','leases',$record->id,'إغلاق عقد '.$record->contract_number);
  return back()->with('success','تم إغلاق العقد.');
 }
}
