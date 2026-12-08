<?php
namespace App\Http\Controllers;
use App\Support\Workspace;
use Illuminate\Routing\Controller;
abstract class CompanyBaseController extends Controller {
 protected function companyId():int {
  $id=Workspace::companyId(); abort_unless($id && Workspace::company()?->is_active,403,'لا توجد مساحة عمل مفعلة.');return (int)$id;
 }
 protected function role():string {return Workspace::role();}
 /** V11-P3: null when the user sees every property; otherwise the property ids they were granted. */
 protected function restrictedPropertyIds():?array {
  $u=auth()->user();
  return \App\Support\PropertyAccess::restricted($u) ? array_map('intval',\App\Support\PropertyAccess::grantedPropertyIds($u)) : null;
 }
 /** 404 (never 403, so nothing leaks) when a property-scoped user touches a record of another property. */
 protected function assertPropertyVisible(?int $propertyId):void {
  $ids=$this->restrictedPropertyIds();
  if($ids!==null) abort_unless($propertyId!==null && in_array((int)$propertyId,$ids,true),404);
 }
}
