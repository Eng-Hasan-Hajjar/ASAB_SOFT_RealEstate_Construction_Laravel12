<?php
namespace App\Support;
use App\Models\{Company,SupportAccessGrant};

/**
 * Current tenant context.
 *
 * V11 Phase 3 (F77/F89): the platform owner no longer "acts" inside a company just because a
 * session key says so. Acting requires a SupportAccessGrant that the company's own admin approved,
 * that is unexpired and unrevoked, and that matches the company in the session. A read-only grant
 * makes the owner a `viewer` (the app's existing read-only role); a full grant makes them
 * company_admin — exactly the scope the customer approved.
 */
final class Workspace {
 private const CACHE='v11.workspace.grant';

 public static function grant():?SupportAccessGrant {
  if(!auth()->check() || !auth()->user()->isPlatformOwner() || !session()->has('platform_company_id') || !session()->has('support_grant_id')) return null;
  // Cached on the CURRENT REQUEST only (never on the container, which outlives requests in tests and
  // long-running workers): a revocation must take effect on the very next request.
  $attrs=request()->attributes;$key=self::CACHE.'.'.session('support_grant_id');
  if($attrs->has($key)) return $attrs->get($key);
  $g=SupportAccessGrant::whereKey((int)session('support_grant_id'))->where('company_id',(int)session('platform_company_id'))->first();
  $g=$g && $g->isUsable() ? $g : null;
  $attrs->set($key,$g);
  return $g;
 }
 public static function forgetGrantCache():void { if(session()->has('support_grant_id')) request()->attributes->remove(self::CACHE.'.'.session('support_grant_id')); }
 public static function acting():bool { return self::grant()!==null; }
 public static function companyId():?int { return self::acting() ? (int)session('platform_company_id') : auth()->user()?->company_id; }
 public static function company():?Company {return self::companyId()?Company::find(self::companyId()):null;}
 public static function role():string {
  if(self::acting()) return self::grant()->scope==='full'?'company_admin':'viewer';
  return auth()->user()?->role??'guest';
 }
 public static function ownerHome():bool {return auth()->check()&&auth()->user()->isPlatformOwner()&&!self::acting();}
}
