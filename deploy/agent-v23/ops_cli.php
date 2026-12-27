<?php
if (PHP_SAPI!=='cli'||($argc!==2 && !($argc===3 && $argv[2]==='--digest'))) exit(2);
$root=$argv[1];chdir($root);
require $root.'/vendor/autoload.php';
$app=require $root.'/bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
try {
    require_once $root.'/app/Support/AgentStaffActions.php';
    if ($argc===3) {
        // Internal scheduler, not accepted in the socket RPC allow-list.
        $company=\App\Support\AgentOperations::company();
        $manager=\App\Models\User::where('company_id',2)->where('is_active',true)->whereIn('role',['company_admin','manager'])->orderBy('id')->get()->first(fn($u)=>!\App\Support\PropertyAccess::restricted($u));
        if (!$manager) throw new RuntimeException('no authorized manager');
        $report=\App\Support\AgentStaffActions::report($manager);
        if ($report['status']!=='staff_report') throw new RuntimeException('report forbidden');
        $report['generated_at']=time();
        $dir=storage_path('app/private/asab-agent-operations');
        if (!is_dir($dir)||is_link($dir)||is_link($dir.'/v22-digest.json')) throw new RuntimeException('unsafe digest path');
        $tmp=tempnam($dir,'.digest-');
        if (!$tmp) throw new RuntimeException('digest temp');
        try {
            chmod($tmp,0600);
            if (file_put_contents($tmp,json_encode($report,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))===false||!rename($tmp,$dir.'/v22-digest.json')) throw new RuntimeException('digest write failed');
        } finally {if (is_file($tmp)) unlink($tmp);}
        echo '{"status":"ok"}';exit;
    }
    $q=json_decode(stream_get_contents(STDIN,16385),true,16,JSON_THROW_ON_ERROR);
    if (!is_array($q)) exit(3);
    if (($q['op']??'')==='preflight') {
        \App\Support\AgentOperations::company();
        $required=['units'=>['id','company_id','property_id','type','status'],'properties'=>['id','company_id','owner_contact_id','name','city','district'],
             'contacts'=>['id','company_id','name'],'leases'=>['id','company_id','unit_id','contact_id','starts_on','ends_on','status'],
             'invoices'=>['id','company_id','lease_id','contact_id','status','due_on'],
             'worker_tasks'=>['id','company_id','property_id','status','due_on','worker_id','maintenance_ticket_id','title','task_type','priority','created_by','updated_by','completed_at','completed_by','updated_at'],
             'workers'=>['id','company_id','name','job_role','status'],
             'activity_logs'=>['id','company_id','user_id','entity_type','entity_id','summary','action','old_values','new_values'],
             'operational_alerts'=>['company_id','status','financial','property_id','severity'],
             'maintenance_tickets'=>['id','company_id','unit_id','property_id','contact_id','lease_id','reference','status','due_on','title','description','priority','source','is_billable','worker_id','assigned_to','responsible_worker_id','closed_at','updated_at'],
             'maintenance_ticket_events'=>['company_id','maintenance_ticket_id','user_id','event','from_status','to_status','note','created_at']];
        $missing=[];
        foreach($required as $table=>$cols) {
            $actual=\Illuminate\Support\Facades\Schema::hasTable($table)?\Illuminate\Support\Facades\Schema::getColumnListing($table):[];
            foreach($cols as $col) if (!in_array($col,$actual,true)) $missing[]=$table.'.'.$col;
        }
        if ($missing) {echo json_encode(['status'=>'schema_mismatch','missing'=>$missing],JSON_THROW_ON_ERROR);exit(4);}
        \App\Support\AgentOperations::choices(); // actual scoped DB queries, no output
        echo '{"status":"ok"}';exit;
    }
    // Installer-only CLI probes. These operations are NOT in the authenticated socket allow-list.
    if (($q['op']??'')==='dialog_probe_bind') {
        $manager=\App\Support\AgentOperations::choices()['staff']->first(fn($u)=>in_array($u->role,['company_admin','manager'],true));
        if (!$manager) {echo '{"status":"skip_no_staff"}';exit;}
        $property=\App\Models\Property::where('company_id',2)->orderBy('id')->first(['id','name']);
        $worker=\App\Models\Worker::where('company_id',2)->where('status','active')->orderBy('id')->first(['id','name']);
        if (!$property||!$worker) {echo '{"status":"skip_no_property_or_worker"}';exit;}
        $id='999001'.str_pad((string)random_int(1,999999999),9,'0',STR_PAD_LEFT);
        $actor=hash('sha256','demo-test-tg-'.$id);
        if (isset(\App\Support\AgentOperations::links()[$actor])) throw new RuntimeException('probe collision');
        $ch=\App\Support\AgentOperations::challenge($actor);
        if (($ch['status']??'')!=='challenge'||!\App\Support\AgentOperations::bind($ch['code'],'staff',(int)$manager->id,0,300)) throw new RuntimeException('probe bind');
        echo json_encode(['status'=>'ok','id'=>$id,'property'=>['id'=>(int)$property->id,'name'=>$property->name],'worker'=>['id'=>(int)$worker->id,'name'=>$worker->name]],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        exit;
    }
    if (($q['op']??'')==='dialog_probe_revoke') {
        $id=$q['id']??'';
        if (!is_string($id)||!preg_match('/\A999001[0-9]{9}\z/D',$id)) exit(3);
        $actor=hash('sha256','demo-test-tg-'.$id);
        $link=\App\Support\AgentOperations::links()[$actor]??null;
        if ($link && (($link['approved_by']??-1)!==0 || ($link['expires']??0)>time()+300)) exit(3);
        \App\Support\AgentOperations::revoke($actor);
        echo '{"status":"ok"}';exit;
    }
    if (($q['op']??'')==='role_probe') {
        $choices=\App\Support\AgentOperations::choices();$done=[];
        foreach (['staff','owner','tenant'] as $role) {
            $rows=$choices[$role];
            if ($role==='staff') $rows=$rows->filter(fn($u)=>in_array($u->role,['company_admin','manager'],true));
            $record=$rows->first();
            if (!$record) {$done[]=$role.':SKIP_NO_RECORD';continue;}
            $a=bin2hex(random_bytes(32));$b=bin2hex(random_bytes(32));
            $call=fn($op,$extra=[])=>\App\Support\AgentOperations::execute(['actor'=>$a,'op'=>$op]+$extra);
            $assert=function($ok){if (!$ok) throw new RuntimeException('role probe failed');};
            try {
                $assert($call('occupancy')['status']==='not_linked');
                $challenge=$call('challenge');
                $assert($challenge['status']==='challenge');
                $assert(\App\Support\AgentOperations::bind($challenge['code'],$role,(int)$record->id,0));
                $assert(!\App\Support\AgentOperations::bind($challenge['code'],$role,(int)$record->id,0));
                $assert($call('status')['role']===$role);
                $assert(\App\Support\AgentOperations::execute(['actor'=>$b,'op'=>'leases'])['status']==='not_linked');
                $assert($call('maintenance')['status']==='ok');
                $assert($call('leases')['status']==='ok');
                $assert($call('invoices')['status']==='ok');
                foreach(['properties','workers','tasks','tickets'] as $list) {
                    $r=$call('staff_list',['list'=>$list,'page'=>1]);
                    $assert($r['status']===($role==='staff'?'staff_list':'forbidden'));
                }
                $assert($call('staff_confirm',['code'=>'123456'])['status']===($role==='staff'?'staff_no_draft':'forbidden') || ($role==='staff' && $call('staff_confirm',['code'=>'123456'])['status']==='staff_disabled'));
                $assert($call('staff_report')['status']===($role==='staff'?'staff_report':'forbidden'));
                $assert($call('staff_context')['status']===($role==='staff'?'staff_context':'forbidden'));
                $assert($call('staff_lookup',['kind'=>'property','query'=>'#1','property'=>0])['status']===($role==='staff'?'staff_matches':'forbidden'));
                if ($role==='staff') {
                    $pr=$call('staff_list',['list'=>'properties','page'=>1]);$wr=$call('staff_list',['list'=>'workers','page'=>1]);
                    if (!empty($pr['items'])) {
                        $td=$call('staff_prepare',['action'=>'ticket_create','subject_type'=>'common_area','subject'=>(int)$pr['items'][0]['id'],'title'=>'اختبار مسودة فقط','due'=>'']);
                        $assert(in_array($td['status'],['staff_drafted','staff_disabled'],true));
                        if ($td['status']==='staff_drafted') {
                            $bad=$td['code']==='000000'?'000001':'000000';
                            $assert($call('staff_confirm',['code'=>$bad])['status']==='wrong_code');
                            $assert($call('staff_cancel')['status']==='staff_cancelled');
                            echo 'V22_LIVE_TICKET_DRAFT_CANCEL_OK ';
                        }
                    }
                    $tickets=$call('staff_list',['list'=>'tickets','page'=>1]);
                    if (!empty($tickets['items'])&&!empty($wr['items'])) {
                        $ticketId=(int)$tickets['items'][0]['id'];
                        $tm=$call('staff_lookup',['kind'=>'ticket','query'=>'#'.$ticketId,'property'=>0]);
                        $assert($tm['status']==='staff_matches'&&in_array($ticketId,array_column($tm['items'],'id'),true));
                        $candidate=$tickets['items'][0];
                        if (in_array($candidate['status'],['open','under_review','assigned'],true)) {
                            $td=$call('staff_prepare',['action'=>'ticket_assign','ticket'=>$ticketId,'worker'=>(int)$wr['items'][0]['id']]);
                            $assert(in_array($td['status'],['staff_drafted','staff_disabled'],true));
                            if ($td['status']==='staff_drafted') {
                                $bad=$td['code']==='000000'?'000001':'000000';
                                $assert($call('staff_confirm',['code'=>$bad])['status']==='wrong_code');
                                $assert($call('staff_cancel')['status']==='staff_cancelled');
                                echo 'V22_LIVE_TICKET_ASSIGN_DRAFT_CANCEL_OK ';
                            }
                        }
                    } else echo 'V22_LIVE_TICKET_ASSIGN_SKIP_NO_RECORD ';
                    if (!empty($pr['items'])&&!empty($wr['items'])) {
                        $pm=$call('staff_lookup',['kind'=>'property','query'=>(string)$pr['items'][0]['name'],'property'=>0]);
                        $wm=$call('staff_lookup',['kind'=>'worker','query'=>(string)$wr['items'][0]['name'],'property'=>0]);
                        $assert($pm['status']==='staff_matches'&&in_array((int)$pr['items'][0]['id'],array_column($pm['items'],'id'),true));
                        $assert($wm['status']==='staff_matches'&&in_array((int)$wr['items'][0]['id'],array_column($wm['items'],'id'),true));
                        echo 'V21_LIVE_NAME_LOOKUPS_OK ';
                        $d=$call('staff_prepare',['action'=>'create','subject_type'=>'property','subject'=>(int)$pr['items'][0]['id'],'worker'=>(int)$wr['items'][0]['id'],'title'=>'اختبار مسودة فقط','due'=>'']);
                        $assert(in_array($d['status'],['staff_drafted','staff_disabled'],true));
                        if ($d['status']==='staff_drafted') {
                            $bad=$d['code']==='000000'?'000001':'000000';
                            $assert($call('staff_confirm',['code'=>$bad])['status']==='wrong_code');
                            $assert($call('staff_cancel')['status']==='staff_cancelled');
                            echo 'V21_LIVE_STAFF_DRAFT_CANCEL_OK ';
                        }
                    } else echo 'V21_LIVE_STAFF_DRAFT_SKIP_NO_PROPERTY_OR_WORKER ';
                }
                $assert($call('tasks')['status']===($role==='staff'?'ok':'forbidden'));
                $assert($call('alerts')['status']===($role==='staff'?'ok':'forbidden'));
                $occupancy=$call('occupancy');
                $assert($occupancy['status']===($role==='tenant'?'forbidden':'ok'));
                if ($role==='owner') {
                    $expected=\App\Models\Unit::where('company_id',2)->whereIn('property_id',\App\Models\Property::where('company_id',2)->where('owner_contact_id',$record->id)->select('id'))->count();
                    $assert($occupancy['total']===$expected);
                }
                if ($role!=='tenant') $assert($call('draft',['description'=>'Synthetic'])['status']==='forbidden');
                // No synthetic business write: never submit a valid confirmation.
                if ($role==='tenant') {
                    $d=$call('draft',['description'=>'اختبار داخلي لن يتم إرساله']);
                    if ($d['status']==='drafted') {
                        $bad=$d['code']==='000000'?'000001':'000000';
                        $assert($call('confirm',['code'=>$bad])['status']==='wrong_code');
                        $assert($call('cancel')['status']==='cancelled');
                    } else $assert(in_array($d['status'],['disabled','multiple_or_no_leases'],true));
                }
                $done[]=$role.':OK';
            } finally {\App\Support\AgentOperations::revoke($a);}
        }
        echo 'V19_LIVE_ROLE_PROBE '.implode(' ',$done);exit;
    }
    echo json_encode(\App\Support\AgentOperations::execute($q),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {echo '{"status":"error"}';exit(5);}
