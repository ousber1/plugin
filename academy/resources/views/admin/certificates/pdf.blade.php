@extends('layouts.admin')
@section('title', 'تحميل PDF')
@include('admin.certificates._assets')
@section('content')
<div class="page-head"><h1>تحميل {{ $states->count() }} {{ $title ?? 'شهادة' }} PDF</h1><a class="btn btn--ghost" href="{{ url()->previous() }}">رجوع</a></div>
<div class="card card--pad" style="max-width:720px">
    <p>يُنشأ ملف PDF واحد يحتوي على صفحة لكل وثيقة. أبقِ هذه الصفحة مفتوحة حتى يكتمل التحميل.</p>
    <div class="row">
        <button class="btn btn--primary btn--lg" type="button" data-cert-pdf data-error="تعذّر إنشاء PDF، جرّب «طباعة الكل»."><x-icon name="download" size="18"/> تحميل PDF</button>
        <button class="btn btn--outline btn--lg" type="button" data-cert-print><x-icon name="file-text" size="18"/> طباعة الكل</button>
    </div>
    <div class="cert-frame" id="cert-frame" style="margin-top:16px;max-width:560px"></div>
</div>
@endsection
@push('scripts')
<script>
(function () {
    var states = @json($states);
    window.CertPdf.mount(document.getElementById('cert-frame'), states[0]);
    window.CertPdf.bind(states, @json($file));
})();
</script>
@endpush
