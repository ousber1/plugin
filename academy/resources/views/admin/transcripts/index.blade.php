@extends('layouts.admin')
@section('title', 'كشوف النقط')
@section('content')
@php $query = request()->only(['q', 'result', 'from', 'to']); @endphp
<div class="page-head"><h1>كشوف النقط</h1>
    <div class="row">
        <a class="btn btn--ghost" href="{{ route('admin.transcripts.template') }}"><x-icon name="edit" size="18"/> القالب</a>
        <a class="btn btn--outline" href="{{ route('admin.transcripts.export', $query) }}"><x-icon name="download" size="18"/> تصدير Excel</a>
        <a class="btn btn--primary" href="{{ route('admin.transcripts.create') }}"><x-icon name="plus" size="18"/> إنشاء كشف نقط</a>
    </div></div>
<div class="alert alert--info small"><x-icon name="lock"/> <span>كشوف النقط وثائق داخلية: تظهر في لوحة التحكم فقط، ولا تظهر في الموقع ولا في صفحة التحقق.</span></div>
<div class="kpis" style="margin-bottom:14px">
    <div class="kpi"><strong>{{ $stats['total'] }}</strong><span>كشف نقط</span></div>
    <div class="kpi"><strong>{{ $stats['pass'] }}</strong><span>{{ $t['passLabel'] }}</span></div>
    <div class="kpi"><strong class="ltr">{{ $stats['avg'] !== null ? number_format($stats['avg'], 2) : '—' }}</strong><span>متوسط المعدلات</span></div>
</div>
<form class="filters" method="GET">
    <div class="field" style="flex:2"><label for="q">بحث</label><input class="input" id="q" name="q" value="{{ request('q') }}" placeholder="المرجع، الاسم، التخصص، رمز الشهادة أو البريد"></div>
    <div class="field"><label for="result">النتيجة</label><select class="select" id="result" name="result"><option value="">الكل</option>
        <option value="pass" @selected(request('result') === 'pass')>{{ $t['passLabel'] }}</option>
        <option value="fail" @selected(request('result') === 'fail')>{{ $t['failLabel'] }}</option>
        <option value="empty" @selected(request('result') === 'empty')>بدون نقط بعد</option></select></div>
    <div class="field"><label for="from">من</label><input class="input" type="date" id="from" name="from" value="{{ request('from') }}"></div>
    <div class="field"><label for="to">إلى</label><input class="input" type="date" id="to" name="to" value="{{ request('to') }}"></div>
    <button class="btn btn--primary">بحث</button>
</form>
<div class="bulkbar" data-bulk hidden>
    <span><strong data-bulk-count>0</strong> محدد</span>
    <a class="btn btn--primary btn--sm" data-bulk-pdf href="#"><x-icon name="download" size="16"/> تحميل PDF للمحدد</a>
</div>
<div class="table-wrap"><table class="table"><thead><tr>
    <th><input type="checkbox" data-check-all aria-label="تحديد الكل"></th>
    <th>المرجع</th><th>الاسم</th><th>التخصص</th><th>مرتبط بـ</th><th>المعدل</th><th>النتيجة</th><th>التاريخ</th><th></th></tr></thead><tbody>
@forelse ($items as $r)
    @php $mention = \App\Support\Transcript::mentionFor($r->average, $t); @endphp
    <tr><td><input type="checkbox" value="{{ $r->id }}" data-check aria-label="تحديد {{ $r->reference }}"></td>
        <td class="ltr"><strong>{{ $r->reference }}</strong></td>
        <td dir="auto">{{ $r->holder_name }}</td><td class="small" dir="auto">{{ $r->specialty ?: '—' }}</td>
        <td class="small">@if ($r->certificate)<a class="ltr" href="{{ route('admin.certificates.show', $r->certificate) }}">{{ $r->certificate->code }}</a>@elseif ($r->user)<span class="ltr">{{ $r->user->email }}</span>@else<span class="muted">—</span>@endif</td>
        <td class="ltr"><strong>{{ $r->average !== null ? number_format($r->average, 2) : '—' }}</strong>@if ($mention)<br><span class="small muted">{{ $mention }}</span>@endif</td>
        <td>@if ($r->average === null)<span class="badge">بدون نقط</span>@elseif ($r->average >= (float) $t['passMark'])<span class="badge badge--green">{{ $t['passLabel'] }}</span>@else<span class="badge badge--red">{{ $t['failLabel'] }}</span>@endif</td>
        <td class="small">{{ ($r->issued_on ?? $r->created_at)->format('Y-m-d') }}</td>
        <td class="row" style="flex-wrap:nowrap"><a class="btn btn--ghost btn--sm" href="{{ route('admin.transcripts.edit', $r) }}">تعديل</a>
            <a class="btn btn--ghost btn--sm" href="{{ route('admin.transcripts.pdf', ['ids' => $r->id]) }}" title="PDF" aria-label="PDF {{ $r->reference }}"><x-icon name="download" size="16"/></a></td></tr>
@empty<tr><td colspan="9" class="muted" style="text-align:center;padding:24px">لا توجد كشوف نقط بعد. <a href="{{ route('admin.transcripts.create') }}">أنشئ أول كشف نقط</a>.</td></tr>@endforelse
</tbody></table></div>
{{ $items->links() }}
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
        bar.querySelector('[data-bulk-pdf]').href = @json(route('admin.transcripts.pdf')) + '?ids=' + ids.join(',');
    }
    boxes.forEach(function (b) { b.addEventListener('change', upd); });
    if (all) all.addEventListener('change', function () { boxes.forEach(function (b) { b.checked = all.checked; }); upd(); });
})();
</script>
@endpush
