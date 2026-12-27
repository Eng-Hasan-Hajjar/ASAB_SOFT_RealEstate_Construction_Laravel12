<?php
namespace App\Http\Controllers;
use App\Models\{Invoice,Lease,Contact,Payment,FinancialAccount,LedgerEntry};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class InvoiceController extends CompanyBaseController {
 private function canWrite():void {abort_unless(in_array($this->role(),['company_admin','manager','accountant'],true),403);}
 public function index(Request $request){
  $c=$this->companyId();
  $filters=$request->validate([
   'status'=>['nullable',Rule::in(['open','overdue','due_soon','collectable','unpaid','partially_paid','paid','void'])],
   'property_id'=>['nullable','integer',Rule::exists('properties','id')->where('company_id',$c)],
   'lease_id'=>['nullable','integer',Rule::exists('leases','id')->where('company_id',$c)], // V13: lease page drill-down
   'unit_id'=>['nullable','integer',Rule::exists('units','id')->where('company_id',$c)],
   'due_from'=>['nullable','date_format:Y-m-d'],'due_to'=>['nullable','date_format:Y-m-d','after_or_equal:due_from'],
  ]);
  $q=Invoice::where('company_id',$c)->with(['contact','payments','lease.unit']);
  // V11-P3 privacy: property-scoped staff list only invoices of granted properties.
  if(($ids=$this->restrictedPropertyIds())!==null)$q->whereHas('lease.unit',fn($u)=>$u->whereIn('property_id',$ids));
  if(!empty($filters['property_id'])){$this->assertPropertyVisible((int)$filters['property_id']);$q->whereHas('lease.unit',fn($u)=>$u->where('property_id',$filters['property_id']));}
  if(!empty($filters['unit_id']))$q->whereHas('lease',fn($l)=>$l->where('unit_id',$filters['unit_id']));
  if(!empty($filters['lease_id']))$q->where('lease_id',$filters['lease_id']);
  if(!empty($filters['due_from']))$q->whereDate('due_on','>=',$filters['due_from']);
  if(!empty($filters['due_to']))$q->whereDate('due_on','<=',$filters['due_to']);
  match($filters['status']??null){
   'open'=>$q->whereIn('status',['unpaid','partially_paid']),
   'overdue'=>$q->whereIn('status',['unpaid','partially_paid'])->whereDate('due_on','<',today()),
   'due_soon'=>$q->whereIn('status',['unpaid','partially_paid'])->whereDate('due_on','>=',today())->whereDate('due_on','<=',today()->addDays(7)),
   'collectable'=>$q->whereNotIn('status',['void']),
   null=>null,
   default=>$q->where('status',$filters['status']),
  };
  $invoices=$q->latest('id')->paginate(12)->withQueryString();return view('invoices.index',compact('invoices','filters'));
 }
 public function create(Request $request){$this->canWrite();$c=$this->companyId();$contacts=Contact::where('company_id',$c)->orderBy('name')->get();$leases=Lease::where('company_id',$c)->whereIn('status',['active','ended'])->orderBy('contract_number')->get();return view('invoices.create',compact('contacts','leases'));}
 public function store(Request $request){
  $this->canWrite();$c=$this->companyId();$data=$request->validate([
   'contact_id'=>['required','integer',Rule::exists('contacts','id')->where('company_id',$c)],
   'lease_id'=>['nullable','integer',Rule::exists('leases','id')->where('company_id',$c)],
   'period_start'=>['nullable','required_with:period_end','date_format:Y-m-d'],'period_end'=>['nullable','required_with:period_start','date_format:Y-m-d','after_or_equal:period_start'],
   'amount'=>['required','numeric','gt:0','max:999999999999.999','decimal:0,3'],'issued_on'=>['required','date_format:Y-m-d'],
   'due_on'=>['required','date_format:Y-m-d','after_or_equal:issued_on'],'description'=>['nullable','string','max:3000'],
  ]);
  if(!empty($data['period_start']) && empty($data['lease_id']))throw ValidationException::withMessages(['lease_id'=>'الفترة الإيجارية تحتاج إلى عقد.']);
  if(!empty($data['lease_id'])) {
   $lease=Lease::where('company_id',$c)->findOrFail($data['lease_id']);
   if(!in_array($lease->status,['active','ended'],true))throw ValidationException::withMessages(['lease_id'=>'لا يمكن إصدار استحقاق إيجار لمسودة عقد أو عقد ملغى.']);
   if(!empty($data['period_start'])){
    if($data['period_start']<$lease->starts_on||$data['period_end']>$lease->ends_on)throw ValidationException::withMessages(['period_start'=>'فترة تغطية الإيجار يجب أن تقع ضمن مدة العقد.']);
    if(Invoice::where('company_id',$c)->where('lease_id',$lease->id)->where('period_start',$data['period_start'])->exists())
      throw ValidationException::withMessages(['period_start'=>'توجد مطالبة مالية مرتبطة ببداية الفترة نفسها لهذا العقد.']);
   }
   if((int)$lease->contact_id!==(int)$data['contact_id'])throw ValidationException::withMessages(['contact_id'=>'المستأجر لا يطابق المستأجر المرتبط بالعقد.']);
  }
  $data['number']='INV-'.now()->format('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));
  $invoice=Invoice::create([...$data,'company_id'=>$c,'status'=>'unpaid']);
  Audit::record('created','invoices',$invoice->id,'استحقاق إيجار '.$invoice->number);
  return redirect()->route('invoices.show',$invoice)->with('success','تم إصدار المطالبة المالية (استحقاق الإيجار).');
 }
 public function show(int $invoice){$c=$this->companyId();$record=Invoice::where('company_id',$c)->with(['contact','lease.unit','payments'])->findOrFail($invoice);$this->assertPropertyVisible($record->lease?->unit?->property_id);$accounts=FinancialAccount::where('company_id',$c)->where('is_active',true)->orderBy('name')->get();$methods=\App\Support\PaymentMethods::active($c);return view('invoices.show',compact('record','accounts','methods'));}
 public function pay(Request $request,int $invoice){
  $this->canWrite();$c=$this->companyId();$data=$request->validate([
   'amount'=>['required','numeric','gt:0','decimal:0,3'],'paid_on'=>['required','date_format:Y-m-d'],
   'method'=>['required',Rule::in(\App\Support\PaymentMethods::activeCodes($c))],
   'reference'=>['nullable','string','max:120'],'notes'=>['nullable','string','max:1000'],
   'financial_account_id'=>['required','integer',Rule::exists('financial_accounts','id')->where('company_id',$c)->where('is_active',true)],
  ]);
  $this->assertPropertyVisible(Invoice::where('company_id',$c)->with('lease.unit')->findOrFail($invoice)->lease?->unit?->property_id);
  // V11: the posting logic lives in InvoicePaymentPoster, shared with the Quick Receipt screen.
  $payment=DB::transaction(fn()=>\App\Services\InvoicePaymentPoster::post($c,$invoice,$data));
  Audit::record('payment','payments',$payment->id,'دفعة مسددة على استحقاق '.$invoice);
  return back()->with('success','تم تسجيل الدفعة وتحديث حالة الاستحقاق الإيجاري.');
 }
}
