@extends('layouts.admin')
@section('title', 'قالب كشف النقط')
@include('admin.certificates._assets')
@section('content')
@php $img = fn ($k) => $t[$k] ? \App\Support\Media::url($t[$k]) : null; @endphp
<form method="POST" action="{{ route('admin.transcripts.template.update') }}" enctype="multipart/form-data" id="tt-form" class="studio">
    @csrf @method('PUT')
    <div class="studio__bar">
        <div><h1 style="margin:0">قالب كشف النقط</h1><p class="muted small" style="margin:0">وثيقة داخلية تظهر في لوحة التحكم فقط. يُطبَّق القالب على كشوف كل الشهادات.</p></div>
        <button class="btn btn--primary" type="submit"><x-icon name="check" size="18"/> حفظ القالب</button>
    </div>
    @if ($errors->any())<div class="alert alert--error"><x-icon name="alert"/> <span>@foreach ($errors->all() as $e){{ $e }}<br>@endforeach</span></div>@endif
    <div class="studio__grid">
        <div class="studio__panel">
            <div class="studio__tabs" role="tablist">
                @foreach (['content' => 'المحتوى', 'grading' => 'التنقيط والتقديرات', 'labels' => 'التسميات', 'design' => 'الشعارات والتصميم'] as $k => $l)
                    <button type="button" role="tab" data-tab="{{ $k }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $l }}</button>
                @endforeach
            </div>
            <section class="studio__pane" data-pane="content">
                <div class="field"><label for="title">عنوان الوثيقة</label><input class="input" id="title" name="title" value="{{ old('title', $t['title']) }}" maxlength="80" dir="auto" required></div>
                <div class="field"><label for="heading">السطر داخل الإطار (فارغ = اسم المؤسسة)</label><input class="input" id="heading" name="heading" value="{{ old('heading', $t['heading']) }}" maxlength="160" dir="auto"></div>
                <div class="field"><label for="columns">الأعمدة (الفصول) — عمود في كل سطر، حتى 6</label><textarea class="textarea" id="columns" name="columns" rows="3" dir="ltr">{{ old('columns', implode("\n", $t['columns'])) }}</textarea></div>
                <div class="field"><label for="rows">الكفاءات — كفاءة في كل سطر، حتى 20</label><textarea class="textarea" id="rows" name="rows" rows="7" dir="auto">{{ old('rows', implode("\n", $t['rows'])) }}</textarea>
                    <p class="hint">تُستعمل للكشوف الجديدة. يمكن تعديل الكفاءات والأعمدة لكل طالب على حدة.</p></div>
                <label class="check field"><input type="checkbox" name="showComments" value="1" @checked($t['showComments'])> عمود التعليقات</label>
                <label class="check field"><input type="checkbox" name="showTotal" value="1" @checked($t['showTotal'])> سطر «المجموع» (معدل كل عمود)</label>
                <label class="check field"><input type="checkbox" name="showCode" value="1" @checked($t['showCode'])> كتابة مرجع الشهادة أسفل الوثيقة</label>
            </section>
            <section class="studio__pane" data-pane="grading" hidden>
                <div class="form-grid">
                    <div class="field"><label for="max">أقصى نقطة</label><input class="input ltr" type="number" step="0.5" id="max" name="max" value="{{ old('max', $t['max']) }}" required></div>
                    <div class="field"><label for="decimals">عدد الأرقام بعد الفاصلة</label><input class="input" type="number" min="0" max="3" id="decimals" name="decimals" value="{{ old('decimals', $t['decimals']) }}" required></div>
                    <div class="field"><label for="passMark">نقطة النجاح</label><input class="input ltr" type="number" step="0.01" id="passMark" name="passMark" value="{{ old('passMark', $t['passMark']) }}" required></div>
                    <div class="field"><label for="passLabel">النتيجة عند النجاح</label><input class="input" id="passLabel" name="passLabel" value="{{ old('passLabel', $t['passLabel']) }}" required maxlength="40"></div>
                    <div class="field"><label for="failLabel">النتيجة عند عدم النجاح</label><input class="input" id="failLabel" name="failLabel" value="{{ old('failLabel', $t['failLabel']) }}" required maxlength="40"></div>
                </div>
                <div class="field"><label for="mentions">التقديرات التلقائية (النقطة الدنيا = التقدير)</label><textarea class="textarea ltr" id="mentions" name="mentions" rows="6">{{ old('mentions', $t['mentions']) }}</textarea>
                    <p class="hint">مثال: <code>16=Très bien</code> يعني من 16 فما فوق. تُستعمل في عمود التعليقات وسطر المجموع.</p></div>
            </section>
            <section class="studio__pane" data-pane="labels" hidden>
                @foreach (['nom' => 'Nom', 'prenom' => 'Prénom', 'spec' => 'التخصص', 'competence' => 'عنوان عمود الكفاءات', 'comments' => 'عنوان عمود التعليقات', 'total' => 'سطر المجموع', 'global' => 'التقدير العام'] as $k => $l)
                    <div class="field"><label for="lb-{{ $k }}">{{ $l }}</label><input class="input" id="lb-{{ $k }}" name="labels[{{ $k }}]" value="{{ old('labels.'.$k, $t['labels'][$k]) }}" maxlength="80" dir="auto"></div>
                @endforeach
                <div class="field"><label for="sigLeft">التوقيع الأيسر</label><textarea class="textarea" id="sigLeft" name="sigLeft" rows="2" maxlength="160">{{ old('sigLeft', $t['sigLeft']) }}</textarea></div>
                <div class="field"><label for="sigRight">التوقيع الأيمن</label><textarea class="textarea" id="sigRight" name="sigRight" rows="2" maxlength="160">{{ old('sigRight', $t['sigRight']) }}</textarea></div>
                <label class="check field"><input type="checkbox" name="useStudioSignatures" value="1" @checked($t['useStudioSignatures'])> استعمال صور التوقيعات والختم من استوديو الشهادات</label>
            </section>
            <section class="studio__pane" data-pane="design" hidden>
                @include('admin.certificates._upload', ['k' => 'logoLeft', 'label' => 'الشعار الأيسر (اختياري)', 'url' => $img('logoLeft')])
                @include('admin.certificates._upload', ['k' => 'banner', 'label' => 'اللافتة في الوسط (صورة عريضة — فارغ = شعار الأكاديمية)', 'url' => $img('banner')])
                @include('admin.certificates._upload', ['k' => 'logoRight', 'label' => 'الشعار الأيمن (اختياري)', 'url' => $img('logoRight')])
                @include('admin.certificates._upload', ['k' => 'watermark', 'label' => 'العلامة المائية (فارغ = الشعار)', 'url' => $img('watermark')])
                <div class="form-grid">
                    <div class="field"><label for="color">اللون الأساسي</label><input class="input color-input" type="color" id="color" name="color" value="{{ old('color', $t['color']) }}"></div>
                    <div class="field"><label for="color2">لون الإطار</label><input class="input color-input" type="color" id="color2" name="color2" value="{{ old('color2', $t['color2']) }}"></div>
                    <div class="field"><label for="font">الخط</label><select class="select" id="font" name="font"><option value="serif" @selected($t['font'] === 'serif')>Serif كلاسيكي</option><option value="sans" @selected($t['font'] === 'sans')>Inter عصري</option></select></div>
                    <div class="field"><label for="wm">شفافية العلامة المائية: <output data-out="wm">{{ $t['wm'] }}</output>%</label><input type="range" id="wm" name="wm" min="0" max="30" value="{{ old('wm', $t['wm']) }}"></div>
                </div>
            </section>
        </div>
        <div class="studio__preview"><div class="cert-frame" id="tt-frame"></div><p class="hint" style="text-align:center">معاينة ببيانات تجريبية.</p></div>
    </div>
