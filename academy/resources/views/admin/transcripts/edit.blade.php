@extends('layouts.admin')
@section('title', 'كشف النقط — '.$report->reference)
@include('admin.certificates._assets')
@section('content')
<div class="page-head"><h1>كشف النقط <span class="ltr muted" style="font-size:1rem">{{ $report->reference }}</span></h1>
    <div class="row">
        <a class="btn btn--ghost btn--sm" href="{{ route('admin.transcripts.index') }}">← كشوف النقط</a>
        @if ($report->certificate)<a class="btn btn--ghost btn--sm" href="{{ route('admin.certificates.show', $report->certificate) }}"><x-icon name="shield" size="16"/> <span class="ltr">{{ $report->certificate->code }}</span></a>@endif
        <a class="btn btn--outline btn--sm" href="{{ route('admin.transcripts.create') }}"><x-icon name="plus" size="16"/> كشف جديد</a>
        <a class="btn btn--ghost btn--sm" href="{{ route('admin.transcripts.template') }}"><x-icon name="sparkles" size="16"/> قالب كشف النقط</a>
    </div></div>
<div class="alert alert--info small"><x-icon name="lock"/> <span>كشف النقط وثيقة داخلية: يظهر في لوحة التحكم فقط، ولا يظهر في الموقع ولا في صفحة التحقق.@if ($report->user) مرتبط بحساب <span class="ltr">{{ $report->user->email }}</span>.@endif</span></div>
@if ($errors->any())<div class="alert alert--error"><x-icon name="alert"/> <span>@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</span></div>@endif
<div class="cert-show">
    <section class="card card--pad">
        <div class="row row--between" style="margin-bottom:10px"><h2 class="card__title" style="margin:0">المعاينة</h2>
            <div class="row">
                <button class="btn btn--primary" type="button" data-cert-pdf data-error="تعذّر إنشاء PDF، جرّب «طباعة»."><x-icon name="download" size="18"/> تحميل PDF</button>
                <button class="btn btn--outline" type="button" data-cert-print><x-icon name="file-text" size="18"/> طباعة</button>
            </div></div>
        <div class="cert-frame" id="tr-frame"></div>
    </section>
    <form class="card card--pad" method="POST" action="{{ route('admin.transcripts.update', $report) }}" id="tr-form">
        @csrf @method('PUT')
        <input type="hidden" name="transcript" id="tr-json">
        <input type="hidden" name="then" id="tr-then" value="">
        <h2 class="card__title">النقط</h2>
        <div class="form-grid">
            <div class="field"><label for="tr-nom">Nom</label><input class="input" id="tr-nom" data-k="nom" dir="auto"></div>
            <div class="field"><label for="tr-prenom">Prénom</label><input class="input" id="tr-prenom" data-k="prenom" dir="auto"></div>
            <div class="field"><label for="tr-spec">التخصص</label><input class="input" id="tr-spec" data-k="spec" dir="auto"></div>
            <div class="field"><label for="tr-date">تاريخ الكشف</label><input class="input" type="date" id="tr-date" name="issued_on" value="{{ old('issued_on', $report->issued_on?->format('Y-m-d')) }}"></div>
        </div>
        <div class="tr-grid-wrap"><table class="tr-grid" id="tr-grid"></table></div>
        <div class="row" style="margin:10px 0">
            <button class="btn btn--outline btn--sm" type="button" id="tr-add-row"><x-icon name="plus" size="16"/> كفاءة</button>
            <button class="btn btn--outline btn--sm" type="button" id="tr-add-col"><x-icon name="plus" size="16"/> عمود (فصل)</button>
        </div>
        <div class="tr-summary" id="tr-summary"></div>
        <div class="field"><label for="tr-global">نتيجة التقدير العام (فارغ = تلقائي)</label><input class="input" id="tr-global" data-k="globalComment" maxlength="40"></div>
        <p class="hint">اترك خانة التعليق فارغة ليُكتب تلقائيًا حسب المعدل (Très bien، Bien…). النقط من 0 إلى {{ rtrim(rtrim(number_format($state['design']['max'], 2, '.', ''), '0'), '.') }}.</p>
        <div class="row">
            <button class="btn btn--primary btn--lg" type="submit">حفظ كشف النقط</button>
            <button class="btn btn--outline btn--lg" type="submit" data-then="pdf"><x-icon name="download" size="18"/> حفظ وتحميل PDF</button>
        </div>
    </form>
</div>
<div class="row" style="margin-top:12px">
<form method="POST" action="{{ route('admin.transcripts.reset', $report) }}" data-confirm="إعادة الكفاءات والأعمدة إلى القالب الافتراضي؟ ستُحذف النقط المدخلة.">@csrf
    <button class="btn btn--ghost btn--sm" type="submit">إعادة تحميل الكفاءات من القالب</button></form>
