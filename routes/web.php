<?php
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AsabImportedHistoryController;
use App\Http\Controllers\{AuthController,DashboardController,ModuleController,LeaseController,InvoiceController,AssistantController,PlatformController,StaffController,ProfileController,PublicPropertyController,MarketplaceController,FinanceController,ReportsController,ReservationController,ImportController,BillingController,UtilityMeterController};

// Public website — only explicitly published properties and available listed units.
Route::get('/',[PublicPropertyController::class,'home'])->name('public.home');
Route::get('/properties',[PublicPropertyController::class,'index'])->name('public.catalogue');
Route::get('/properties/{property}',[PublicPropertyController::class,'show'])->whereNumber('property')->name('public.property');
Route::post('/properties/{property}/inquire',[PublicPropertyController::class,'inquire'])->whereNumber('property')->middleware('throttle:5,1')->name('public.inquire');
// V11-F27 — tenant maintenance request by phone (off by default; enabled per company in Settings).
Route::get('/c/{slug}/maintenance',[\App\Http\Controllers\MaintenancePortalController::class,'show'])->where('slug','[A-Za-z0-9\-_]+')->name('maintenance.portal');
Route::post('/c/{slug}/maintenance/verify',[\App\Http\Controllers\MaintenancePortalController::class,'verify'])->where('slug','[A-Za-z0-9\-_]+')->middleware('throttle:10,1')->name('maintenance.portal.verify');
Route::post('/c/{slug}/maintenance',[\App\Http\Controllers\MaintenancePortalController::class,'store'])->where('slug','[A-Za-z0-9\-_]+')->middleware('throttle:5,1')->name('maintenance.portal.store');
// V11-F84/F85 — second login step (session-bound, throttled).
Route::get('/login/mfa',[\App\Http\Controllers\MfaController::class,'challenge'])->name('mfa.challenge');
Route::post('/login/mfa',[\App\Http\Controllers\MfaController::class,'verify'])->middleware('throttle:5,1')->name('mfa.verify');
Route::middleware('guest')->group(function(){Route::get('/login',[AuthController::class,'create'])->name('login');Route::post('/login',[AuthController::class,'store'])->middleware('throttle:6,1')->name('login.store');});
Route::middleware('guest')->group(function(){
 Route::get('/reset-password/{token}',[\App\Http\Controllers\PasswordResetController::class,'show'])->name('password.reset');
 Route::post('/reset-password',[\App\Http\Controllers\PasswordResetController::class,'update'])->middleware('throttle:6,1')->name('password.update');
});
Route::middleware(['auth','active'])->group(function(){
 Route::post('/logout',[AuthController::class,'destroy'])->name('logout');
 Route::get('/profile/mfa',[\App\Http\Controllers\MfaController::class,'setup'])->name('mfa.setup');
 Route::post('/profile/mfa',[\App\Http\Controllers\MfaController::class,'enable'])->middleware('throttle:10,1')->name('mfa.enable');
 Route::delete('/profile/mfa',[\App\Http\Controllers\MfaController::class,'disable'])->middleware('throttle:10,1')->name('mfa.disable');
 Route::get('/profile',[ProfileController::class,'edit'])->name('profile.edit');Route::put('/profile',[ProfileController::class,'update'])->name('profile.update');
 Route::middleware('role:super_admin')->prefix('platform')->name('platform.')->group(function(){
  Route::get('/',[PlatformController::class,'index'])->name('index');
  Route::post('/companies',[PlatformController::class,'store'])->name('companies.store');
  Route::patch('/companies/{company}/toggle',[PlatformController::class,'toggle'])->name('companies.toggle');
  // V11 Phase 3 — entering requires a customer-approved support grant (F77–F80, F89).
  Route::post('/companies/{company}/support-requests',[PlatformController::class,'requestSupport'])->name('support.request');
  Route::post('/companies/{company}/enter',[PlatformController::class,'enter'])->name('enter');
  // V11 Phase 3 — plans & subscriptions (F62–F68, F90). Platform owner only.
  Route::post('/plans',[\App\Http\Controllers\PlatformSubscriptionController::class,'storePlan'])->name('plans.store');
  Route::put('/companies/{company}/subscription',[\App\Http\Controllers\PlatformSubscriptionController::class,'save'])->name('subscriptions.save');
  Route::post('/companies/{company}/subscription/renew',[\App\Http\Controllers\PlatformSubscriptionController::class,'renew'])->name('subscriptions.renew');
  Route::post('/companies/{company}/subscription/suspend',[\App\Http\Controllers\PlatformSubscriptionController::class,'suspend'])->name('subscriptions.suspend');
  Route::post('/companies/{company}/subscription/resume',[\App\Http\Controllers\PlatformSubscriptionController::class,'resume'])->name('subscriptions.resume');
  Route::post('/companies/{company}/subscription/cancel',[\App\Http\Controllers\PlatformSubscriptionController::class,'cancel'])->name('subscriptions.cancel');
  Route::post('/leave',[PlatformController::class,'leave'])->name('leave');
  // V10-F07 — backups are a platform-owner responsibility only.
  Route::post('/confirm-identity',[\App\Http\Controllers\MfaController::class,'confirm'])->middleware('throttle:10,1')->name('confirm');
  Route::post('/backups',[PlatformController::class,'runBackup'])->name('backups.run');
  Route::get('/backups/{name}/download',[PlatformController::class,'downloadBackup'])->name('backups.download');
 });
 // V13 — field portal for guards / technicians with a login: their assigned properties, tasks and tickets only.
 Route::middleware(['role:field_worker','subscription'])->prefix('field')->name('field.')->group(function(){
  Route::get('/',[\App\Http\Controllers\FieldWorkController::class,'index'])->name('index');
  Route::patch('/tasks/{task}',[\App\Http\Controllers\FieldWorkController::class,'updateTask'])->whereNumber('task')->name('tasks.update');
  Route::post('/tickets/{ticket}',[\App\Http\Controllers\FieldWorkController::class,'updateTicket'])->whereNumber('ticket')->middleware('throttle:30,1')->name('tickets.update');
  Route::post('/report',[\App\Http\Controllers\FieldWorkController::class,'report'])->middleware('throttle:10,1')->name('report');
 });
 Route::middleware(['role:company_admin,manager,agent,accountant,viewer','subscription'])->group(function(){
  Route::get('/property-explorer',[\App\Http\Controllers\PropertyExplorerController::class,'index'])->name('explorer.index');
  Route::get('/property-explorer/{property}',[\App\Http\Controllers\PropertyExplorerController::class,'show'])->whereNumber('property')->name('explorer.show');
  Route::get('/workspace-gallery/{image}',[\App\Http\Controllers\PropertyExplorerController::class,'image'])->whereNumber('image')->name('explorer.image');
  Route::get('/dashboard',[DashboardController::class,'index'])->name('dashboard');
  Route::get('/app-manifest.webmanifest',[\App\Http\Controllers\PwaController::class,'manifest'])->name('pwa.manifest');
  // V12 — read-only analytics, explainable internal insights and per-user operational alerts.
  Route::get('/analytics',[\App\Http\Controllers\AnalyticsController::class,'index'])->name('analytics.index');
  Route::get('/analytics/insights',[\App\Http\Controllers\AnalyticsController::class,'insights'])->name('analytics.insights');
  Route::middleware('role:company_admin,manager,accountant')->group(function(){
   Route::get('/analytics/finance',[\App\Http\Controllers\AnalyticsController::class,'finance'])->name('analytics.finance');
   Route::get('/analytics/collections',[\App\Http\Controllers\AnalyticsController::class,'collections'])->name('analytics.collections');
  });
  Route::get('/notifications',[\App\Http\Controllers\NotificationCenterController::class,'index'])->name('notifications.index');
  Route::post('/notifications/generate',[\App\Http\Controllers\NotificationCenterController::class,'generate'])->middleware(['role:company_admin','throttle:6,1'])->name('notifications.generate');
  Route::patch('/notifications/{alert}/read',[\App\Http\Controllers\NotificationCenterController::class,'read'])->whereNumber('alert')->name('notifications.read');
  Route::patch('/notifications/{alert}/unread',[\App\Http\Controllers\NotificationCenterController::class,'unread'])->whereNumber('alert')->name('notifications.unread');
  Route::patch('/notifications/{alert}/archive',[\App\Http\Controllers\NotificationCenterController::class,'archive'])->whereNumber('alert')->name('notifications.archive');
  Route::patch('/notifications/{alert}/unarchive',[\App\Http\Controllers\NotificationCenterController::class,'unarchive'])->whereNumber('alert')->name('notifications.unarchive');
  Route::get('/asab/history/rentals',[AsabImportedHistoryController::class,'rentals'])->name('asab.history.rentals');
  Route::middleware('role:company_admin,manager,accountant')->get('/asab/history/finance',[AsabImportedHistoryController::class,'finance'])->name('asab.history.finance');
  Route::middleware('role:company_admin,manager,accountant')->group(function(){
   Route::get('/asab/receipts/{receipt}',[\App\Http\Controllers\AsabReceiptReviewController::class,'show'])->whereNumber('receipt')->name('asab.receipts.show');
   Route::post('/asab/receipts/{receipt}',[\App\Http\Controllers\AsabReceiptReviewController::class,'post'])->whereNumber('receipt')->name('asab.receipts.post');
  });
  Route::get('/leases',[LeaseController::class,'index'])->name('leases.index');Route::get('/leases/create',[LeaseController::class,'create'])->name('leases.create');Route::post('/leases',[LeaseController::class,'store'])->name('leases.store');
  Route::get('/leases/{lease}',[LeaseController::class,'show'])->name('leases.show');Route::patch('/leases/{lease}/close',[LeaseController::class,'close'])->name('leases.close');
  Route::patch('/leases/{lease}/activate',[LeaseController::class,'activate'])->whereNumber('lease')->name('leases.activate');
  // V11 Phase 2 — lease payment schedule & explicit renewal.
  Route::post('/leases/{lease}/schedule',[LeaseController::class,'generateSchedule'])->whereNumber('lease')->name('leases.schedule.generate');
  Route::put('/leases/{lease}/schedule',[LeaseController::class,'updateSchedule'])->whereNumber('lease')->name('leases.schedule.update');
  Route::post('/leases/{lease}/installments/{installment}/invoice',[LeaseController::class,'issueInstallment'])->whereNumber('lease')->whereNumber('installment')->name('leases.installments.invoice');
  Route::post('/leases/{lease}/renew',[LeaseController::class,'renew'])->whereNumber('lease')->name('leases.renew');
  Route::get('/meters',[UtilityMeterController::class,'index'])->name('meters.index');
  Route::get('/meters/create',[UtilityMeterController::class,'create'])->name('meters.create');
  Route::post('/meters',[UtilityMeterController::class,'store'])->name('meters.store');
  Route::get('/meters/units/{unit}',[UtilityMeterController::class,'unit'])->whereNumber('unit')->name('meters.unit');
  Route::get('/meters/{meter}',[UtilityMeterController::class,'show'])->whereNumber('meter')->name('meters.show');
  Route::patch('/meters/{meter}',[UtilityMeterController::class,'update'])->whereNumber('meter')->name('meters.update');
  Route::post('/meters/{meter}/readings',[UtilityMeterController::class,'storeReading'])->whereNumber('meter')->name('meters.readings.store');
  Route::get('/finance',[FinanceController::class,'index'])->name('finance.index');
  Route::post('/finance/accounts',[FinanceController::class,'account'])->name('finance.accounts.store');
  Route::post('/finance/entries',[FinanceController::class,'entry'])->name('finance.entries.store');
  Route::get('/reports',[ReportsController::class,'index'])->name('reports.index');
  Route::get('/reports/export',[ReportsController::class,'export'])->name('reports.export');
  Route::get('/billing',[BillingController::class,'index'])->name('billing.index');
  Route::post('/billing/generate',[BillingController::class,'generate'])->name('billing.generate');
  Route::get('/reservations',[ReservationController::class,'index'])->name('reservations.index');
  Route::post('/reservations',[ReservationController::class,'store'])->name('reservations.store');
  Route::patch('/reservations/{reservation}/status',[ReservationController::class,'status'])->name('reservations.status');
  Route::post('/reservations/{reservation}/check-in',[ReservationController::class,'checkIn'])->whereNumber('reservation')->name('reservations.check-in');
  Route::post('/reservations/{reservation}/check-out',[ReservationController::class,'checkOut'])->whereNumber('reservation')->name('reservations.check-out');
  Route::middleware('role:company_admin,manager,accountant')->group(function(){
   Route::get('/imports',[ImportController::class,'index'])->name('imports.index');
   Route::post('/imports',[ImportController::class,'upload'])->name('imports.upload');
   Route::get('/imports/{batch}',[ImportController::class,'show'])->name('imports.show');
   Route::delete('/imports/{batch}',[ImportController::class,'delete'])->name('imports.delete');
  });
  // V11 Phase 1 — Quick Receipt (finance roles; role re-checked in the controller) and dropdown lookups.
  Route::middleware('role:company_admin,manager,accountant')->prefix('quick-receipt')->name('quick-receipt.')->group(function(){
   Route::get('/',[\App\Http\Controllers\QuickReceiptController::class,'index'])->name('index');
   Route::get('/search',[\App\Http\Controllers\QuickReceiptController::class,'search'])->middleware('throttle:120,1')->name('search');
   Route::get('/open-dues',[\App\Http\Controllers\QuickReceiptController::class,'openDues'])->middleware('throttle:120,1')->name('open-dues');
   Route::post('/',[\App\Http\Controllers\QuickReceiptController::class,'store'])->middleware('throttle:30,1')->name('store');
   Route::get('/{receipt}',[\App\Http\Controllers\QuickReceiptController::class,'show'])->whereNumber('receipt')->name('show');
   Route::post('/{receipt}/void',[\App\Http\Controllers\QuickReceiptController::class,'void'])->whereNumber('receipt')->name('void');
   Route::get('/{receipt}/preprinted',[\App\Http\Controllers\PrintTemplateController::class,'quickReceipt'])->whereNumber('receipt')->name('preprinted');
  });
  // V13 (meeting 2026-12-09) — direct receipt / disbursement vouchers, commissions, deposits (finance roles; re-checked in controllers).
  Route::middleware('role:company_admin,manager,accountant')->group(function(){
   Route::get('/vouchers',[\App\Http\Controllers\VoucherController::class,'index'])->name('vouchers.index');
   Route::get('/vouchers/{type}/create',[\App\Http\Controllers\VoucherController::class,'create'])->where('type','receipt|disbursement')->name('vouchers.create');
   Route::post('/vouchers/{type}',[\App\Http\Controllers\VoucherController::class,'store'])->where('type','receipt|disbursement')->middleware('throttle:30,1')->name('vouchers.store');
   Route::get('/vouchers/{voucher}',[\App\Http\Controllers\VoucherController::class,'show'])->whereNumber('voucher')->name('vouchers.show');
   Route::get('/vouchers/{voucher}/attachment',[\App\Http\Controllers\VoucherController::class,'attachment'])->whereNumber('voucher')->name('vouchers.attachment');
   Route::post('/vouchers/{voucher}/approve',[\App\Http\Controllers\VoucherController::class,'approve'])->whereNumber('voucher')->name('vouchers.approve');
   Route::post('/vouchers/{voucher}/reject',[\App\Http\Controllers\VoucherController::class,'reject'])->whereNumber('voucher')->name('vouchers.reject');
   Route::post('/vouchers/{voucher}/void',[\App\Http\Controllers\VoucherController::class,'void'])->whereNumber('voucher')->name('vouchers.void');
   Route::get('/commissions',[\App\Http\Controllers\CommissionDepositController::class,'commissions'])->name('commissions.index');
   Route::get('/commissions/create',[\App\Http\Controllers\CommissionDepositController::class,'createCommission'])->name('commissions.create');
   Route::post('/commissions',[\App\Http\Controllers\CommissionDepositController::class,'storeCommission'])->name('commissions.store');
   Route::get('/commissions/{commission}',[\App\Http\Controllers\CommissionDepositController::class,'showCommission'])->whereNumber('commission')->name('commissions.show');
   Route::post('/commissions/{commission}/cancel',[\App\Http\Controllers\CommissionDepositController::class,'cancelCommission'])->whereNumber('commission')->name('commissions.cancel');
   Route::get('/deposits',[\App\Http\Controllers\CommissionDepositController::class,'deposits'])->name('deposits.index');
   Route::get('/deposits/create',[\App\Http\Controllers\CommissionDepositController::class,'createDeposit'])->name('deposits.create');
   Route::post('/deposits',[\App\Http\Controllers\CommissionDepositController::class,'storeDeposit'])->name('deposits.store');
   Route::get('/deposits/{deposit}',[\App\Http\Controllers\CommissionDepositController::class,'showDeposit'])->whereNumber('deposit')->name('deposits.show');
   Route::post('/deposits/{deposit}/deductions',[\App\Http\Controllers\CommissionDepositController::class,'proposeDeduction'])->whereNumber('deposit')->name('deposits.deductions.propose');
   Route::post('/deposits/{deposit}/deductions/{deduction}',[\App\Http\Controllers\CommissionDepositController::class,'decideDeduction'])->whereNumber('deposit')->whereNumber('deduction')->name('deposits.deductions.decide');
   Route::post('/deposits/{deposit}/settle',[\App\Http\Controllers\CommissionDepositController::class,'settleDeposit'])->whereNumber('deposit')->name('deposits.settle');
   Route::get('/leases/{lease}/ejar-document',[\App\Http\Controllers\ContractTemplateController::class,'ejarDocument'])->whereNumber('lease')->name('leases.ejar.document');
  });
  // V13 — workers / guards / tasks (view for staff roles; writes re-checked in the controller).
  Route::get('/workers',[\App\Http\Controllers\WorkerController::class,'index'])->name('workers.index');
  Route::get('/workers/create',[\App\Http\Controllers\WorkerController::class,'create'])->name('workers.create');
  Route::post('/workers',[\App\Http\Controllers\WorkerController::class,'store'])->name('workers.store');
  Route::get('/workers/{worker}',[\App\Http\Controllers\WorkerController::class,'show'])->whereNumber('worker')->name('workers.show');
  Route::get('/workers/{worker}/edit',[\App\Http\Controllers\WorkerController::class,'edit'])->whereNumber('worker')->name('workers.edit');
  Route::put('/workers/{worker}',[\App\Http\Controllers\WorkerController::class,'update'])->whereNumber('worker')->name('workers.update');
  Route::post('/workers/{worker}/assignments',[\App\Http\Controllers\WorkerController::class,'assign'])->whereNumber('worker')->name('workers.assign');
  Route::patch('/workers/{worker}/assignments/{assignment}/end',[\App\Http\Controllers\WorkerController::class,'endAssignment'])->whereNumber('worker')->whereNumber('assignment')->name('workers.assignments.end');
  Route::get('/worker-tasks',[\App\Http\Controllers\WorkerController::class,'tasks'])->name('workers.tasks');
  Route::post('/worker-tasks',[\App\Http\Controllers\WorkerController::class,'storeTask'])->name('workers.tasks.store');
  Route::patch('/worker-tasks/{task}',[\App\Http\Controllers\WorkerController::class,'updateTask'])->whereNumber('task')->name('workers.tasks.update');
  // V13 — property / unit operations file (maintenance, vouchers, costs, meters, guards) with period filters.
  Route::get('/properties/{property}/operations',[\App\Http\Controllers\PropertyOperationsController::class,'property'])->whereNumber('property')->name('operations.property');
  Route::get('/units/{unit}/operations',[\App\Http\Controllers\PropertyOperationsController::class,'unit'])->whereNumber('unit')->name('operations.unit');
  // V13 — maintenance attachments.
  Route::post('/maintenance/{ticket}/attachments',[\App\Http\Controllers\MaintenanceController::class,'upload'])->whereNumber('ticket')->middleware('throttle:30,1')->name('maintenance.upload');
  Route::get('/maintenance/{ticket}/attachments/{attachment}',[\App\Http\Controllers\MaintenanceController::class,'attachment'])->whereNumber('ticket')->whereNumber('attachment')->name('maintenance.attachment');
  // V13 — versioned contract clause templates, lease clause snapshot and Ejar reference (management only).
  Route::middleware('role:company_admin,manager')->group(function(){
   Route::get('/settings/contracts',[\App\Http\Controllers\ContractTemplateController::class,'index'])->name('contracts.index');
   Route::get('/settings/contracts/create',[\App\Http\Controllers\ContractTemplateController::class,'create'])->name('contracts.create');
   Route::post('/settings/contracts',[\App\Http\Controllers\ContractTemplateController::class,'store'])->name('contracts.store');
   Route::get('/settings/contracts/{template}',[\App\Http\Controllers\ContractTemplateController::class,'show'])->whereNumber('template')->name('contracts.show');
   Route::get('/settings/contracts/{template}/edit',[\App\Http\Controllers\ContractTemplateController::class,'edit'])->whereNumber('template')->name('contracts.edit');
   Route::put('/settings/contracts/{template}',[\App\Http\Controllers\ContractTemplateController::class,'update'])->whereNumber('template')->name('contracts.update');
   Route::post('/settings/contracts/{template}/version',[\App\Http\Controllers\ContractTemplateController::class,'newVersion'])->whereNumber('template')->name('contracts.version');
   Route::post('/settings/contracts/{template}/transition',[\App\Http\Controllers\ContractTemplateController::class,'transition'])->whereNumber('template')->name('contracts.transition');
   Route::post('/leases/{lease}/clauses',[\App\Http\Controllers\ContractTemplateController::class,'freeze'])->whereNumber('lease')->name('leases.clauses.freeze');
   Route::post('/leases/{lease}/ejar',[\App\Http\Controllers\ContractTemplateController::class,'saveEjar'])->whereNumber('lease')->name('leases.ejar.save');
  });
  Route::get('/lookup/{type}',\App\Http\Controllers\LookupController::class)->where('type','properties|units|contacts|leases|accounts')->middleware('throttle:240,1')->name('lookup');
  // V11 Phase 2 — managed-property maintenance board.
  Route::get('/maintenance',[\App\Http\Controllers\MaintenanceController::class,'index'])->name('maintenance.index');
  Route::get('/maintenance/{ticket}',[\App\Http\Controllers\MaintenanceController::class,'show'])->whereNumber('ticket')->name('maintenance.show');
  Route::patch('/maintenance/{ticket}',[\App\Http\Controllers\MaintenanceController::class,'update'])->whereNumber('ticket')->name('maintenance.update');
  Route::get('/invoices',[InvoiceController::class,'index'])->name('invoices.index');Route::get('/invoices/create',[InvoiceController::class,'create'])->name('invoices.create');Route::post('/invoices',[InvoiceController::class,'store'])->name('invoices.store');
  Route::get('/invoices/{invoice}',[InvoiceController::class,'show'])->name('invoices.show');Route::post('/invoices/{invoice}/payments',[InvoiceController::class,'pay'])->name('invoices.pay');
  // V10-F03 — printable documents & reports (read-only projections; idempotent re-print).
  Route::prefix('documents')->name('documents.')->group(function(){
   Route::middleware('role:company_admin,manager,accountant')->group(function(){
    Route::get('/receipts/{payment}',[\App\Http\Controllers\DocumentsController::class,'receipt'])->whereNumber('payment')->name('receipt');
    Route::get('/receipts/{payment}/preprinted',[\App\Http\Controllers\PrintTemplateController::class,'payment'])->whereNumber('payment')->name('receipt.preprinted');
    Route::get('/vouchers/{entry}',[\App\Http\Controllers\DocumentsController::class,'voucher'])->whereNumber('entry')->name('voucher');
    Route::get('/statements/{contact}',[\App\Http\Controllers\DocumentsController::class,'statement'])->whereNumber('contact')->name('statement');
    Route::get('/leases/{lease}',[\App\Http\Controllers\DocumentsController::class,'lease'])->whereNumber('lease')->name('lease');
    Route::get('/invoices/{invoice}',[\App\Http\Controllers\DocumentsController::class,'invoice'])->whereNumber('invoice')->name('invoice');
   });
   Route::get('/properties/{property}',[\App\Http\Controllers\DocumentsController::class,'property'])->whereNumber('property')->name('property');
   Route::get('/units/{unit}',[\App\Http\Controllers\DocumentsController::class,'unit'])->whereNumber('unit')->name('unit');
   Route::get('/meters/{meter}',[\App\Http\Controllers\DocumentsController::class,'meter'])->whereNumber('meter')->name('meter');
  });
  // V10-F04/F06 — recycle bin & audit trail browser (management only, enforced server-side).
  Route::middleware('role:company_admin,manager')->group(function(){
   Route::get('/activity-log',[\App\Http\Controllers\ActivityLogController::class,'index'])->name('activity-log.index');
   Route::get('/trash',[\App\Http\Controllers\RecycleBinController::class,'index'])->name('trash.index');
   Route::post('/trash/{type}/{id}/restore',[\App\Http\Controllers\RecycleBinController::class,'restore'])->whereNumber('id')->name('trash.restore');
   Route::delete('/trash/{type}/{id}',[\App\Http\Controllers\RecycleBinController::class,'purge'])->whereNumber('id')->name('trash.purge');
  });
  // V11 Phase 2 — settings & definitions, print templates (roles re-checked in the controllers).
  Route::middleware('role:company_admin,manager')->group(function(){
   Route::get('/settings',[\App\Http\Controllers\SettingsController::class,'index'])->name('settings.index');
   Route::put('/settings/company',[\App\Http\Controllers\SettingsController::class,'updateCompany'])->name('settings.company');
   Route::put('/settings/modules',[\App\Http\Controllers\SettingsController::class,'updateModules'])->name('settings.modules');
   Route::post('/settings/payment-methods',[\App\Http\Controllers\SettingsController::class,'storeMethod'])->name('settings.methods.store');
   Route::put('/settings/payment-methods/{method}',[\App\Http\Controllers\SettingsController::class,'updateMethod'])->whereNumber('method')->name('settings.methods.update');
   Route::delete('/settings/payment-methods/{method}',[\App\Http\Controllers\SettingsController::class,'destroyMethod'])->whereNumber('method')->name('settings.methods.destroy');
   Route::post('/settings/reference-values',[\App\Http\Controllers\SettingsController::class,'storeValue'])->name('settings.values.store');
   Route::put('/settings/reference-values/{value}',[\App\Http\Controllers\SettingsController::class,'updateValue'])->whereNumber('value')->name('settings.values.update');
   Route::delete('/settings/reference-values/{value}',[\App\Http\Controllers\SettingsController::class,'destroyValue'])->whereNumber('value')->name('settings.values.destroy');
   Route::get('/settings/print-templates/new',[\App\Http\Controllers\PrintTemplateController::class,'edit'])->name('print-templates.create');
   Route::post('/settings/print-templates',[\App\Http\Controllers\PrintTemplateController::class,'store'])->name('print-templates.store');
   Route::get('/settings/print-templates/{template}',[\App\Http\Controllers\PrintTemplateController::class,'edit'])->whereNumber('template')->name('print-templates.edit');
   Route::put('/settings/print-templates/{template}',[\App\Http\Controllers\PrintTemplateController::class,'update'])->whereNumber('template')->name('print-templates.update');
   Route::delete('/settings/print-templates/{template}',[\App\Http\Controllers\PrintTemplateController::class,'destroy'])->whereNumber('template')->name('print-templates.destroy');
   Route::get('/settings/print-templates/{template}/calibrate',[\App\Http\Controllers\PrintTemplateController::class,'calibrate'])->whereNumber('template')->name('print-templates.calibrate');
  });
  Route::get('/settings/logo',[\App\Http\Controllers\SettingsController::class,'logo'])->name('settings.logo');
  // V11 Phase 3 — customer side of support access.
  Route::middleware('role:company_admin,manager')->group(function(){
   Route::get('/settings/support-access',[\App\Http\Controllers\SupportAccessController::class,'index'])->name('support-access.index');
   Route::post('/settings/support-access/{grant}/approve',[\App\Http\Controllers\SupportAccessController::class,'approve'])->whereNumber('grant')->name('support-access.approve');
   Route::post('/settings/support-access/{grant}/deny',[\App\Http\Controllers\SupportAccessController::class,'deny'])->whereNumber('grant')->name('support-access.deny');
   Route::post('/settings/support-access/{grant}/revoke',[\App\Http\Controllers\SupportAccessController::class,'revoke'])->whereNumber('grant')->name('support-access.revoke');
  });
  Route::middleware('role:company_admin,manager')->group(function(){Route::get('/staff',[StaffController::class,'index'])->name('staff.index');Route::post('/staff',[StaffController::class,'store'])->name('staff.store');Route::patch('/staff/{user}/toggle',[StaffController::class,'toggle'])->name('staff.toggle');
   Route::get('/staff/{user}/permissions',[StaffController::class,'permissions'])->whereNumber('user')->name('staff.permissions');
   Route::put('/staff/{user}/permissions',[StaffController::class,'updatePermissions'])->whereNumber('user')->name('staff.permissions.update');
  });
  Route::get('/listings',[MarketplaceController::class,'index'])->name('listings.index');
  Route::get('/listings/{property}/edit',[MarketplaceController::class,'edit'])->whereNumber('property')->name('listings.edit');
  Route::post('/listings/{property}/settings',[MarketplaceController::class,'save'])->whereNumber('property')->name('listings.save');
  Route::post('/listings/{property}/publish',[MarketplaceController::class,'toggle'])->whereNumber('property')->name('listings.toggle');
  Route::post('/listings/{property}/featured',[MarketplaceController::class,'feature'])->whereNumber('property')->name('listings.feature');
  Route::put('/listings/{property}/units/{unit}',[MarketplaceController::class,'unit'])->whereNumber('property')->whereNumber('unit')->name('listings.unit');
  Route::post('/listings/{property}/photos',[MarketplaceController::class,'upload'])->whereNumber('property')->name('listings.photo');
  Route::post('/listings/{property}/photos/{media}/cover',[MarketplaceController::class,'cover'])->whereNumber('property')->whereNumber('media')->name('listings.cover');
  Route::delete('/listings/{property}/photos/{media}',[MarketplaceController::class,'deleteImage'])->whereNumber('property')->whereNumber('media')->name('listings.photo.delete');
  Route::get('/inquiries',[MarketplaceController::class,'inquiries'])->name('inquiries.index');
  Route::patch('/inquiries/{inquiry}',[MarketplaceController::class,'inquiryUpdate'])->whereNumber('inquiry')->name('inquiries.update');
  Route::get('/manage/{module}',[ModuleController::class,'index'])->name('modules.index');
  Route::get('/manage/{module}/create',[ModuleController::class,'create'])->name('modules.create');
  Route::post('/manage/{module}',[ModuleController::class,'store'])->name('modules.store');
  Route::get('/manage/{module}/{id}/preview',[ModuleController::class,'preview'])->whereNumber('id')->name('modules.preview');
  Route::get('/manage/{module}/{id}',[ModuleController::class,'show'])->whereNumber('id')->name('modules.show');
  Route::get('/manage/{module}/{id}/edit',[ModuleController::class,'edit'])->whereNumber('id')->name('modules.edit');
  Route::put('/manage/{module}/{id}',[ModuleController::class,'update'])->whereNumber('id')->name('modules.update');
  Route::delete('/manage/{module}/{id}',[ModuleController::class,'destroy'])->whereNumber('id')->name('modules.destroy');
 });
 // Client operational delivery upgrade (server-side role and company/property scope enforced in controllers too).
 Route::middleware(['role:company_admin,manager,agent,accountant,viewer','subscription'])->group(function(){
  Route::get('/property-units',[\App\Http\Controllers\UnitWorkspaceController::class,'grid'])->name('property-units.index');
  Route::get('/units-workspace/{unit}',[\App\Http\Controllers\UnitWorkspaceController::class,'unit'])->whereNumber('unit')->name('unit-workspace.show');
  Route::get('/unit-statements/{unit}',fn(int $unit)=>redirect()->route('unit-workspace.show',['unit'=>$unit,'tab'=>'statement']))->whereNumber('unit')->name('unit-statements.show');
  Route::get('/maintenance-costs',[\App\Http\Controllers\MaintenanceCostRegisterController::class,'index'])->middleware('role:company_admin,manager,agent,accountant')->name('maintenance-costs.index');
  Route::post('/maintenance-costs',[\App\Http\Controllers\MaintenanceCostRegisterController::class,'store'])->middleware('role:company_admin,manager,agent')->name('maintenance-costs.store');
  Route::middleware('role:company_admin,manager,accountant')->prefix('handover')->name('handover.')->group(function(){
   Route::get('/',[\App\Http\Controllers\FinancialHandoverController::class,'index'])->name('index');
   Route::post('/batches',[\App\Http\Controllers\FinancialHandoverController::class,'store'])->name('store');
   Route::get('/batches/{batch}',[\App\Http\Controllers\FinancialHandoverController::class,'show'])->whereNumber('batch')->name('show');
   Route::post('/batches/{batch}/confirm',[\App\Http\Controllers\FinancialHandoverController::class,'confirm'])->whereNumber('batch')->name('confirm');
   Route::get('/batches/{batch}/pdf',[\App\Http\Controllers\FinancialHandoverController::class,'pdf'])->whereNumber('batch')->name('pdf');
   Route::get('/batches/{batch}/export',[\App\Http\Controllers\FinancialHandoverController::class,'export'])->whereNumber('batch')->name('export');
  });
 });
 Route::patch('/finance/accounts/{account}/responsible',[\App\Http\Controllers\FinanceController::class,'accountResponsible'])->whereNumber('account')->middleware('role:company_admin,manager')->name('finance.accounts.responsible');
});

