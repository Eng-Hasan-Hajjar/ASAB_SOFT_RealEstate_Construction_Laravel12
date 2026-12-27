<?php
namespace App\Http\Controllers;
use App\Support\{AgentOperations as Ops,Workspace};
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

final class AgentOperationsController extends Controller
{
    private function admin(Request $r): int {
        $u=$r->user();
        abort_unless($u && in_array($u->role,['company_admin','manager'],true) && (int)$u->company_id===2 && $u->is_active && !Workspace::acting(),403);
        Ops::company();
        return (int)$u->id;
    }
    public function index(Request $r) {
        $this->admin($r);
        $choices=Ops::choices();$links=Ops::links();$enabled=(bool)Ops::company()->setting('maintenance_portal');
        return response()->view('agent-operations.index',compact('choices','links','enabled'))->header('Cache-Control','private, no-store');
    }
    public function bind(Request $r) {
        $uid=$this->admin($r);
        $v=$r->validate(['code'=>['required','regex:/\A[A-Fa-f0-9]{12}\z/D'],'principal'=>['required','regex:/\A(staff|tenant|owner):[1-9][0-9]{0,15}\z/D'],'verified'=>['required','accepted']]);
        [$role,$id]=explode(':',$v['principal'],2);
        if (!Ops::bind($v['code'],$role,(int)$id,$uid)) return back()->withErrors(['code'=>'الرمز منتهٍ أو مستخدم أو السجل غير مؤهل.']);
        Audit::record('agent_link_approved','agent_operations',(int)$id,'اعتماد ربط قناة موثقة بالدور '.$role,2);
        return back()->with('success','تم الربط لمدة 24 ساعة.');
    }
    public function revoke(Request $r) {
        $this->admin($r);
        $v=$r->validate(['binding'=>['required','regex:/\A[a-f0-9]{64}\z/D']]);
        Ops::revoke($v['binding']);
        Audit::record('agent_link_revoked','agent_operations',null,'إلغاء ربط قناة للوكيل',2);
        return back()->with('success','تم إلغاء الربط.');
    }
}
