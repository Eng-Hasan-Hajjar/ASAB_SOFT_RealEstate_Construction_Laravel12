<?php
namespace App\Support;
use Illuminate\Support\Arr;
final class ModuleRegistry {
 // V11-F34: company-managed extra dropdown options are merged in (validation follows automatically).
 public static function all():array {return ReferenceLists::merge(config('modules',[]),auth()->check()?Workspace::companyId():null);}
 // V11-F30/F37: optional module groups that a company can switch off (data stays readable).
 public const OPTIONAL_GROUPS=['construction'=>['projects','tasks','expenses','contractors'],'crm'=>['leads']];
 public static function groupOf(string $module):?string {foreach(self::OPTIONAL_GROUPS as $g=>$mods) if(in_array($module,$mods,true)) return $g; return null;}
 public static function enabled(string $module):bool {$g=self::groupOf($module);if(!$g)return true;$c=Workspace::company();return !$c||($c->moduleEnabled($g)&&Subscriptions::moduleAllowed($c,$g));}
 public static function get(string $key):array { $definition=static::all()[$key] ?? null; abort_unless($definition,404); return $definition; }
 public static function modulesForRole(string $role):array {
  if ($role==='viewer') return static::all();
  if ($role==='accountant') return array_intersect_key(static::all(),array_flip(['properties','units','contacts','expenses','projects','knowledge']));
  return static::all();
 }
 public static function canWrite(string $role,string $module):bool {
  if (in_array($role,['company_admin','manager'],true)) return true;
  if ($role==='accountant') return $module==='expenses';
  if ($role==='agent') return in_array($module,['properties','units','contacts','tickets','leads','tasks'],true);
  return false;
 }
}