// V18b/V23 customer agent knowledge, verified channel account linking, and protected conversation monitoring.
Route::middleware(['auth','active','role:company_admin,manager','subscription'])
 ->prefix('agent-knowledge')->name('agent-knowledge.')->group(function(){
    Route::get('/',[\App\Http\Controllers\AgentPublicKnowledgeController::class,'index'])->name('index');
    Route::get('/download',[\App\Http\Controllers\AgentPublicKnowledgeController::class,'download'])->name('download');
    Route::post('/preview',[\App\Http\Controllers\AgentPublicKnowledgeController::class,'preview'])->middleware('throttle:10,1')->name('preview');
    Route::post('/publish',[\App\Http\Controllers\AgentPublicKnowledgeController::class,'publish'])->middleware('throttle:6,1')->name('publish');
 });
Route::middleware(['auth','active','role:company_admin,manager','subscription'])
 ->prefix('agent-operations')->name('agent-operations.')->group(function(){
    Route::get('/',[\App\Http\Controllers\AgentOperationsController::class,'index'])->name('index');
    Route::post('/bind',[\App\Http\Controllers\AgentOperationsController::class,'bind'])->middleware('throttle:10,1')->name('bind');
    Route::post('/revoke',[\App\Http\Controllers\AgentOperationsController::class,'revoke'])->middleware('throttle:10,1')->name('revoke');
 });
Route::middleware(['auth','active','role:company_admin,manager','subscription'])
 ->get('/agent-monitoring',[\App\Http\Controllers\AgentMonitoringController::class,'index'])->name('agent-monitoring.index');

// V23 authenticated web assistant: session identity only; field_worker gets strict self-task scope; portal roles excluded.
Route::middleware(['auth','active','subscription'])->group(function(){
 Route::get('/assistant',[AssistantController::class,'index'])->middleware('role:company_admin,manager,agent,accountant,viewer,field_worker')->name('assistant.index');
 Route::post('/assistant/ask',[AssistantController::class,'ask'])->middleware(['role:company_admin,manager,agent,accountant,viewer,field_worker','throttle:30,1'])->name('assistant.ask');
 Route::post('/assistant/actions/confirm',[AssistantController::class,'confirmAction'])->middleware(['role:company_admin,manager,agent,accountant,field_worker','throttle:20,1'])->name('assistant.actions.confirm');
 Route::post('/assistant/actions/cancel',[AssistantController::class,'cancelAction'])->middleware(['role:company_admin,manager,agent,accountant,field_worker','throttle:20,1'])->name('assistant.actions.cancel');
});
