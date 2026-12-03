@push('head')
<link rel="stylesheet" href="{{ asset('css/cert.css') }}?v={{ filemtime(public_path('css/cert.css')) }}">
@endpush
@push('scripts')
<script src="{{ asset('js/vendor/html-to-image.js') }}?v=1.11.11"></script>
<script src="{{ asset('js/vendor/jspdf.umd.min.js') }}?v=2.5.2"></script>
<script src="{{ asset('js/cert-core.js') }}?v={{ filemtime(public_path('js/cert-core.js')) }}"></script>
<script src="{{ asset('js/transcript.js') }}?v={{ filemtime(public_path('js/transcript.js')) }}"></script>
<script src="{{ asset('js/cert-pdf.js') }}?v={{ filemtime(public_path('js/cert-pdf.js')) }}"></script>
@endpush
