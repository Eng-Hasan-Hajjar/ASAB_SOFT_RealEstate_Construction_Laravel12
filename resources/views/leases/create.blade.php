@extends('layouts.app')
@section('title','عقد إيجار جديد')
@section('content')
<div class="page-heading"><div><span class="eyebrow">NEW CONTRACT</span><h1>إنشاء عقد إيجار</h1><p>يحفظ النظام المسودة، ويتحقق من عدم تداخل تواريخ العقود النشطة عند التفعيل.</p></div><a href="{{ route('leases.index') }}" class="btn btn-outline">رجوع</a></div>
<form method="POST" action="{{ route('leases.store') }}" class="panel edit-panel">@csrf
<div class="panel-head"><h3>تفاصيل العقد</h3></div><div class="form-grid">
<div class="form-field"><label>رقم العقد *</label><input name="contract_number" value="{{ old('contract_number','LEASE-'.now()->format('ymd').'-'.strtoupper(substr(bin2hex(random_bytes(3)),0,6))) }}" required></div>
<div class="form-field"><label>الوحدة العقارية *</label><select name="unit_id" required data-searchable><option value="">— اختر الوحدة —</option>@foreach($units as $u)<option value="{{ $u->id }}" @selected(old('unit_id',$prefill['unit_id']??null)==$u->id)>{{ $u->property?->name }} / {{ $u->code }} ({{ \App\Models\Unit::statusLabels()[$u->occupancy_status] }})</option>@endforeach</select></div>
<div class="form-field"><label>المستأجر *</label><select name="contact_id" required data-searchable><option value="">— اختر المستأجر —</option>@foreach($contacts as $c)<option value="{{ $c->id }}" @selected(old('contact_id',$prefill['contact_id']??null)==$c->id)>{{ $c->name }}</option>@endforeach</select></div>
<div class="form-field"><label>الحالة *</label><select name="status" required><option value="draft" @selected(old('status')==='draft')>مسودة</option><option value="active" @selected(old('status')==='active')>عقد معتمد</option>@if(in_array(\App\Support\Workspace::role(),['company_admin','manager'],true))<option value="ended" @selected(old('status')==='ended')>عقد تاريخي منتهٍ وموثق</option>@endif</select></div>
<div class="form-field"><label>تاريخ البداية *</label><input type="date" name="starts_on" value="{{ old('starts_on',today()->toDateString()) }}" required></div>
<div class="form-field"><label>تاريخ النهاية *</label><input type="date" name="ends_on" value="{{ old('ends_on') }}" required></div>
<div class="form-field"><label>قيمة الإيجار لكل دورة *</label><input type="number" min="0.001" step="0.001" name="rent_amount" value="{{ old('rent_amount') }}" required></div>
<div class="form-field"><label>مبلغ التأمين</label><input type="number" min="0" step="0.001" name="deposit" value="{{ old('deposit',0) }}"></div>
<div class="form-field"><label>دورية السداد *</label><select name="billing_cycle"><option value="monthly" @selected(old('billing_cycle')==='monthly')>شهري</option><option value="quarterly" @selected(old('billing_cycle')==='quarterly')>ربع سنوي</option><option value="semiannual" @selected(old('billing_cycle')==='semiannual')>نصف سنوي</option><option value="yearly" @selected(old('billing_cycle')==='yearly')>سنوي</option></select><small class="tiny-label">دورية السداد مستقلة عن مدة العقد: عقد لسنتين يمكن سداده شهرياً أو سنوياً. مبلغ الإيجار هو قيمة الدفعة الواحدة. يمكن تخصيص جدول الدفعات بعد الحفظ.</small></div>
<div class="form-field"><label>مرجع سند تاريخي (إن وُجد)</label><input name="legacy_receipt_number" maxlength="120" value="{{ old('legacy_receipt_number') }}"></div>
<div class="form-field wide"><label>ملاحظات</label><textarea rows="3" name="notes">{{ old('notes') }}</textarea></div></div>
<p class="form-tip">تنبيه: هذه سجلات تشغيل داخلية وليست توثيقاً رسمياً لعقود الإيجار وفق متطلبات الجهات التنظيمية.</p>
<div class="form-actions"><button type="submit" class="btn btn-primary">حفظ العقد</button><a href="{{ route('leases.index') }}" class="btn btn-outline">إلغاء</a></div></form>
@endsection
