<form class="panel v12-filters" method="GET" action="{{ url()->current() }}" aria-label="فلاتر التحليل">
  <div class="v12-filter-period">
    <label class="filter-control"><span>الفترة</span><select name="period" id="v12Period">
      @foreach(['today'=>'اليوم','7days'=>'آخر 7 أيام','month'=>'هذا الشهر حتى اليوم','3months'=>'آخر 3 أشهر','year'=>'آخر سنة','custom'=>'فترة مخصصة'] as $value=>$label)
        <option value="{{ $value }}" @selected($scope->period===$value)>{{ $label }}</option>
      @endforeach
    </select></label>
    <label class="filter-control v12-custom-date"><span>من</span><input type="date" name="from" value="{{ $scope->period==='custom'?$scope->fromDate():'' }}" max="{{ today()->toDateString() }}"></label>
    <label class="filter-control v12-custom-date"><span>إلى</span><input type="date" name="to" value="{{ $scope->period==='custom'?$scope->toDate():'' }}" max="{{ today()->toDateString() }}"></label>
  </div>
  <label class="filter-control"><span>العقار</span><select name="property_id"><option value="">كل العقارات المخولة</option>
    @foreach($properties as $property)<option value="{{ $property->id }}" @selected($scope->propertyId===$property->id)>{{ $property->name }}</option>@endforeach
  </select></label>
  <label class="filter-control"><span>الوحدة</span><select name="unit_id"><option value="">كل الوحدات</option>
    @foreach($units as $unit)<option value="{{ $unit->id }}" @selected($scope->unitId===$unit->id)>{{ $unit->property?->name }} — {{ $unit->code }}</option>@endforeach
  </select></label>
  <div class="v12-filter-actions"><button class="btn btn-primary" type="submit">تطبيق</button><a class="btn btn-outline" href="{{ url()->current() }}">إزالة الفلاتر</a></div>
  <p class="v12-scope-note">نطاق البيانات: <b>{{ $scope->label() }}</b> · المصدر: سجلات {{ \App\Support\Workspace::company()->name }} الداخلية المخولة فقط. مؤشرات الحالة الحالية لا تتأثر بالفترة وتوضح ذلك في تعريفها.</p>
</form>
@push('scripts')
<script>document.addEventListener('DOMContentLoaded',function(){var p=document.getElementById('v12Period');if(!p)return;function update(){document.querySelectorAll('.v12-custom-date input').forEach(function(i){i.required=p.value==='custom';i.disabled=p.value!=='custom';if(i.disabled)i.value='';});}p.addEventListener('change',update);update();});</script>
@endpush
