<?php
namespace App\Support;

use App\Models\{Company,Contact,Lease,MaintenanceTicket,Property,Unit,User,Invoice,WorkerTask,OperationalAlert};
use App\Services\Audit;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Isolated, tenant-scoped operations contract. No unconstrained SQL or LLM-generated queries. */
final class AgentOperations
{
    const C = 2;
    const STAFF = ['company_admin','manager','agent','viewer','accountant'];
    const TTL = 86400;
    const CONV_TTL = 1800;
    const BASE = 'https://realestate.asabsoft.ai';
    public static function company(): Company {
        $c=Company::whereKey(self::C)->where('slug','omar-realestate')->where('is_active',true)->first();
        if (!$c) throw new RuntimeException('tenant unavailable');
        return $c;
    }
    private static function props() {return Property::where('company_id',self::C);}
    private static function units() {return Unit::where('company_id',self::C)->whereIn('property_id',self::props()->select('id'));}
    private static function leases() {return Lease::where('company_id',self::C)->whereIn('unit_id',self::units()->select('id'));}
    private static function tenantLeases(int $id) {return self::leases()->current()->where('contact_id',$id);}
    public static function principal(string $role,int $id) {
        if ($role==='staff') return User::where('company_id',self::C)->where('is_active',true)->whereIn('role',self::STAFF)->find($id);
        if (!in_array($role,['tenant','owner'],true)) return null;
        $c=Contact::where('company_id',self::C)->find($id);
        if (!$c) return null;
        if ($role==='owner' && self::props()->where('owner_contact_id',$id)->exists()) return $c;
        if ($role==='tenant' && self::tenantLeases($id)->exists()) return $c;
        return null;
    }
    public static function choices(): array {
        self::company();
        return [
            'staff'=>User::where('company_id',self::C)->where('is_active',true)->whereIn('role',self::STAFF)->orderBy('id')->limit(1000)->get(['id','name','role']),
            'owner'=>Contact::where('company_id',self::C)->whereIn('id',self::props()->whereNotNull('owner_contact_id')->select('owner_contact_id'))->orderBy('id')->limit(1000)->get(['id','name']),
            'tenant'=>Contact::where('company_id',self::C)->whereIn('id',self::leases()->current()->select('contact_id'))->orderBy('id')->limit(1000)->get(['id','name']),
        ];
    }
    private static function directory(): string {
        $dir=storage_path('app/private/asab-agent-operations');
        if (!is_dir($dir) || is_link($dir)) throw new RuntimeException('operations storage unavailable');
        return $dir;
    }
    /** One persistent per-company lock; state atomically replaced, never stored in public storage. */
    public static function state(callable $fn) {
        $dir=self::directory();
        $lock=fopen($dir.'/lock','c+');
        if (!$lock || !flock($lock,LOCK_EX)) throw new RuntimeException('cannot lock operations');
        try {
            $file=$dir.'/state.json';
            $s=is_file($file)?json_decode(file_get_contents($file),true,32,JSON_THROW_ON_ERROR):['challenges'=>[],'links'=>[],'drafts'=>[],'receipts'=>[]];
            $s['staff_drafts']??=[];$s['staff_receipts']??=[];$s['conv_states']??=[];
            foreach (['challenges','links','drafts','receipts','staff_drafts','staff_receipts','conv_states'] as $k) {
                if (!isset($s[$k]) || !is_array($s[$k])) throw new RuntimeException('invalid operations state');
                foreach ($s[$k] as $idx=>$r) if (($r['expires']??0)<time()) unset($s[$k][$idx]);
            }
            $result=$fn($s);
            $tmp=tempnam($dir,'.ops-');
            if (!$tmp) throw new RuntimeException('cannot create state');
            try {
                chmod($tmp,0600);
                if (file_put_contents($tmp,json_encode($s,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false || !rename($tmp,$file))
                    throw new RuntimeException('cannot save state');
            } finally {if (is_file($tmp)) unlink($tmp);}
            return $result;
        } finally {flock($lock,LOCK_UN);fclose($lock);}
    }
    public static function challenge(string $actor): array {
        return self::state(function (&$s) use ($actor) {
            if (isset($s['links'][$actor])) return ['status'=>'already_linked'];
            foreach ($s['challenges'] as $k=>$a) if ($a['actor']===$actor) unset($s['challenges'][$k]);
            if (count($s['challenges'])>=500) return ['status'=>'busy'];
            $code=strtoupper(bin2hex(random_bytes(6)));
            $s['challenges'][hash('sha256',$code)]=['actor'=>$actor,'expires'=>time()+600];
            return ['status'=>'challenge','code'=>$code];
        });
    }
    public static function bind(string $code,string $role,int $id,int $admin,int $ttl=self::TTL): bool {
        self::company();
        if (!self::principal($role,$id)) return false;
        return self::state(function (&$s) use($code,$role,$id,$admin,$ttl) {
            $key=hash('sha256',strtoupper($code));
            $ch=$s['challenges'][$key]??null;
            if (!$ch || isset($s['links'][$ch['actor']]) || count($s['links'])>=1000) return false;
            $s['links'][$ch['actor']]=['role'=>$role,'id'=>$id,'approved_by'=>$admin,'expires'=>time()+max(30,min(self::TTL,$ttl))];
            unset($s['challenges'][$key],$s['drafts'][$ch['actor']],$s['receipts'][$ch['actor']],$s['staff_drafts'][$ch['actor']],$s['staff_receipts'][$ch['actor']]);
            return true;
        });
    }
    public static function revoke(string $actor): void {
        self::state(function (&$s) use($actor) {unset($s['links'][$actor],$s['drafts'][$actor],$s['receipts'][$actor],$s['staff_drafts'][$actor],$s['staff_receipts'][$actor],$s['conv_states'][$actor]); foreach ($s['challenges'] as $k=>$ch) if ($ch['actor']===$actor) unset($s['challenges'][$k]);});
    }

    /** Clear web-session conversational memory, flow slots and unconfirmed drafts for one principal only. */
    public static function resetConversation(string $actor): void {
        if (!preg_match('/\A[a-f0-9]{64}\z/D',$actor)) return;
        self::state(function (&$s) use($actor) {
            unset($s['conv_states'][$actor],$s['drafts'][$actor],$s['staff_drafts'][$actor]);
        });
    }
    public static function links(): array {return self::state(fn(&$s)=>$s['links']);}
    private static function scopes(array $link,$p): array {
        $role=$link['role'];$id=(int)$link['id'];
        $props=self::props();$units=self::units();$leases=self::leases();
        if ($role==='staff') {
            if (PropertyAccess::restricted($p)) $props->whereIn('id',PropertyAccess::grantedPropertyIds($p));
        } elseif ($role==='owner') {
            $props->where('owner_contact_id',$id);
        } else {
            $allowed=self::tenantLeases($id)->select('unit_id');
            $units->whereIn('id',$allowed);
            $props->whereIn('id',(clone $units)->select('property_id'));
            $leases->where('contact_id',$id)->current();
        }
        $units->whereIn('property_id',(clone $props)->select('id'));
        $leases->whereIn('unit_id',(clone $units)->select('id'));
        $tickets=MaintenanceTicket::where('company_id',self::C)->whereIn('property_id',(clone $props)->select('id'));
        if ($role==='tenant') $tickets->where('contact_id',$id)->whereIn('lease_id',(clone $leases)->select('id'))->whereIn('unit_id',(clone $units)->select('id'));
        else $tickets->where(fn($q)=>$q->whereNull('unit_id')->orWhereIn('unit_id',(clone $units)->select('id')));
        return [$props,$units,$leases,$tickets];
    }
    private static function allowed($p,string $role,string $module): bool {
        return $role!=='staff' || array_key_exists($module,ModuleRegistry::modulesForRole($p->role));
    }
    /** Match the locally inspected NotificationCenterController permissions without Workspace session state.
     * If the newer optional audience column exists, preserve its stronger admin-only isolation. */
    private static function scopeAlerts($q,$p,bool $hasAudience): void {
        if (!in_array($p->role,self::STAFF,true)) throw new RuntimeException('invalid alert role');
        if (in_array($p->role,['agent','viewer'],true)) $q->where('financial',false);
        if ($hasAudience && $p->role!=='company_admin') {
            $q->where(fn($a)=>$a->whereNull('audience')->orWhere('audience','!=','admin'));
        }
        if (PropertyAccess::restricted($p)) {
            $ids=PropertyAccess::grantedPropertyIds($p);
            $q->whereNotNull('property_id')->whereIn('property_id',$ids ?: [-1]);
        }
    }
    /** Redact confirmation codes, challenge codes and token-like strings before any monitoring write. */
    public static function redactForLog(string $text): string {
        $text=preg_replace('/((?:تأكيد|اكد|أكد|رمز|كود|الرمز|code|confirm)[^\d\n]{0,24})([0-9٠-٩]{6})/iu','$1[CODE]',$text)??$text;
        $text=preg_replace('/\b[A-Fa-f0-9]{12}\b/','[LINK_CODE]',$text)??$text;
        $text=preg_replace('/\b[A-Fa-f0-9]{64}\b/','[HASH]',$text)??$text;
        $text=preg_replace('/(?:Bearer\s+\S+|(?:api[_ -]?key|token|secret)\s*[:=]\s*\S+)/i','[REDACTED]',$text)??$text;
        return str_replace("\x00",'', $text);
    }

    private static function logInteraction(array $req,string $actor,array $s,?array $link,string $channel): array {
        if (!\Illuminate\Support\Facades\Schema::hasTable('agent_interactions')) return ['status'=>'skipped'];
        $states=['read_only','proposed','completed','cancelled','denied','failed'];
        $state=in_array($req['action_state']??'', $states, true) ? $req['action_state'] : 'read_only';
        $linked=$link?'linked':'unlinked';
        $userId=null;$roleLabel=null;
        if ($link && ($link['web']??false) && isset($link['id'])) {
            $linked='session_verified';$userId=(int)$link['id'];
            $roleLabel=User::where('company_id',self::C)->whereKey($userId)->value('role');
        } elseif ($link) {
            $roleLabel=(string)($link['role']??'');
            if ($link['role']==='staff') {
                $userId=(int)($link['id']??0);
                $roleLabel=(string)(User::where('company_id',self::C)->whereKey($userId)->value('role') ?? 'staff');
            }
        }
        $created=\App\Models\AgentInteraction::create([
            'company_id'=>self::C, 'channel'=>$channel,
            'conversation_id'=>'c'.substr($actor,0,14),
            'user_id'=>$userId, 'linked_status'=>$linked,
            'principal_role'=>mb_substr((string)$roleLabel,0,40) ?: null,
            'intent'=>mb_substr(self::redactForLog((string)($req['intent']??'general')),0,60),
            'message'=>mb_substr(self::redactForLog((string)($req['message']??'')),0,1200),
            'response'=>mb_substr(self::redactForLog((string)($req['response']??'')),0,2500),
            'action_state'=>$state,
            'action_status'=>isset($req['action_status'])?mb_substr(self::redactForLog((string)$req['action_status']),0,60):null,
            'record_ref'=>isset($req['record_ref'])?mb_substr(self::redactForLog((string)$req['record_ref']),0,120):null,
            'db_verified'=>($req['db_verified']??false)===true,
            'duration_ms'=>max(0,min(600000,(int)($req['duration_ms']??0))),
            'trace_id'=>mb_substr(preg_replace('/[^A-Za-z0-9_-]/','',(string)($req['trace_id']??'')),0,40),
            'created_at'=>now(), 'updated_at'=>now(),
        ]);
        if ($created->id % 97 === 0) {
            \App\Models\AgentInteraction::where('company_id',self::C)->where('created_at','<',now()->subDays(90))->delete();
        }
        return ['status'=>'ok'];
    }

    private static function webPrincipal(array $req,string $actor): ?User {
        $wu=$req['web_user']??null;
        if ($wu===null) return null;
        if (!is_int($wu)||$wu<1) return null;
        $expected=hash('sha256','asab-web-v23|company:'.self::C.'|user:'.$wu);
        if (!hash_equals($expected,$actor)) return null;
        $u=User::where('company_id',self::C)->where('is_active',true)->whereKey($wu)->first();
        if (!$u||!in_array($u->role,self::STAFF,true)) return null;
        return $u;
    }

    /** Never return personal identifiers, contract details for another tenant, or financial ledgers. */
    public static function execute(array $req): array {
        $actor=$req['actor']??'';$op=$req['op']??'';
        if (!is_string($actor)||!preg_match('/\A[a-f0-9]{64}\z/D',$actor)) throw new RuntimeException('invalid actor');
        $company=self::company();
        $channel=in_array($req['channel']??'', ['telegram','whatsapp','web'], true) ? $req['channel'] : 'telegram';
        $req['channel']=$channel;
        $webUser=self::webPrincipal($req,$actor);
        if (isset($req['web_user']) && $webUser===null) return ['status'=>'forbidden'];
        if ($webUser && in_array($op,['challenge','unlink'],true)) return ['status'=>'forbidden'];
        if ($op==='challenge') return self::challenge($actor);
        if ($op==='unlink') {self::revoke($actor);return ['status'=>'unlinked'];}
        return self::state(function (&$s) use($actor,$op,$req,$company,$webUser,$channel) {
            if ($op==='conv_load') return ['status'=>'ok','conv'=>$s['conv_states'][$actor]['data']??[]];
            if ($op==='conv_save') {
                $conv=$req['conv']??[];
                if (!is_array($conv)) return ['status'=>'invalid_action'];
                if ($conv===[]) { unset($s['conv_states'][$actor]); return ['status'=>'ok']; }
                try { $enc=json_encode($conv,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR); } catch (\Throwable) { return ['status'=>'invalid_action']; }
                if (strlen($enc)>11000) return ['status'=>'invalid_action'];
                if (count($s['conv_states'])>=1500 && !isset($s['conv_states'][$actor])) {
                    uasort($s['conv_states'],fn($a,$b)=>($a['expires']??0)<=>($b['expires']??0));
                    $s['conv_states']=array_slice($s['conv_states'],-1200,null,true);
                }
                $s['conv_states'][$actor]=['data'=>$conv,'expires'=>time()+self::CONV_TTL];
                return ['status'=>'ok'];
            }
            $link=$webUser ? ['role'=>'staff','id'=>(int)$webUser->id,'web'=>true,'expires'=>time()+3600] : ($s['links'][$actor]??null);
            if ($op==='interaction_log') return self::logInteraction($req,$actor,$s,$link,$channel);
            if (!$link || !($p=$webUser ?: self::principal($link['role'],(int)$link['id']))) return ['status'=>'not_linked'];
            $role=$link['role'];$id=(int)$link['id'];
            if (in_array($op,['staff_list','staff_prepare','staff_confirm','staff_cancel','staff_context','staff_lookup','staff_report'],true)) return AgentStaffActions::execute($s,$actor,$p,$role,$company,$req);
            if ($op==='status') return ['status'=>'ok','role'=>$role,'web'=>(bool)($link['web']??false),'user_role'=>$role==='staff'?(string)$p->role:null,'expires'=>$link['expires']];
            if ($op==='cancel') {unset($s['drafts'][$actor]);return ['status'=>'cancelled'];}
            [$props,$units,$leases,$tickets]=self::scopes($link,$p);
            if ($op==='occupancy') {
                if ($role==='tenant'||!self::allowed($p,$role,'units')) return ['status'=>'forbidden'];
                if (($req['type']??'')==='apartment') $units->where('type','apartment');
                $counts=[];
                foreach (['occupied','available','reserved','maintenance','inactive','unknown'] as $st) $counts[$st]=(clone $units)->occupancy($st)->count();
                return ['status'=>'ok','role'=>$role,'type'=>$req['type']??'','counts'=>$counts,'total'=>$units->count()];
            }
            if ($op==='leases') {
                if ($role==='staff'&&!in_array($p->role,['company_admin','manager','agent','viewer'],true)) return ['status'=>'forbidden'];
                $live=(clone $leases)->current();
                $total=(clone $live)->count();
                $end=(clone $live)->whereDate('ends_on','<=',today()->addDays(30))->count();
                return ['status'=>'ok','role'=>$role,'active'=>$total,'ending'=>$end,'end_date'=>$role==='tenant'?(clone $live)->min('ends_on'):null];
            }
            if ($op==='invoices') {
                if ($role==='staff'&&!in_array($p->role,['company_admin','manager','accountant'],true)) return ['status'=>'forbidden'];
                $q=Invoice::where('company_id',self::C)->whereIn('lease_id',(clone $leases)->select('id'))->whereIn('status',['unpaid','partially_paid']);
                if ($role==='tenant') $q->where('contact_id',$id);
                return ['status'=>'ok','role'=>$role,'open'=>(clone $q)->count(),'overdue'=>(clone $q)->whereDate('due_on','<',today())->count(),
                    'due_soon'=>(clone $q)->whereDate('due_on','>=',today())->whereDate('due_on','<=',today()->addDays(7))->count(),
                    'next_due'=>$role==='tenant'?(clone $q)->min('due_on'):null];
            }
            if ($op==='tasks') {
                if ($role!=='staff'||!in_array($p->role,['company_admin','manager','agent'],true)) return ['status'=>'forbidden'];
                $q=WorkerTask::where('company_id',self::C)->whereIn('property_id',(clone $props)->select('id'))->whereIn('status',['pending','in_progress']);
                return ['status'=>'ok','role'=>$role,'open'=>(clone $q)->count(),'overdue'=>(clone $q)->whereNotNull('due_on')->whereDate('due_on','<',today())->count(),
                    'today'=>(clone $q)->whereDate('due_on',today())->count()];
            }
            if ($op==='alerts') {
                if ($role!=='staff') return ['status'=>'forbidden'];
                $q=OperationalAlert::where('company_id',self::C)->where('status','active');
                self::scopeAlerts($q,$p,\Illuminate\Support\Facades\Schema::hasColumn('operational_alerts','audience'));
                return ['status'=>'ok','role'=>$role,'total'=>(clone $q)->count(),'critical'=>(clone $q)->whereIn('severity',['critical','high'])->count()];
            }
            if ($op==='maintenance') {
                if (!self::allowed($p,$role,'tickets')) return ['status'=>'forbidden'];
                $open=(clone $tickets)->whereIn('status',MaintenanceTicket::OPEN_STATUSES);
                $counts=[];
                foreach (MaintenanceTicket::OPEN_STATUSES as $st) $counts[$st]=(clone $open)->where('status',$st)->count();
                $overdue=(clone $open)->whereNotNull('due_on')->whereDate('due_on','<',today())->count();
                return ['status'=>'ok','role'=>$role,'counts'=>$counts,'open'=>$open->count(),'overdue'=>$overdue,
                    'recent'=>$role==='tenant'?(clone $tickets)->latest('id')->limit(5)->get(['reference','status'])->toArray():[]];
            }
            if (in_array($op,['draft','confirm'],true)) {
                if ($role!=='tenant') return ['status'=>'forbidden'];
                if (!$company->setting('maintenance_portal') || Subscriptions::readOnly($company) || License::restrictsWrites()) return ['status'=>'disabled'];
                $live=self::tenantLeases($id);
                if ($live->count()!==1) return ['status'=>'multiple_or_no_leases'];
                $lease=$live->with('unit')->first();
                if (!$lease||!$lease->unit||(int)$lease->unit->company_id!==self::C) return ['status'=>'forbidden'];
                if ($op==='draft') {
                    $description=trim((string)($req['description']??''));
                    if (mb_strlen($description)<4||mb_strlen($description)>900||preg_match('/[\x00-\x1F\x7F\x{2028}\x{2029}]/u',$description)) return ['status'=>'invalid_description'];
                    $token=bin2hex(random_bytes(16));$code=(string)random_int(100000,999999);
                    $s['drafts'][$actor]=['description'=>$description,'lease'=>(int)$lease->id,'key'=>$token,'code'=>$code,'expires'=>time()+600];
                    unset($s['receipts'][$actor]);
                    return ['status'=>'drafted','description'=>$description,'code'=>$code];
                }
                if (isset($s['receipts'][$actor]) && hash_equals($s['receipts'][$actor]['code'],(string)($req['code']??''))) {
                    if (!empty($s['receipts'][$actor]['ticket_id']) && MaintenanceTicket::where('company_id',self::C)->whereKey((int)$s['receipts'][$actor]['ticket_id'])->exists())
                        return ['status'=>'created','reference'=>$s['receipts'][$actor]['reference'],'ticket_id'=>(int)$s['receipts'][$actor]['ticket_id']];
                    return ['status'=>'error'];
                }
                $draft=$s['drafts'][$actor]??null;
                if (!$draft || $draft['lease']!==(int)$lease->id) return ['status'=>'no_draft'];
                if (!hash_equals($draft['code'],(string)($req['code']??''))) return ['status'=>'wrong_code'];
                // Durable idempotency marker within description; re-read on retry even if process crashed after commit.
                $marker='[ASAB-TG:'.$draft['key'].']';
                $desc=$draft['description']."\n".$marker;
                $ticket=DB::transaction(function () use ($lease,$id,$desc,$draft,$channel) {
                    $current=self::tenantLeases($id)->whereKey($lease->id)->lockForUpdate()->first();
                    if (!$current || (int)$current->unit_id!==(int)$lease->unit_id || !self::units()->whereKey($current->unit_id)->where('property_id',$lease->unit->property_id)->exists()) throw new RuntimeException('lease changed');
                    $existing=MaintenanceTicket::where('company_id',self::C)->where('lease_id',$lease->id)->where('contact_id',$id)->where('description',$desc)->first();
                    if ($existing) return $existing;
                    $ticket=MaintenanceTicket::create(['company_id'=>self::C,'property_id'=>$lease->unit->property_id,'unit_id'=>$lease->unit_id,
                        'contact_id'=>$id,'lease_id'=>$lease->id,'title'=>mb_substr($draft['description'],0,180),'description'=>$desc,
                        'priority'=>'medium','status'=>'open','source'=>'tenant','is_billable'=>false]);
                    Audit::record('created','tickets',$ticket->id,'بلاغ صيانة مؤكد من مستأجر مرتبط بالوكيل '.$ticket->reference,self::C,null,['channel'=>$channel]);
                    return $ticket;
                });
                $ref=(string)($ticket->reference?:$ticket->id);
                if (!MaintenanceTicket::where('company_id',self::C)->whereKey((int)$ticket->id)->where('lease_id',$lease->id)->exists()) {
                    return ['status'=>'error'];
                }
                $s['receipts'][$actor]=['reference'=>$ref,'ticket_id'=>(int)$ticket->id,'code'=>$draft['code'],'expires'=>time()+600];
                unset($s['drafts'][$actor]);
                return ['status'=>'created','reference'=>$ref,'ticket_id'=>(int)$ticket->id];
            }
            return ['status'=>'forbidden'];
        });
    }
}