<form method="POST" action="{{ route('admin.transcripts.destroy', $report) }}" data-confirm="حذف كشف النقط {{ $report->reference }} نهائيًا؟">@csrf @method('DELETE')
    <button class="btn btn--ghost btn--sm" type="submit" style="color:var(--danger,#b91c1c)"><x-icon name="trash" size="16"/> حذف الكشف</button></form>
</div>
@endsection
@push('scripts')
<script>
(function () {
    var state = @json($state);
    @if (old('transcript')) try { Object.assign(state.data, JSON.parse(@json(old('transcript')))); } catch (e) {} @endif
    var d = state.data, T = window.Transcript, frame = document.getElementById('tr-frame'), grid = document.getElementById('tr-grid');
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); };
    document.querySelectorAll('[data-k]').forEach(function (i) { i.value = d[i.dataset.k] || ''; i.addEventListener('input', function () { d[i.dataset.k] = i.value; paint(); }); });

    function draw() {
        var h = '<thead><tr><th>الكفاءة</th>' + d.columns.map(function (c, i) {
            return '<th><input class="input input--sm" data-col="' + i + '" value="' + esc(c) + '" aria-label="اسم العمود ' + (i + 1) + '">'
                + (d.columns.length > 1 ? '<button type="button" class="icon-btn icon-btn--sm" data-del-col="' + i + '" aria-label="حذف العمود">×</button>' : '') + '</th>';
        }).join('') + '<th>التعليق</th><th></th></tr></thead><tbody>';
        h += d.rows.map(function (r, ri) {
            return '<tr><td><textarea class="textarea input--sm" rows="2" data-row="' + ri + '" data-f="label" aria-label="الكفاءة">' + esc(r.label) + '</textarea></td>'
                + d.columns.map(function (_, ci) { return '<td><input class="input input--sm ltr tr-g" inputmode="decimal" data-row="' + ri + '" data-g="' + ci + '" value="' + esc((r.grades || [])[ci] || '') + '" aria-label="النقطة"></td>'; }).join('')
                + '<td><input class="input input--sm" data-row="' + ri + '" data-f="comment" value="' + esc(r.comment || '') + '" placeholder="تلقائي" aria-label="التعليق"></td>'
                + '<td><button type="button" class="icon-btn icon-btn--sm" data-del-row="' + ri + '" aria-label="حذف">×</button></td></tr>';
        }).join('') + '</tbody>';
        grid.innerHTML = h;
    }
    grid.addEventListener('input', function (e) {
        var t = e.target;
        if (t.dataset.col !== undefined) d.columns[+t.dataset.col] = t.value;
        else if (t.dataset.g !== undefined) { var r = d.rows[+t.dataset.row]; r.grades = r.grades || []; r.grades[+t.dataset.g] = t.value; }
        else if (t.dataset.f) d.rows[+t.dataset.row][t.dataset.f] = t.value;
        paint();
    });
    grid.addEventListener('click', function (e) {
        var b = e.target.closest('button'); if (!b) return;
        if (b.dataset.delRow !== undefined) d.rows.splice(+b.dataset.delRow, 1);
        if (b.dataset.delCol !== undefined) { var i = +b.dataset.delCol; d.columns.splice(i, 1); d.rows.forEach(function (r) { (r.grades || []).splice(i, 1); }); }
        draw(); paint();
    });
    document.getElementById('tr-add-row').onclick = function () { if (d.rows.length >= 20) return; d.rows.push({ label: '', grades: d.columns.map(function () { return ''; }), comment: '' }); draw(); paint(); };
    document.getElementById('tr-add-col').onclick = function () { if (d.columns.length >= 6) return; d.columns.push('Semestre ' + (d.columns.length + 1)); d.rows.forEach(function (r) { (r.grades = r.grades || []).push(''); }); draw(); paint(); };

    var raf;
    function paint() {
        cancelAnimationFrame(raf);
        raf = requestAnimationFrame(function () {
            window.CertPdf.mount(frame, state);
            var c = T.compute(state);
            document.getElementById('tr-summary').innerHTML = c.overall === null ? '' :
                '<strong>المعدل العام: <span class="ltr">' + c.overall.toFixed(2) + '</span></strong> — ' + esc(T.mention(state.design, c.overall)) + ' · ' + esc(c.overall >= state.design.passMark ? state.design.passLabel : state.design.failLabel);
        });
    }
    var form = document.getElementById('tr-form');
    form.addEventListener('submit', function (e) {
        document.getElementById('tr-then').value = e.submitter && e.submitter.dataset.then || '';
        document.getElementById('tr-json').value = JSON.stringify(d);
    });
    window.CertPdf.bind([state], state.file);
    draw(); paint();
    @if (request()->boolean('download') && ! $errors->any())
    // Saved with «حفظ وتحميل PDF»: start the download once the preview is painted.
    setTimeout(function () { var b = document.querySelector('[data-cert-pdf]'); if (b) b.click(); }, 400);
    @endif
})();
</script>
@endpush
