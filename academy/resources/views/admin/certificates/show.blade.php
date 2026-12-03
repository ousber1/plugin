@extends('layouts.admin')
@section('title', $cert->code)
@include('admin.certificates._assets')
@section('content')
<div class="page-head"><h1 class="ltr">{{ $cert->code }}</h1>
    <div class="row">
        @if ($cert->isRevoked())<span class="badge badge--red" style="font-size:1rem">ملغاة</span>@else<span class="badge badge--green" style="font-size:1rem">صالحة</span>@endif
        <a class="btn btn--outline btn--sm" href="{{ route('admin.transcripts.certificate', $cert) }}"><x-icon name="list" size="16"/> كشف النقط</a>
        <a class="btn btn--ghost btn--sm" href="{{ route('admin.certificates.studio') }}"><x-icon name="sparkles" size="16"/> تعديل التصميم</a>
    </div></div>
<div class="cert-show">
    <section class="card card--pad">
        <div class="row row--between" style="margin-bottom:10px"><h2 class="card__title" style="margin:0">الشهادة</h2>
            <div class="row">
                <button class="btn btn--primary" type="button" data-cert-pdf data-error="تعذّر إنشاء PDF، جرّب «طباعة» ثم «حفظ بصيغة PDF»."><x-icon name="download" size="18"/> تحميل PDF</button>
                <button class="btn btn--outline" type="button" data-cert-print><x-icon name="file-text" size="18"/> طباعة</button>
            </div></div>
        <div class="cert-frame" id="cert-frame"></div>
        <p class="hint">الشهادة تحمل رمز التحقق <span class="ltr">{{ $cert->code }}</span> ورمز QR يفتح صفحة التحقق. المدينة والهاتف لا يظهران عليها.</p>
    </section>
    <div class="stack">
        <form class="card card--pad" method="POST" action="{{ route('admin.certificates.update', $cert) }}">
            @csrf @method('PUT')
            <h2 class="card__title">البيانات</h2>
            @include('admin.certificates._fields', ['cert' => $cert, 'fromRequest' => null])
            @if ($cert->request)<p class="small">الطلب: <a class="ltr" href="{{ route('admin.certificate-requests.show', $cert->request) }}">{{ $cert->request->reference }}</a></p>@endif
            <button class="btn btn--primary" type="submit">حفظ</button>
        </form>
        <div class="card card--pad">
            <h2 class="card__title">التحقق العام</h2>
            <p class="small ltr" style="word-break:break-all;margin-top:0">{{ $cert->verifyUrl() }}</p>
            <div class="row">
                <button class="btn btn--outline btn--sm" type="button" data-copy="{{ $cert->verifyUrl() }}" data-copied="تم النسخ"><x-icon name="copy" size="16"/> نسخ الرابط</button>
                <a class="btn btn--outline btn--sm" href="{{ route('admin.certificates.qr', $cert) }}" download="qr-{{ $cert->code }}.svg"><x-icon name="download" size="16"/> QR (SVG)</a>
                <a class="btn btn--ghost btn--sm" href="{{ $cert->verifyUrl() }}" target="_blank">فتح صفحة التحقق</a>
                @if ($cert->phone)
                    <a class="btn btn--whatsapp btn--sm" target="_blank" rel="noopener" href="https://wa.me/{{ preg_replace('/\D+/', '', preg_replace('/^0/', '212', trim($cert->phone))) }}?text={{ rawurlencode('السلام عليكم '.$cert->holder_name.'، شهادتك جاهزة. رمز التحقق: '.$cert->code."\n".$cert->verifyUrl()) }}"><x-icon name="whatsapp" size="16"/> إرسال الرابط</a>
                @endif
            </div>
            @php $fmt = \App\Models\IssuedCertificate::codeFormat($cert->kind ?: 'certificate'); @endphp
            @unless (str_starts_with($cert->code, $fmt['prefix'].'-'))
                <form method="POST" action="{{ route('admin.certificates.regenerate-code', $cert) }}" data-confirm="توليد رمز جديد بصيغة {{ $cert->kindLabel() }} ({{ $fmt['prefix'] }}-…)؟ الرمز الحالي {{ $cert->code }} لن يعود صالحًا ويجب إعادة طباعة الوثيقة." style="margin-top:10px">@csrf
                    <p class="small muted" style="margin:0 0 6px">هذا الرمز لا يحمل بادئة {{ $cert->kindLabel() }} ({{ $fmt['prefix'] }}).</p>
                    <button class="btn btn--outline btn--sm"><x-icon name="qr" size="16"/> توليد رمز {{ $cert->kindLabel() }} جديد</button></form>
            @endunless
            <hr style="border:0;border-top:1px solid var(--border);margin:16px 0">
            @if ($cert->isRevoked())
                <p class="small">سبب الإلغاء (داخلي): {{ $cert->revocation_reason }}</p>
                <form method="POST" action="{{ route('admin.certificates.restore', $cert) }}" data-confirm="إعادة تفعيل الشهادة؟">@csrf<button class="btn btn--outline btn--sm">إعادة التفعيل</button></form>
            @else
                <form method="POST" action="{{ route('admin.certificates.revoke', $cert) }}" data-confirm="إلغاء الشهادة؟ ستظهر كملغاة لكل من يتحقق منها.">@csrf
                    <div class="field"><label for="reason">سبب الإلغاء (داخلي)</label><input class="input" id="reason" name="reason" required maxlength="255"></div>
                    <button class="btn btn--danger btn--sm">إلغاء الشهادة</button></form>
            @endif
        </div>
    </div>
</div>
@endsection
@push('scripts')
<script>
(function () {
    var state = @json($state);
    var frame = document.getElementById('cert-frame');
    window.CertPdf.mount(frame, state);
    window.CertPdf.bind([state], state.file);
    @if (request()->boolean('pdf'))
        setTimeout(function () { var b = document.querySelector('[data-cert-pdf]'); if (b) b.click(); }, 600);
    @endif
})();
</script>
@endpush
