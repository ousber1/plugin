@extends('layouts.admin')
@section('title', 'تسجيل شهادة')
@section('content')
<div class="page-head"><h1>{{ $kind === 'diploma' ? 'تسجيل دبلوم جديد' : 'تسجيل شهادة جديدة' }}</h1><a class="btn btn--ghost" href="{{ route('admin.certificates.studio') }}"><x-icon name="sparkles" size="18"/> استوديو الشهادات</a></div>
<form class="card card--pad" style="max-width:900px" method="POST" action="{{ route('admin.certificates.store') }}">
    @csrf
    @if ($fromRequest)
        <input type="hidden" name="certificate_request_id" value="{{ $fromRequest->id }}">
        <input type="hidden" name="course_id" value="{{ $fromRequest->course_id }}">
        <div class="alert alert--info small"><x-icon name="info"/> مرتبطة بالطلب <span class="ltr">{{ $fromRequest->reference }}</span>. بيانات الشحن لا تظهر أبدًا في صفحة التحقق.</div>
    @else
        <div class="field"><label for="course_id">الدورة (اختياري)</label><select class="select" id="course_id" name="course_id"><option value="">—</option>@foreach ($courses as $c)<option value="{{ $c->id }}" @selected(old('course_id') == $c->id)>{{ $c->tr('title') }}</option>@endforeach</select></div>
    @endif
    @include('admin.certificates._fields', ['cert' => null, 'kind' => $kind])
    <button class="btn btn--primary btn--lg" type="submit"><x-icon name="award" size="18"/> تسجيل وتوليد الشهادة PDF</button>
    <p class="hint">يُولَّد رمز التحقق ورمز QR تلقائيًا، ثم تُحمَّل الشهادة بصيغة PDF.</p>
</form>
@endsection
