<?php
namespace App\Http\Controllers;
use App\Models\{Reservation,Unit,Contact,Lease};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class ReservationController extends CompanyBaseController {
 private function canWrite():void{abort_unless(in_array($this->role(),['company_admin','manager','agent'],true),403);}
 public function index(Request $request){
  $c=$this->companyId();$f=$request->validate([
   'view'=>['nullable',Rule::in(['upcoming','in_house','departing'])],
   'status'=>['nullable',Rule::in(['pending','confirmed','cancelled','completed'])],'current'=>['nullable','boolean'],
   'property_id'=>['nullable','integer',Rule::exists('properties','id')->where('company_id',$c)],
   'unit_id'=>['nullable','integer',Rule::exists('units','id')->where('company_id',$c)],
   'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
  ]);$today=today()->toDateString();
  $q=Reservation::where('company_id',$c)->with(['unit.property','contact']);
  if(($ids=$this->restrictedPropertyIds())!==null)$q->whereHas('unit',fn($u)=>$u->whereIn('property_id',$ids));
  if(!empty($f['property_id'])){$this->assertPropertyVisible((int)$f['property_id']);$q->whereHas('unit',fn($u)=>$u->where('property_id',$f['property_id']));}
  if(!empty($f['unit_id']))$q->where('unit_id',$f['unit_id']);
  if(!empty($f['status']))$q->where('status',$f['status']);
  if(!empty($f['current']))$q->whereDate('check_out','>',$today);
  if(!empty($f['from']))$q->whereDate('check_out','>=',$f['from']);
  if(!empty($f['to']))$q->whereDate('check_out','<=',$f['to']);
  // V11-F22: short-stay views — future bookings, guests in house, departures today.
  match($f['view']??null){
   'upcoming'=>$q->whereIn('status',['pending','confirmed'])->whereDate('check_in','>',$today)->reorder()->orderBy('check_in'),
   'in_house'=>$q->where('status','confirmed')->whereNotNull('checked_in_at')->whereNull('checked_out_at'),
   'departing'=>$q->where('status','confirmed')->whereDate('check_out',$today),
   default=>$q->latest('id'),
  };
  $reservations=$q->paginate(15)->withQueryString();$view=$f['view']??null;
  $units=\App\Support\PropertyAccess::scopeByPropertyId(Unit::where('company_id',$c)->with('property'),$request->user())->orderBy('code')->get();$contacts=Contact::where('company_id',$c)->orderBy('name')->get();
  return view('reservations.index',compact('reservations','units','contacts','view','f'));
 }
 public function store(Request $request){
  $this->canWrite();$c=$this->companyId();$data=$request->validate([
   'unit_id'=>['required','integer',Rule::exists('units','id')->where('company_id',$c)],
   'contact_id'=>['required','integer',Rule::exists('contacts','id')->where('company_id',$c)],
   'check_in'=>['required','date_format:Y-m-d'],'check_out'=>['required','date_format:Y-m-d','after:check_in'],
   'total_price'=>['required','numeric','min:0','decimal:0,3'],'status'=>['required',Rule::in(['pending','confirmed'])],
   'notes'=>['nullable','string','max:2000']]);
  $reservation=DB::transaction(function()use($c,$data){
   $unit=Unit::where('company_id',$c)->lockForUpdate()->findOrFail($data['unit_id']);
   if($unit->status==='inactive'||$unit->status==='maintenance')throw ValidationException::withMessages(['unit_id'=>'الوحدة غير قابلة للحجز.']);
   if($data['status']==='confirmed')$this->assertNoConflict($c,$unit->id,$data['check_in'],$data['check_out']);
   return Reservation::create([...$data,'company_id'=>$c,'reference'=>'RSV-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(4)))]);
  });Audit::record('created','reservations',$reservation->id,'حجز وحدة');
  return back()->with('success','تم تسجيل الحجز.');
 }
 private function assertNoConflict(int $c,int $unit,string $from,string $to,?int $exclude=null):void{
  // Reservations use half-open [check_in, check_out): checkout permits new check-in that day.
  $bookings=Reservation::where('company_id',$c)->where('unit_id',$unit)->where('status','confirmed')->whereDate('check_in','<',$to)->whereDate('check_out','>',$from);
  if($exclude)$bookings->whereKeyNot($exclude);
  $leases=Lease::where('company_id',$c)->where('unit_id',$unit)->where('status','active')->whereDate('starts_on','<',$to)->whereDate('ends_on','>=',$from);
  if($bookings->exists()||$leases->exists())throw ValidationException::withMessages(['unit_id'=>'الفترة تتعارض مع حجز مؤكد أو عقد نشط على الوحدة.']);
 }
 public function status(Request $request,int $reservation){
  $this->canWrite();$c=$this->companyId();$data=$request->validate(['status'=>['required',Rule::in(['confirmed','cancelled','completed'])]]);
  DB::transaction(function()use($c,$reservation,$data){
   $record=Reservation::where('company_id',$c)->lockForUpdate()->findOrFail($reservation);
   abort_unless(in_array($record->status,['pending','confirmed'],true),422,'لا يمكن تغيير حجز مغلق.');
   $unit=Unit::where('company_id',$c)->lockForUpdate()->findOrFail($record->unit_id);
   if($data['status']==='confirmed' && in_array($unit->status,['inactive','maintenance'],true))throw ValidationException::withMessages(['unit_id'=>'الوحدة غير قابلة للحجز.']);
   if($data['status']==='confirmed')$this->assertNoConflict($c,$unit->id,$record->check_in->format('Y-m-d'),$record->check_out->format('Y-m-d'),$record->id);
   $record->update(['status'=>$data['status']]);
  });Audit::record('updated','reservations',$reservation,'تغيير حالة حجز');return back()->with('success','تم تحديث حالة الحجز.');
 }
 /** V11-F22: guest arrival. Only a confirmed booking whose stay has started can be checked in. */
 public function checkIn(int $reservation){
  $this->canWrite();$c=$this->companyId();
  DB::transaction(function()use($c,$reservation){
   $r=Reservation::where('company_id',$c)->lockForUpdate()->findOrFail($reservation);
   if($r->status!=='confirmed'||$r->checked_in_at)throw ValidationException::withMessages(['status'=>'يمكن تسجيل دخول حجز مؤكد لم يُسجل دخوله بعد.']);
   if($r->check_in->format('Y-m-d')>today()->toDateString())throw ValidationException::withMessages(['status'=>'لم يحن موعد الدخول ('.$r->check_in->format('Y-m-d').').']);
   $r->update(['checked_in_at'=>now()]);
  });Audit::record('updated','reservations',$reservation,'تسجيل دخول نزيل');return back()->with('success','تم تسجيل الدخول.');
 }
 /** V11-F22: guest departure. An early check-out shortens the stay so the unit is free again from today. */
 public function checkOut(int $reservation){
  $this->canWrite();$c=$this->companyId();
  DB::transaction(function()use($c,$reservation){
   $r=Reservation::where('company_id',$c)->lockForUpdate()->findOrFail($reservation);
   if($r->status!=='confirmed'||!$r->checked_in_at||$r->checked_out_at)throw ValidationException::withMessages(['status'=>'يمكن تسجيل خروج نزيل سُجل دخوله فقط.']);
   $today=today()->toDateString();$update=['checked_out_at'=>now(),'status'=>'completed'];
   if($r->check_out->format('Y-m-d')>$today && $today>$r->check_in->format('Y-m-d'))$update['check_out']=$today;
   $r->update($update);
  });Audit::record('updated','reservations',$reservation,'تسجيل خروج نزيل');return back()->with('success','تم تسجيل الخروج.');
 }
}
