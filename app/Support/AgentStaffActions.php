<?php
namespace App\Support;

use App\Models\{ActivityLog,MaintenanceTicket,Property,Unit,User,Worker,WorkerTask};
use App\Services\Audit;
use Illuminate\Support\Facades\{Auth,DB};

/** Explicit allow-listed actions. No LLM-generated SQL or role claims. */
final class AgentStaffActions
{
    const C=2;
    public static function permitted($p,string $role): bool {
        return $role==='staff' && in_array($p->role,['company_admin','manager'],true);
    }
    public static function transition(string $from,string $to): bool {
        return in_array($to,match($from){'pending'=>['in_progress','done','cancelled'],'in_progress'=>['done','cancelled'],default=>[]},true);
    }
    public static function ticketTransition(string $from,string $to): bool {
        return in_array($to,match($from){
            'open'=>['under_review','cancelled'],
            'under_review'=>['cancelled'],
            'assigned'=>['in_progress','waiting','resolved','cancelled'],
            'in_progress'=>['waiting','resolved','cancelled'],
            'waiting'=>['in_progress','resolved','cancelled'],
            'resolved'=>['closed'],default=>[]},true);
    }
    public static function payload(array $r): ?array {
        $id=fn($k)=>isset($r[$k])&&is_int($r[$k])&&$r[$k]>0&&$r[$k]<=2147483647;
        $act=$r['action']??'';
        if ($act==='ticket_assign') {
            if (!$id('ticket')||!$id('worker')) return null;
            return ['action'=>$act,'ticket'=>$r['ticket'],'worker'=>$r['worker']];
        }
        if ($act==='ticket_update') {
            if (!$id('ticket')||!in_array($r['target']??'', ['under_review','in_progress','waiting','resolved','closed','cancelled'],true)) return null;
            return ['action'=>$act,'ticket'=>$r['ticket'],'target'=>$r['target']];
        }
        if ($act==='update') {
            if (!$id('task')||!in_array($r['target']??'', ['in_progress','done','cancelled'],true)) return null;
            return ['action'=>$act,'task'=>$r['task'],'target'=>$r['target']];
        }
        if ($act==='ticket_create') {
            if (!$id('subject')||($r['subject_type']??'')!=='common_area') return null;
        } elseif ($act!=='create'||!$id('worker')||!$id('subject')||!in_array($r['subject_type']??'', ['property','ticket'],true)) return null;
        $title=$r['title']??null;$date=$r['due']??'';
        if (!is_string($title)||mb_strlen(trim($title))<3||mb_strlen(trim($title))>190||preg_match('/[\p{C}\p{Zl}\p{Zp}]/u',$title)) return null;
        if (!is_string($date)) return null;
        if ($date!=='') {
            if (!preg_match('/\A(20\d\d)-(\d\d)-(\d\d)\z/D',$date,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1])) return null;
            if ($date<now('Asia/Riyadh')->toDateString()) return null;
        }
        if ($act==='ticket_create') return ['action'=>$act,'subject_type'=>'common_area','subject'=>$r['subject'],'title'=>trim($title),'due'=>$date];
        return ['action'=>'create','worker'=>$r['worker'],'subject_type'=>$r['subject_type'],'subject'=>$r['subject'],'title'=>trim($title),'due'=>$date];
    }
    private static function props($p) {
        return PropertyAccess::scopeProperties(Property::where('company_id',self::C),$p);
    }
    private static function workers() {return Worker::where('company_id',self::C)->where('status','active');}
    private static function tasks($p) {return WorkerTask::where('company_id',self::C)->whereIn('property_id',self::props($p)->select('id'));}
    private static function ticketScope($p) {
        $props=self::props($p);
        $units=Unit::where('company_id',self::C)->whereIn('property_id',(clone $props)->select('id'));
        return MaintenanceTicket::where('company_id',self::C)->whereIn('property_id',$props->select('id'))
            ->where(fn($q)=>$q->whereNull('unit_id')->orWhereIn('unit_id',$units->select('id')));
    }
    private static function tickets($p) {return self::ticketScope($p)->whereIn('status',MaintenanceTicket::OPEN_STATUSES);}
    public static function report($p): array {
        if (!self::permitted($p,'staff')||PropertyAccess::restricted($p)) return ['status'=>'forbidden'];
        $today=now('Asia/Riyadh')->toDateString();
        $tasks=self::tasks($p)->whereIn('status',['pending','in_progress']);
        $tickets=self::tickets($p);
        $count=function($q)use($today) {
            $over=(clone $q)->whereNotNull('due_on')->whereDate('due_on','<',$today);
            return ['open'=>(clone $q)->count(),'today'=>(clone $q)->whereDate('due_on',$today)->count(),
                'overdue'=>(clone $over)->count(),'overdue_ids'=>$over->orderBy('due_on')->orderBy('id')->limit(5)->pluck('id')->map(fn($id)=>(int)$id)->all()];
        };
        return ['status'=>'staff_report','date'=>$today,'tasks'=>$count($tasks),'tickets'=>$count($tickets),
            'unassigned'=>(clone $tickets)->whereNull('worker_id')->count(),'workers'=>self::workers()->count()];
    }
    private static function lists($p,array $r): array {
        $kind=$r['list']??'';$page=$r['page']??1;
        if (!is_int($page)||$page<1||$page>1000) return ['status'=>'invalid_action'];
        switch($kind) {
            case 'properties':$q=self::props($p);$cols=['id','name'];break;
            case 'workers':$q=self::workers();$cols=['id','name','job_role'];break;
            case 'tasks':$q=self::tasks($p)->whereIn('status',['pending','in_progress']);$cols=['id','property_id','worker_id','status','due_on'];break;
            case 'tickets':$q=self::tickets($p);$cols=['id','property_id','reference','status','worker_id','due_on'];break;
            default:return ['status'=>'invalid_action'];
        }
        $rows=$q->orderBy('id')->offset(($page-1)*10)->limit(11)->get($cols);
        $items=[];
        foreach($rows->take(10) as $row) {
            $item=[];
            foreach($cols as $col) {
                $v=$row->$col;
                if ($v instanceof \DateTimeInterface) $v=$v->format('Y-m-d');
                if (in_array($col,['name','reference'],true)) $v=mb_substr(preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u',' ',(string)$v),0,100);
                if ($col==='job_role') $v=Worker::ROLES[$v]??'عامل';
                $item[$col]=$v;
            }
            $items[]=$item;
        }
        return ['status'=>'staff_list','list'=>$kind,'page'=>$page,'more'=>$rows->count()>10,'items'=>$items];
    }
    // Normalization is for lookup only. No normalized or fuzzy string is written to the database.
    public static function lookupNorm(string $s): string {
        $s=mb_strtolower($s,'UTF-8');
        $s=strtr($s,['أ'=>'ا','إ'=>'ا','آ'=>'ا','ٱ'=>'ا','ى'=>'ي','ة'=>'ه','ؤ'=>'و','ئ'=>'ي','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9','۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','ـ'=>'']);
        $s=preg_replace('/\p{M}+/u','',$s);
        return trim(preg_replace('/[^\p{L}\p{N}]+/u',' ',$s));
    }
    private static function editDistance(string $a,string $b): int {
        $aa=mb_str_split($a);$bb=mb_str_split($b);$prev=range(0,count($bb));
        foreach($aa as $i=>$c) {
            $cur=[$i+1];
            foreach($bb as $j=>$d) $cur[]=min($cur[$j]+1,$prev[$j+1]+1,$prev[$j]+($c===$d?0:1));
            $prev=$cur;
        }
        return $prev[count($bb)];
    }
    public static function matchScore(string $query,string $label): int {
        $q=self::lookupNorm($query);$l=self::lookupNorm($label);
        if ($q===''||$l==='') return 0;
        if ($q===$l) return 100;
        // A numeric reference is NOT an internal database ID. Exact name token only.
        if (ctype_digit($q)) return in_array($q,explode(' ',$l),true)?90:0;
        if (mb_strlen($q)<3) return 0;
        if (str_contains(' '.$l.' ',' '.$q.' ')) return 85;
        $qw=explode(' ',$q);$lw=explode(' ',$l);
        // No "matching" a contradictory number with edit distance.
        $qn=array_values(array_filter($qw,'ctype_digit'));$ln=array_values(array_filter($lw,'ctype_digit'));
        if ($qn && array_diff($qn,$ln)) return 0;
        $over=count(array_intersect($qw,$lw));
        if ($over>=2 && $over===count($qw)) return 75;
        // Bounded Unicode typo tolerance; candidates are always confirmed, never auto-selected.
        if (mb_strlen($q)<=80 && mb_strlen($l)<=80 && mb_strlen($q)>=5) {
            $limit=max(1,min(3,(int)floor(mb_strlen($q)*0.20)));
            if (abs(mb_strlen($q)-mb_strlen($l))<=$limit) {
                $dist=self::editDistance($q,$l);
                if ($dist<=$limit) return 65-$dist;
            }
            foreach($lw as $w) if (mb_strlen($w)>=5 && abs(mb_strlen($q)-mb_strlen($w))<=1 && self::editDistance($q,$w)<=1) return 55;
        }
        $generic=['عقار','العقار','عماره','العماره','مبني','المبني','مجمع','برج','شقق','فيلا','الحارس','الفني','العامل'];
        $qa=array_values(array_diff($qw,$generic));$la=array_values(array_diff($lw,$generic));
        if ($qa && $la && !$qn && count($qa)<=4 && count($la)<=8) {
            $matched=0;
            foreach($qa as $a) {
                if (in_array($a,$la,true)) {$matched++;continue;}
                if (mb_strlen($a)<5 || mb_strlen($a)>60) continue;
                foreach($la as $b) {
                    if (mb_strlen($b)<5 || mb_strlen($b)>60) continue;
                    if (abs(mb_strlen($a)-mb_strlen($b))<=2 && self::editDistance($a,$b)<=min(2,(int)floor(mb_strlen($a)*0.3))) {$matched++;break;}
                }
            }
            if ($matched===count($qa)) return 45;
        }
        return 0;
    }
    public static function ticketMatchScore(string $query,string $title,string $reference): int {
        $q=self::lookupNorm($query);
        if ($q==='') return 0;
        if ($q===self::lookupNorm($reference)) return 100;
        return max(self::matchScore($query,$title),self::matchScore($query,$reference));
    }
    private static function displayName($v): string {
        return mb_substr(preg_replace('/[\p{C}\p{Zl}\p{Zp}]/u',' ',(string)$v),0,140);
    }
    private static function lookup($p,array $r): array {
        $kind=$r['kind']??'';$search=$r['query']??null;$property=$r['property']??0;
        if (!is_string($search)||mb_strlen(trim($search))<1||mb_strlen($search)>190||preg_match('/[\p{C}]/u',$search)||!is_int($property)||$property<0||$property>2147483647) return ['status'=>'invalid_action'];
        switch($kind) {
            case 'property':$q=self::props($p);$cols=['id','name','city','district'];$field='name';break;
            case 'worker':$q=self::workers();$cols=['id','name','job_role'];$field='name';break;
            case 'task':$q=self::tasks($p)->whereIn('status',['pending','in_progress']);$cols=['id','title','property_id','status'];$field='title';if ($property) $q->where('property_id',$property);break;
            case 'ticket':$q=self::ticketScope($p)->whereIn('status',array_merge(MaintenanceTicket::OPEN_STATUSES,['resolved']));$cols=['id','title','reference','property_id','status'];$field='title';break;
            default:return ['status'=>'invalid_action'];
        }
        if ($kind!=='task'&&$property) return ['status'=>'invalid_action'];
        // Explicit #ID only; a bare number is a label, never a row identifier.
        $id=null;
        if (preg_match('/\A#([1-9][0-9]{0,9})\z/D',trim($search),$m)) {
            if ((int)$m[1]>2147483647) return ['status'=>'invalid_action'];
            $id=(int)$m[1];$q->whereKey($id);
        }
        $rows=$q->orderBy('id')->limit(2001)->get($cols);
        if ($rows->count()>2000) return ['status'=>'staff_lookup_too_many'];
        $matches=[];
        foreach($rows as $row) {
            $label=self::displayName($row->$field);
            $score=$id!==null?100:($kind==='ticket'?self::ticketMatchScore($search,$label,(string)$row->reference):self::matchScore($search,$label));
            if (!$score) continue;
            $item=['id'=>(int)$row->id,'label'=>$label];
            if ($kind==='property') $item['detail']=self::displayName(implode('، ',array_filter([$row->city,$row->district])));
            if ($kind==='worker') $item['detail']=Worker::ROLES[$row->job_role]??'عامل';
            if ($kind==='task') {
                $item['detail']='عقار #'.$row->property_id.'، '.(WorkerTask::STATUS_LABELS[$row->status]??'غير محددة');
                $item['property_id']=(int)$row->property_id;
            }
            if ($kind==='ticket') $item['detail']=self::displayName($row->reference).'، عقار #'.$row->property_id.'، '.(MaintenanceTicket::statusLabels()[$row->status]??'غير محددة');
            $matches[]=['score'=>$score,'item'=>$item];
        }
        usort($matches,fn($a,$b)=>$b['score']<=>$a['score']?:$a['item']['id']<=>$b['item']['id']);
        // If a unique exact label exists, still require confirmation. If duplicated, show all top matches.
        $more=count($matches)>5;
        return ['status'=>'staff_matches','kind'=>$kind,'items'=>array_column(array_slice($matches,0,5),'item'),'more'=>$more];
    }
    /** Re-check every target; fingerprint task version or open ticket at confirmation. */
    private static function inspect($p,array $a,bool $lock=false): ?array {
        $first=fn($q)=>($lock?$q->lockForUpdate():$q)->first();
        if ($a['action']==='update') {
            $task=$first(self::tasks($p)->whereKey($a['task']));
            if (!$task||!self::transition($task->status,$a['target'])) return null;
            $snapshot=hash('sha256',json_encode($task->getRawOriginal(),JSON_THROW_ON_ERROR));
            return ['task'=>$task,'snapshot'=>$snapshot,'summary'=>'تحديث المهمة #'.$task->id.' «'.self::displayName($task->title).'» من '.WorkerTask::STATUS_LABELS[$task->status].' إلى '.WorkerTask::STATUS_LABELS[$a['target']]];
        }
        if (str_starts_with($a['action'],'ticket_')) {
            $act=$a['action'];
            if ($act==='ticket_create') {
                $prop=$first(self::props($p)->whereKey($a['subject']));
                if (!$prop) return null;
                return ['property'=>$prop,'snapshot'=>hash('sha256',json_encode($prop->getRawOriginal(),JSON_THROW_ON_ERROR)),
                    'summary'=>'إنشاء بلاغ صيانة في الأجزاء المشتركة فقط (دون وحدة أو عقد): «'.$a['title'].'» للعقار #'.$prop->id.' «'.self::displayName($prop->name).'»'.($a['due']?'، الموعد '.$a['due']:'، دون موعد محدد')];
            }
            $ticket=$first(self::ticketScope($p)->whereKey($a['ticket']));
            if (!$ticket) return null;
            $worker=null;$labels=MaintenanceTicket::statusLabels();
            if ($act==='ticket_assign') {
                if (!in_array($ticket->status,['open','under_review','assigned'],true)) return null;
                $worker=$first(self::workers()->whereKey($a['worker']));
                if (!$worker) return null;
                $summary='إسناد البلاغ';
                $suffix=' إلى العامل #'.$worker->id.' «'.self::displayName($worker->name).'» (المنفذ الحالي #'.($ticket->worker_id??'—').')';
            } else {
                if (!self::ticketTransition($ticket->status,$a['target'])) return null;
                $summary='تحديث البلاغ';
                $suffix=' من '.$labels[$ticket->status].' إلى '.$labels[$a['target']];
            }
            return ['ticket'=>$ticket,'worker'=>$worker,'snapshot'=>hash('sha256',json_encode([$ticket->getRawOriginal(),$worker?->getRawOriginal()],JSON_THROW_ON_ERROR)),
                'summary'=>$summary.' #'.$ticket->id.' «'.self::displayName($ticket->title).'» ('.self::displayName($ticket->reference).'، عقار #'.$ticket->property_id.')'.$suffix];
        }
        $worker=$first(self::workers()->whereKey($a['worker']));
        if (!$worker) return null;
        $ticket=null;$propertyId=$a['subject'];
        if ($a['subject_type']==='ticket') {
            $ticket=$first(self::tickets($p)->whereKey($propertyId));
            if (!$ticket) return null;
            $propertyId=(int)$ticket->property_id;
        }
        $prop=$first(self::props($p)->whereKey($propertyId));
        if (!$prop) return null;
        $snapshot=hash('sha256',json_encode([$prop->getRawOriginal(),$worker->getRawOriginal(),$ticket?->getRawOriginal()],JSON_THROW_ON_ERROR));
        return ['worker'=>$worker,'property'=>$prop,'ticket'=>$ticket,'snapshot'=>$snapshot,
            'summary'=>'إنشاء مهمة «'.$a['title'].'» للعقار #'.$prop->id.' «'.self::displayName($prop->name).'»، للفني #'.$worker->id.' «'.self::displayName($worker->name).'»'.($ticket?'، مرتبطة بالبلاغ #'.$ticket->id:'').($a['due']?'، الموعد '.$a['due']:'، دون موعد محدد')];
    }
    public static function execute(array &$s,string $actor,$p,string $role,$company,array $r): array {
        if (!self::permitted($p,$role)||PropertyAccess::restricted($p)) return ['status'=>'forbidden'];
        $op=$r['op'];
        if ($op==='staff_context') return ['status'=>'staff_context','today'=>now('Asia/Riyadh')->toDateString()];
        if ($op==='staff_lookup') return self::lookup($p,$r);
        if ($op==='staff_report') return self::report($p);
        if ($op==='staff_list') return self::lists($p,$r);
        if ($op==='staff_cancel') {unset($s['staff_drafts'][$actor]);return ['status'=>'staff_cancelled'];}
        if (Subscriptions::readOnly($company)||License::restrictsWrites()) return ['status'=>'staff_disabled'];
        if ($op==='staff_prepare') {
            $a=self::payload($r);
            if (!$a) return ['status'=>'invalid_action'];
            $info=self::inspect($p,$a);
            if (!$info) return ['status'=>'staff_target_invalid'];
            $code=(string)random_int(100000,999999);
            $s['staff_drafts'][$actor]=['payload'=>$a,'code'=>$code,'token'=>bin2hex(random_bytes(16)),'principal'=>(int)$p->id,'snapshot'=>$info['snapshot'],'expires'=>time()+600];
            unset($s['staff_receipts'][$actor]);
            return ['status'=>'staff_drafted','code'=>$code,'summary'=>$info['summary']];
        }
        if ($op!=='staff_confirm') return ['status'=>'forbidden'];
        $code=$r['code']??'';
        if (!is_string($code)||!preg_match('/\A[0-9]{6}\z/D',$code)) return ['status'=>'wrong_code'];
        $receipt=$s['staff_receipts'][$actor]??null;
        if ($receipt&&$receipt['principal']===(int)$p->id&&hash_equals($receipt['code'],$code)) return self::verifySavedResult($receipt['result']);
        $draft=$s['staff_drafts'][$actor]??null;
        if (!$draft||$draft['principal']!==(int)$p->id) return ['status'=>'staff_no_draft'];
        if (!hash_equals($draft['code'],$code)) return ['status'=>'wrong_code'];
        $a=$draft['payload'];$marker='[ASAB-TG:'.$draft['token'].']';
        $channel=in_array($r['channel']??'',['web','whatsapp','telegram'],true)?$r['channel']:'telegram';
        $result=DB::transaction(function () use($p,$a,$marker,$draft,$channel) {
            // Revalidate the actual active principal inside the write transaction.
            $current=User::where('company_id',self::C)->where('is_active',true)->whereKey($p->id)->lockForUpdate()->first();
            if (!$current||!self::permitted($current,'staff')||PropertyAccess::restricted($current)||Subscriptions::readOnly(AgentOperations::company())||License::restrictsWrites()) return ['status'=>'forbidden'];
            $isTicket=str_starts_with($a['action'],'ticket_');
            $entity=$isTicket?'tickets':'worker_tasks';
            $prior=ActivityLog::where('company_id',self::C)->where('user_id',$current->id)->where('entity_type',$entity)->where('summary',$marker)->first();
            if ($prior) return ['status'=>'staff_saved',($isTicket?'ticket':'task')=>(int)$prior->entity_id,'action'=>$a['action'],
                'target'=>$a['target']??($isTicket?($a['action']==='ticket_assign'?'assigned':'open'):'pending')];
            if (self::payload($a)!==$a) return ['status'=>'staff_target_invalid'];
            $info=self::inspect($current,$a,true);
            if (!$info||!hash_equals($draft['snapshot'],$info['snapshot'])) return ['status'=>'staff_target_invalid'];
            Auth::setUser($current);
            if ($isTicket) {
                if ($a['action']==='ticket_create') {
                    $t=MaintenanceTicket::create(['company_id'=>self::C,'property_id'=>$info['property']->id,
                        'unit_id'=>null,'contact_id'=>null,'lease_id'=>null,'title'=>$a['title'],'description'=>$a['title'],
                        'priority'=>'medium','status'=>'open','source'=>'staff','is_billable'=>false,'due_on'=>$a['due']?:null]);
                    $status='open';
                } else {
                    $t=$info['ticket'];$status=$a['action']==='ticket_assign'?'assigned':$a['target'];
                    $fields=['status'=>$status];
                    if ($a['action']==='ticket_assign') $fields['worker_id']=$info['worker']->id;
                    $t->update($fields);
                }
                Audit::record($a['action']==='ticket_create'?'created':'updated','tickets',$t->id,$marker,self::C,null,['status'=>$status,'channel'=>$channel]);
                return ['status'=>'staff_saved','ticket'=>(int)$t->id,'reference'=>self::displayName($t->reference),'action'=>$a['action'],'target'=>$status];
            }
            if ($a['action']==='create') {
                $t=WorkerTask::create(['company_id'=>self::C,'property_id'=>$info['property']->id,'worker_id'=>$info['worker']->id,
                    'maintenance_ticket_id'=>$info['ticket']?->id,'title'=>$a['title'],'task_type'=>$info['ticket']?'maintenance':'general','priority'=>'medium',
                    'due_on'=>$a['due']?:null,'status'=>'pending','created_by'=>$current->id]);
                $status='pending';
            } else {
                $t=$info['task'];$status=$a['target'];
                $t->update(['status'=>$status,'updated_by'=>$current->id,'completed_at'=>$status==='done'?now():null,'completed_by'=>$status==='done'?$current->id:null]);
            }
            Audit::record($a['action']==='create'?'created':'updated','worker_tasks',$t->id,$marker,self::C,null,['status'=>$status,'channel'=>$channel]);
            return ['status'=>'staff_saved','task'=>(int)$t->id,'action'=>$a['action'],'target'=>$status];
        });
        if ($result['status']==='staff_saved') {
            $result=self::verifySavedResult($result);
            if (($result['status']??'')!=='staff_saved') { unset($s['staff_drafts'][$actor]); return $result; }
            $s['staff_receipts'][$actor]=['principal'=>(int)$p->id,'code'=>$code,'result'=>$result,'expires'=>time()+600];
        }
        unset($s['staff_drafts'][$actor]);
        return $result;
    }

    /** Independent post-transaction DB check: never report a write as saved unless the company-scoped row exists. */
    private static function verifySavedResult(array $res): array {
        $cid=self::C;
        if (!empty($res['ticket'])) {
            $q=MaintenanceTicket::where('company_id',$cid)->whereKey((int)$res['ticket']);
            if (!empty($res['target']) && $q->where('status',$res['target'])->doesntExist()) return ['status'=>'error'];
            if ($q->doesntExist()) return ['status'=>'error'];
            $res['db_verified']=true;
            return $res;
        }
        if (!empty($res['task'])) {
            $q=WorkerTask::where('company_id',$cid)->whereKey((int)$res['task']);
            if (!empty($res['target']) && $q->where('status',$res['target'])->doesntExist()) return ['status'=>'error'];
            if ($q->doesntExist()) return ['status'=>'error'];
            $res['db_verified']=true;
            return $res;
        }
        return ['status'=>'error'];
    }
}
