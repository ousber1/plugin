@extends('layouts.admin')
@section('title', 'إنشاء كشف نقط')
@section('content')
@php $source = old('source', $cert ? 'certificate' : ($student ? 'student' : 'certificate')); @endphp
<div class="page-head"><h1>إنشاء كشف نقط</h1><a class="btn btn--ghost" href="{{ route('admin.transcripts.index') }}">← كشوف النقط</a></div>
@if ($errors->any())<div class="alert alert--error"><x-icon name="alert"/> <span>@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</span></div>@endif
<form class="card card--pad" method="POST" action="{{ route('admin.transcripts.store') }}" style="max-width:760px" id="tr-create">
    @csrf
    <h2 class="card__title">لمن هذا الكشف؟</h2>
    <div class="choice-row" role="radiogroup" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin-bottom:16px">
        @foreach (['certificate' => ['shield', 'شهادة أو دبلوم مسجل', 'يأخذ الاسم والتخصص من الشهادة'], 'student' => ['users', 'طالب مسجل بالموقع', 'اختر حساب الطالب'], 'manual' => ['edit', 'أي شخص (يدويًا)', 'اكتب الاسم والتخصص']] as $k => [$icon, $label, $hint])
            <label class="card card--pad" style="cursor:pointer;margin:0;display:flex;gap:10px;align-items:flex-start">
                <input type="radio" name="source" value="{{ $k }}" @checked($source === $k) style="margin-top:4px">
                <span><strong><x-icon :name="$icon" size="16"/> {{ $label }}</strong><br><span class="small muted">{{ $hint }}</span></span></label>
        @endforeach
    </div>
    <div class="field" data-src="certificate"><label for="certificate">رمز الشهادة / الدبلوم</label>
        <input class="input ltr" id="certificate" name="certificate" list="cert-list" value="{{ old('certificate', $cert?->code) }}" placeholder="NB-XXXX-XXXX" autocomplete="off">
        <datalist id="cert-list">@foreach ($certificates as $c)<option value="{{ $c->code }}">{{ $c->holder_name }} — {{ $c->course_title }}</option>@endforeach</datalist>
        <p class="hint">ابدأ بكتابة الرمز أو اختر من القائمة. إذا كان للشهادة كشف نقط مسبقًا سيُفتح للتعديل.</p></div>
    <div class="field" data-src="student"><label for="student_id">الطالب</label>
        <select class="select" id="student_id" name="student_id"><option value="">— اختر —</option>
            @foreach ($students as $s)<option value="{{ $s->id }}" data-name="{{ $s->name }}" @selected((int) old('student_id', $student?->id) === $s->id)>{{ $s->name }} — {{ $s->email }}</option>@endforeach</select></div>
    <div class="form-grid">
        <div class="field" data-src="student manual"><label for="holder_name">الاسم الكامل (Prénom Nom)</label><input class="input" id="holder_name" name="holder_name" value="{{ old('holder_name', $student?->name) }}" dir="auto" maxlength="190"></div>
        <div class="field"><label for="specialty">التخصص <span class="muted small">(اختياري للشهادة)</span></label><input class="input" id="specialty" name="specialty" value="{{ old('specialty') }}" dir="auto" maxlength="160"></div>
        <div class="field"><label for="issued_on">تاريخ الكشف</label><input class="input" type="date" id="issued_on" name="issued_on" value="{{ old('issued_on', now()->toDateString()) }}"></div>
        <div class="field"><label for="copy_from">الكفاءات والأعمدة</label><select class="select" id="copy_from" name="copy_from">
            <option value="">من القالب ({{ count($t['rows']) }} كفاءات × {{ count($t['columns']) }} أعمدة)</option>
            @foreach ($others as $o)<option value="{{ $o->id }}" @selected((int) old('copy_from') === $o->id)>نسخ من {{ $o->reference }} — {{ $o->holder_name }}</option>@endforeach</select></div>
    </div>
    <p class="hint">بعد الإنشاء تنتقل مباشرة إلى إدخال النقط مع معاينة حية، ثم يمكنك تحميل PDF.</p>
    <button class="btn btn--primary btn--lg" type="submit"><x-icon name="plus" size="18"/> إنشاء ومتابعة لإدخال النقط</button>
</form>
@endsection
@push('scripts')
<script>
(function () {
    var form = document.getElementById('tr-create');
    function sync() {
        var v = form.querySelector('[name=source]:checked').value;
        form.querySelectorAll('[data-src]').forEach(function (el) { el.hidden = el.dataset.src.split(' ').indexOf(v) < 0; });
    }
    form.querySelectorAll('[name=source]').forEach(function (r) { r.addEventListener('change', sync); });
    var st = document.getElementById('student_id'), nm = document.getElementById('holder_name');
    st.addEventListener('change', function () { var o = st.selectedOptions[0]; if (o && o.dataset.name && !nm.value) nm.value = o.dataset.name; });
    sync();
})();
</script>
@endpush
