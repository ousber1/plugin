@extends('layouts.app')
@section('title', __('التحقق من الشهادة'))
@section('description', __('تحقّق من صحة شهادة صادرة عن الأكاديمية بإدخال رمز التحقق المطبوع عليها.'))
@section('content')
<section class="page-hero page-hero--center"><div class="container">
    <span class="eyebrow" style="background:rgba(255,255,255,.12);color:#fff"><x-icon name="shield" size="14"/> {{ __('التحقق من الشهادة') }}</span>
    <h1>{{ __('هل هذه الشهادة صحيحة؟') }}</h1>
    <p>{{ __('اختر نوع الوثيقة ثم أدخل رمز التحقق المطبوع عليها، أو امسح رمز QR الموجود عليها.') }}</p>
    <form style="margin:22px auto 0" method="GET" action="{{ route('verify.index') }}" id="verify-form">
    @if ($choice)
        <fieldset class="verify-kind" role="radiogroup">
            <legend class="sr-only">{{ __('نوع الوثيقة') }}</legend>
            <span class="verify-kind__label">{{ __('ما نوع الوثيقة؟') }}</span>
            @foreach (['certificate' => [__('شهادة'), 'shield'], 'diploma' => [__('دبلوم'), 'award']] as $k => [$l, $icon])
                <label class="verify-kind__opt {{ old('type', request('type', 'certificate')) === $k ? 'is-on' : '' }}"><input type="radio" name="type" value="{{ $k }}" data-example="{{ $examples[$k] }}" @checked(old('type', request('type', 'certificate')) === $k)> <x-icon :name="$icon" size="18"/> {{ $l }}</label>
            @endforeach
        </fieldset>
    @endif
    <div class="search-bar" style="margin:0 auto">
        <x-icon name="qr"/><label for="code" class="sr-only">{{ __('رمز التحقق') }}</label>
        <input id="code" name="code" required maxlength="40" class="ltr" placeholder="{{ $examples[request('type') === 'diploma' ? 'diploma' : 'certificate'] }}" autocomplete="off" autocapitalize="characters" spellcheck="false">
        <button class="btn btn--primary" type="submit">{{ __('تحقّق') }}</button>
    </div>
    </form>
    @error('code')<p class="error" style="color:#fff">{{ $message }}</p>@enderror
</div></section>
@push('scripts')
<script>
(function () {
    var radios = document.querySelectorAll('#verify-form [name=type]');
    function sync() {
        radios.forEach(function (r) {
            r.closest('label').classList.toggle('is-on', r.checked);
            if (r.checked) document.getElementById('code').placeholder = r.dataset.example;
        });
    }
    radios.forEach(function (r) { r.addEventListener('change', sync); });
    sync();
})();
</script>
@endpush
@if (\App\Support\Settings::get('accreditation_on_verify'))
    @include('partials.accreditation')
@endif
@endsection