</form>
@endsection
@push('scripts')
<script>
(function () {
    var base = @json($sample), form = document.getElementById('tt-form'), frame = document.getElementById('tt-frame');
    var images = { logoLeft: base.design.logoLeft, banner: base.design.banner, logoRight: base.design.logoRight, watermark: base.design.watermark };
    var v = function (n) { var e = form.elements[n]; return e ? (e.type === 'checkbox' ? e.checked : e.value) : ''; };
    var lines = function (n) { return v(n).split(/\n/).map(function (x) { return x.trim(); }).filter(Boolean); };
    function state() {
        var s = JSON.parse(JSON.stringify(base)), ds = s.design;
        ['title', 'heading', 'sigLeft', 'sigRight', 'passLabel', 'failLabel', 'color', 'color2', 'font'].forEach(function (k) { ds[k] = v(k); });
        if (!ds.heading) ds.heading = base.design.heading;
        ds.max = +v('max'); ds.decimals = +v('decimals'); ds.passMark = +v('passMark'); ds.wm = +v('wm');
        ds.showComments = v('showComments'); ds.showTotal = v('showTotal'); ds.showCode = v('showCode');
        Object.keys(ds.labels).forEach(function (k) { ds.labels[k] = v('labels[' + k + ']'); });
        ds.mentions = lines('mentions').map(function (l) { var m = l.match(/^(\d+(?:[.,]\d+)?)\s*=\s*(.+)$/); return m ? [parseFloat(m[1].replace(',', '.')), m[2].trim()] : null; }).filter(Boolean).sort(function (a, b) { return b[0] - a[0]; });
        Object.keys(images).forEach(function (k) { var r = form.querySelector('[name="remove_' + k + '"]'); ds[k] = r && r.checked ? null : images[k]; });
        var cols = lines('columns').slice(0, 6), rows = lines('rows').slice(0, 20);
        s.data.columns = cols;
        s.data.rows = rows.map(function (label, i) { return { label: label, grades: cols.map(function (_, j) { return (14 + ((i * 3 + j * 2) % 6)).toFixed(2); }), comment: '' }; });
        return s;
    }
    var raf;
    function paint() { cancelAnimationFrame(raf); raf = requestAnimationFrame(function () { window.CertPdf.mount(frame, state()); var o = form.querySelector('[data-out=wm]'); if (o) o.textContent = v('wm'); }); }
    form.addEventListener('input', paint); form.addEventListener('change', paint);
    form.querySelectorAll('[data-tab]').forEach(function (t) {
        t.addEventListener('click', function () {
            form.querySelectorAll('[data-tab]').forEach(function (x) { x.setAttribute('aria-selected', x === t ? 'true' : 'false'); });
            form.querySelectorAll('[data-pane]').forEach(function (p) { p.hidden = p.dataset.pane !== t.dataset.tab; });
        });
    });
    form.querySelectorAll('[data-upload]').forEach(function (box) {
        var k = box.dataset.upload, input = box.querySelector('[data-file]');
        input.addEventListener('change', function () { var f = input.files[0]; if (!f) return; images[k] = URL.createObjectURL(f); box.querySelector('[data-thumb]').innerHTML = '<img src="' + images[k] + '" alt="">'; paint(); });
    });
    paint();
})();
</script>
@endpush
