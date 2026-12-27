<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Services\Audit;
use App\Support\{AgentPublicKnowledge as Knowledge, Workspace};
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use InvalidArgumentException;

final class AgentPublicKnowledgeController extends Controller
{
    private const PREVIEW = 'asab.v18b.public_knowledge_preview';
    private function authorizeCompany(Request $request): int
    {
        $u=$request->user();
        abort_unless($u && in_array($u->role,['company_admin','manager'],true) && (int)$u->company_id===2 && $u->is_active && !Workspace::acting(),403);
        $c=Company::query()->whereKey(2)->first();
        abort_unless($c && Knowledge::permitted($u->role,(int)$u->company_id,(bool)$u->is_active,(string)$c->slug,(bool)$c->is_active,Workspace::acting()),403);
        return (int)$u->id;
    }
    private function previewFor(Request $request,int $uid): ?array
    {
        $p=$request->session()->get(self::PREVIEW);
        if (!is_array($p) || ($p['user']??null)!==$uid || ($p['company']??null)!==2 || ($p['expires']??0)<time()) {
            $request->session()->forget(self::PREVIEW);
            return null;
        }
        return $p;
    }
    public function index(Request $request)
    {
        $uid=$this->authorizeCompany($request);
        $publication=Knowledge::publication();
        $baseline=Knowledge::baseline();
        $preview=$this->previewFor($request,$uid);
        $status=Knowledge::status();
        return response()->view('agent-knowledge.index',compact('publication','baseline','preview','status'))->header('Cache-Control','private, no-store');
    }
    public function preview(Request $request)
    {
        $uid=$this->authorizeCompany($request);
        $request->session()->forget(self::PREVIEW);
        $request->validate(['knowledge_file'=>['required','file','max:300']]);
        $file=$request->file('knowledge_file');
        try {
            $raw=file_get_contents($file->getRealPath(),false,null,0,Knowledge::MAX_BYTES+1);
            if ($raw===false) throw new InvalidArgumentException('تعذرت قراءة الملف.');
            $doc=Knowledge::parse($raw);
            $current=Knowledge::publication();
            $request->session()->put(self::PREVIEW,[
                'user'=>$uid,'company'=>2,'expires'=>time()+900,'nonce'=>bin2hex(random_bytes(16)),
                'base'=>$current['revision']??null,'doc'=>$doc,
            ]);
        } catch (InvalidArgumentException $e) {
            return redirect()->route('agent-knowledge.index')->withErrors(['knowledge_file'=>$e->getMessage()]);
        }
        return redirect()->route('agent-knowledge.index');
    }
    public function publish(Request $request)
    {
        $uid=$this->authorizeCompany($request);
        $p=$this->previewFor($request,$uid);
        if (!$p || !is_string($request->input('preview_nonce')) || !hash_equals($p['nonce'],$request->input('preview_nonce')) || $request->input('confirm_public')!=='1') {
            return redirect()->route('agent-knowledge.index')->withErrors(['publish'=>'المعاينة منتهية أو لم يتم تأكيد النشر العام.']);
        }
        try {
            Knowledge::publish($p['doc'],$uid,$p['base'],function(string $revision,int $count){
                Audit::record('public_knowledge_publish_requested','agent_public_knowledge',null,
                    'طلب نشر معرفة عامة للوكيل — '.$count.' معلومة — '.$revision,2);
            });
        } catch (InvalidArgumentException $e) {
            $request->session()->forget(self::PREVIEW);
            return redirect()->route('agent-knowledge.index')->withErrors(['publish'=>$e->getMessage()]);
        }
        $request->session()->forget(self::PREVIEW);
        return redirect()->route('agent-knowledge.index')->with('success','تم اعتماد الملف وإرساله للمزامنة. انتظر ظهور حالة «تمت المزامنة».');
    }
    public function download(Request $request)
    {
        $this->authorizeCompany($request);
        $p=Knowledge::publication();
        $doc=$p['knowledge']??Knowledge::baseline();
        return response(Knowledge::encode($doc),200,[
            'Content-Type'=>'application/json; charset=utf-8',
            'Content-Disposition'=>'attachment; filename="aswar-public-knowledge.json"',
            'Cache-Control'=>'private, no-store',
        ]);
    }
}
