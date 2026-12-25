<?php
namespace App\Http\Controllers;
use App\Models\{FinancialAccount,LedgerEntry,Property,Unit,Contact};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class FinanceController extends CompanyBaseController {
 private function canWrite():void {abort_unless(in_array($this->role(),['company_admin','manager','accountant'],true),403);}
 public function index(Request $request){
  $c=$this->companyId();$from=$request->query('from',now()->startOfMonth()->toDateString());$to=$request->query('to',now()->toDateString());
  $filter=$request->validate([
   'from'=>['nullable','date_format:Y-m-d'],'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
   'account'=>['nullable','integer',Rule::exists('financial_accounts','id')->where('company_id',$c)],
   'direction'=>['nullable',Rule::in(['in','out'])],
   'category'=>['nullable',Rule::in(\App\Support\FinanceClassification::filterCategories())],
   'property_id'=>['nullable','integer',Rule::exists('properties','id')->where('company_id',$c)],
   'unit_id'=>['nullable','integer',Rule::exists('units','id')->where('company_id',$c)],
   'exclude_transfers'=>['nullable','boolean'],
   'class'=>['nullable',Rule::in(['revenue','expense','deposit','owner','advance','refund'])], // V13 drill-down by accounting class
  ]);
  $from=$filter['from']??$from;$to=$filter['to']??$to;
  $base=LedgerEntry::where('company_id',$c)->whereBetween('posted_on',[$from,$to]);
  if(($ids=$this->restrictedPropertyIds())!==null)$base->whereIn('property_id',$ids);
  if(!empty($filter['property_id'])){$this->assertPropertyVisible((int)$filter['property_id']);$base->where('property_id',$filter['property_id']);}
  if(!empty($filter['unit_id']))$base->where('unit_id',$filter['unit_id']);
  if(!empty($filter['account']))$base->where('financial_account_id',$filter['account']);
  if(!empty($filter['direction']))$base->where('direction',$filter['direction'])->whereNull('transfer_group');
  if(!empty($filter['category']))$base->where('category',$filter['category']);
  if(!empty($filter['exclude_transfers']))$base->whereNull('transfer_group');
  if(!empty($filter['class']))\App\Support\FinanceClassification::scopeClass($base,$filter['class']);
  $income=(clone $base)->where('direction','in')->whereNull('transfer_group')->sum('amount');
  $expense=(clone $base)->where('direction','out')->whereNull('transfer_group')->sum('amount');
  // V13: cash in/out is not all revenue/expense — deposits, owner trust money and refunds are shown apart.
  $classes=\App\Support\FinanceClassification::totals(clone $base);
  $entries=(clone $base)->with(['account','property','unit'])->orderByDesc('posted_on')->orderByDesc('id')->paginate(18)->withQueryString();
  $accounts=FinancialAccount::where('company_id',$c)->with('responsibleUser:id,name')->withSum(['entries as total_in'=>fn($q)=>$q->where('direction','in')],'amount')->withSum(['entries as total_out'=>fn($q)=>$q->where('direction','out')],'amount')->orderBy('id')->get();
  if(!in_array($this->role(),['company_admin','manager','accountant'],true)){$entries->getCollection()->each(fn($e)=>$e->setAttribute('bank_reference',$e->bank_reference?'•••• مخفي':null));}
  $properties=Property::where('company_id',$c)->orderBy('name')->get();$units=Unit::where('company_id',$c)->with('property')->orderBy('code')->get();
  $contacts=Contact::where('company_id',$c)->orderBy('name')->limit(500)->get();
  $users=\App\Models\User::where('company_id',$c)->where('is_active',true)->orderBy('name')->get(['id','name']);
  return view('finance.index',compact('accounts','entries','income','expense','from','to','filter','properties','units','contacts','classes','users'));
 }
 public function account(Request $request){
  abort_unless(in_array($this->role(),['company_admin','manager'],true),403);
  $c=$this->companyId();$data=$request->validate([
   'name'=>['required','string','max:150',Rule::unique('financial_accounts','name')->where('company_id',$c)],
   'type'=>['required',Rule::in(['cash','bank'])],'bank_name'=>['nullable','string','max:100'],
   'opening_balance'=>['required','numeric','decimal:0,3'],
   'responsible_user_id'=>['nullable','integer',Rule::exists('users','id')->where('company_id',$c)->where('is_active',true)],
  ]);
  $currency=\App\Support\Workspace::company()->currency;
  $acc=FinancialAccount::create([...$data,'company_id'=>$c,'currency'=>$currency,'is_active'=>true]);
  Audit::record('created','financial_accounts',$acc->id,'إضافة حساب مالي '.$acc->name);
  return back()->with('success','تمت إضافة الحساب المالي.');
 }
 public function accountResponsible(Request $request,int $account){
  abort_unless(in_array($this->role(),['company_admin','manager'],true),403);
  $c=$this->companyId();
  $data=$request->validate(['responsible_user_id'=>['nullable','integer',Rule::exists('users','id')->where('company_id',$c)->where('is_active',true)]]);
  $acc=FinancialAccount::where('company_id',$c)->findOrFail($account);
  $acc->update(['responsible_user_id'=>$data['responsible_user_id']??null]); // never touches balances or opening_balance
  Audit::record('updated','financial_accounts',$acc->id,'تحديث الموظف المسؤول عن المصدر المالي');
  return back()->with('success','تم تحديث الموظف المسؤول دون تغيير أي رصيد.');
 }
 public function entry(Request $request){
  $this->canWrite();$c=$this->companyId();
  $rules=[
   'financial_account_id'=>['required','integer',Rule::exists('financial_accounts','id')->where('company_id',$c)->where('is_active',true)],
   'direction'=>['required',Rule::in(['in','out','transfer'])],
   'category'=>['required',Rule::in(array_values(array_diff(\App\Support\FinanceClassification::filterCategories(),['transfer','reversal'])))],
   'amount'=>['required','numeric','gt:0','decimal:0,3'],'posted_on'=>['required','date_format:Y-m-d'],
   'property_id'=>['nullable','integer',Rule::exists('properties','id')->where('company_id',$c)],
   'unit_id'=>['nullable','integer',Rule::exists('units','id')->where('company_id',$c)],
   'contact_id'=>['nullable','integer',Rule::exists('contacts','id')->where('company_id',$c)],
   'voucher_number'=>['nullable','string','max:120'],'bank_reference'=>['nullable','string','max:120'],'description'=>['nullable','string','max:2000'],
   'to_account_id'=>['required_if:direction,transfer','nullable','integer',Rule::exists('financial_accounts','id')->where('company_id',$c)->where('is_active',true)],
  ];$data=$request->validate($rules);
  if($data['direction']==='transfer' && (int)$data['financial_account_id']===(int)$data['to_account_id'])throw ValidationException::withMessages(['to_account_id'=>'اختر حساباً مختلفاً للتحويل.']);
  if(!empty($data['unit_id'])){
   $unit=Unit::where('company_id',$c)->findOrFail($data['unit_id']);
   if(!empty($data['property_id']) && (int)$unit->property_id!==(int)$data['property_id'])throw ValidationException::withMessages(['unit_id'=>'الوحدة لا تتبع العقار المحدد.']);
   $data['property_id']=$unit->property_id;
  }
  DB::transaction(function()use($data,$c){
   $shared=collect($data)->only(['posted_on','amount','category','property_id','unit_id','contact_id','voucher_number','bank_reference','description'])->all();
   if($data['direction']==='transfer'){
    $group=(string)Str::uuid();$shared['category']='transfer';
    foreach([[$data['financial_account_id'],'out'],[$data['to_account_id'],'in']] as [$account,$direction])
     LedgerEntry::create([...$shared,'company_id'=>$c,'financial_account_id'=>$account,'direction'=>$direction,'transfer_group'=>$group,'created_by'=>auth()->id()]);
   }else{
    LedgerEntry::create([...$shared,'company_id'=>$c,'financial_account_id'=>$data['financial_account_id'],'direction'=>$data['direction'],'created_by'=>auth()->id()]);
   }
  });
  Audit::record('created','ledger_entries',null,'تسجيل حركة مالية');
  return back()->with('success','تم قيد الحركة المالية.');
 }
}
