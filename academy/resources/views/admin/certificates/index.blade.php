@extends('layouts.admin')
@section('title', 'سجل التحقق')
@section('content')
@php $query = request()->only(['q', 'status', 'from', 'to', 'course', 'city', 'kind']); $kindNow = request('kind'); @endphp
<div class="page-head"><h1>{{ ['certificate' => 'الشهادات', 'diploma' => 'الدبلومات'][$kindNow] ?? 'سجل الشهادات والدبلومات' }}</h1>
    <div class="row">
        <a class="btn btn--ghost" href="{{ route('admin.certificates.studio') }}"><x-icon name="sparkles" size="18"/> استوديو الشهادات</a>
        <a class="btn btn--outline" href="{{ route('admin.certificates.export', $query) }}"><x-icon name="download" size="18"/> تصدير Excel</a>
        @if ($kindNow !== 'certificate')<a class="btn {{ $kindNow === 'diploma' ? 'btn--primary' : 'btn--outline' }}" href="{{ route('admin.certificates.create', ['kind' => 'diploma']) }}"><x-icon name="plus" size="18"/> تسجيل دبلوم</a>@endif
        @if ($kindNow !== 'diploma')<a class="btn btn--primary" href="{{ route('admin.certificates.create', ['kind' => 'certificate']) }}"><x-icon name="plus" size="18"/> تسجيل شهادة</a>@endif
    </div></div>
<div class="kpis" style="margin-bottom:14px">
    <div class="kpi"><strong>{{ $stats['total'] }}</strong><span>شهادة مسجلة</span></div>
    <div class="kpi"><strong>{{ $stats['valid'] }}</strong><span>صالحة</span></div>
    <div class="kpi"><strong>{{ $stats['month'] }}</strong><span>هذا الشهر</span></div>
</div>
<nav class="tabs">
    <a href="{{ route('admin.certificates.index', array_merge($query, ['kind' => null])) }}" class="{{ ! $kindNow ? 'is-active' : '' }}">الكل</a>
    <a href="{{ route('admin.certificates.index', array_merge($query, ['kind' => 'certificate'])) }}" class="{{ $kindNow === 'certificate' ? 'is-active' : '' }}">الشهادات</a>
    <a href="{{ route('admin.certificates.index', array_merge($query, ['kind' => 'diploma'])) }}" class="{{ $kindNow === 'diploma' ? 'is-active' : '' }}">الدبلومات</a>
</nav>
<form class="filters" method="GET">
    @if ($kindNow)<input type="hidden" name="kind" value="{{ $kindNow }}">@endif
    <div class="field" style="flex:2"><label for="q">بحث</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="الرمز، الاسم، الدورة أو الهاتف"></div>
    <div class="field"><label for="course">الدورة</label><select class="select" id="course" name="course"><option value="">الكل</option>@foreach ($courses as $c)<option value="{{ $c->id }}" @selected((int) request('course') === $c->id)>{{ $c->tr('title') }}</option>@endforeach</select></div>
    <div class="field"><label for="city">المدينة</label><input class="input" id="city" name="city" value="{{ request('city') }}"></div>
    <div class="field"><label for="from">من</label><input class="input" type="date" id="from" name="from" value="{{ request('from') }}"></div>
    <div class="field"><label for="to">إلى</label><input class="input" type="date" id="to" name="to" value="{{ request('to') }}"></div>
    <div class="field"><label for="status">الحالة</label><select class="select" id="status" name="status"><option value="">الكل</option><option value="valid" @selected(request('status') === 'valid')>صالحة</option><option value="revoked" @selected(request('status') === 'revoked')>ملغاة</option></select></div>
    <button class="btn btn--primary">بحث</button>
</form>
<div class="bulkbar" data-bulk hidden>
    <span><strong data-bulk-count>0</strong> محددة</span>
    <a class="btn btn--primary btn--sm" data-bulk-pdf href="#"><x-icon name="download" size="16"/> تحميل PDF للمحدد</a>
</div>
<div class="table-wrap"><table class="table"><thead><tr>
    <th><input type="checkbox" data-check-all aria-label="تحديد الكل"></th>
    <th>الرمز</th><th>الاسم</th><th>الدورة</th><th>المدينة</th><th>الهاتف</th><th>الإصدار</th><th>الحالة</th><th></th></tr></thead><tbody>
@forelse ($items as $c)
    <tr><td><input type="checkbox" value="{{ $c->id }}" data-check aria-label="تحديد {{ $c->code }}"></td>
        <td class="ltr"><strong>{{ $c->code }}</strong><br><span class="badge {{ $c->kind === 'diploma' ? 'badge--amber' : 'badge--blue' }}">{{ $c->kindLabel() }}</span></td><td dir="auto">{{ $c->holder_name }}</td><td class="small" dir="auto">{{ $c->course_title }}</td>
        <td class="small">{{ $c->city ?: '—' }}</td><td class="small ltr">{{ $c->phone ?: '—' }}</td>
        <td class="small">{{ $c->issued_on->format('Y-m-d') }}</td>
        <td>@if ($c->isRevoked())<span class="badge badge--red">ملغاة</span>@else<span class="badge badge--green">صالحة</span>@endif</td>
        <td class="row" style="flex-wrap:nowrap"><a class="btn btn--ghost btn--sm" href="{{ route('admin.certificates.show', $c) }}">عرض</a><a class="btn btn--ghost btn--sm" href="{{ route('admin.certificates.pdf', ['ids' => $c->id]) }}" aria-label="PDF {{ $c->code }}"><x-icon name="download" size="16"/></a><a class="btn btn--ghost btn--sm" href="{{ route('admin.transcripts.certificate', $c) }}" title="كشف النقط" aria-label="كشف النقط {{ $c->code }}"><x-icon name="list" size="16"/></a></td></tr>
@empty<tr><td colspan="9" class="muted" style="text-align:center;padding:24px">لا توجد شهادات مسجلة.</td></tr>@endforelse
</tbody></table></div>
{{ $items->links() }}
<p class="hint">المدينة والهاتف بيانات خاصة تظهر هنا وفي ملف Excel فقط، ولا تظهر في صفحة التحقق العامة.</p>
@endsection
@push('scripts')
<script>
(function () {
    var bar = document.querySelector('[data-bulk]'), all = document.querySelector('[data-check-all]');
    var boxes = Array.prototype.slice.call(document.querySelectorAll('[data-check]'));
    function upd() {
        var ids = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
        bar.hidden = !ids.length;
        bar.querySelector('[data-bulk-count]').textContent = ids.length;
        bar.querySelector('[data-bulk-pdf]').href = @json(route('admin.certificates.pdf')) + '?ids=' + ids.join(',');
    }
    boxes.forEach(function (b) { b.addEventListener('change', upd); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); upd(); });
})();
</script>
@endpush
