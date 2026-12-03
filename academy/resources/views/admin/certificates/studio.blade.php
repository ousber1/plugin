@extends('layouts.admin')
@section('title', 'استوديو الشهادات')
@include('admin.certificates._assets')
@section('content')
@php
    $img = fn ($k) => $s[$k] ? \App\Support\Media::url($s[$k]) : null;
    $langs = ['ar' => 'العربية', 'fr' => 'Français', 'en' => 'English'];
    $types = ['success' => 'نجاح', 'participation' => 'مشاركة', 'appreciation' => 'شكر وتقدير', 'training' => 'تكوين', 'internship' => 'تدريب', 'work' => 'عمل'];
@endphp
@php $kinds = \App\Support\CertStudio::KINDS; @endphp
<div class="designs-bar card card--pad">
    <div class="designs-bar__list">
        @foreach ($kinds as $kk => $kl)
            <div class="designs-bar__group"><span class="designs-bar__kind">{{ $kl === 'شهادة' ? 'الشهادات' : 'الدبلومات' }}</span>
                @foreach ($designs as $id => $d)
                    @continue($d['kind'] !== $kk)
                    <a href="{{ route('admin.certificates.studio', ['design' => $id]) }}" class="design-chip {{ $designId === $id ? 'is-active' : '' }}" @if ($designId === $id) aria-current="true" @endif>
                        {{ $d['name'] }} @if ($defaults[$kk] === $id)<span class="badge badge--green">افتراضي</span>@endif</a>
                @endforeach
            </div>
        @endforeach
    </div>
    <details class="designs-bar__new">
        <summary class="btn btn--outline btn--sm"><x-icon name="plus" size="16"/> تصميم جديد</summary>
        <form method="POST" action="{{ route('admin.certificates.studio.create') }}" class="designs-bar__form">@csrf
            <input class="input input--sm" name="name" required maxlength="60" placeholder="اسم التصميم (مثال: شهادة تكوين — فرنسية)">
            <select class="select input--sm" name="kind">@foreach ($kinds as $kk => $kl)<option value="{{ $kk }}">{{ $kl }}</option>@endforeach</select>
            <select class="select input--sm" name="template">
                <option value="">نفس القالب</option>
                <option value="formation">شهادة تكوين (رسمية)</option><option value="diploma">دبلوم ثنائي اللغة</option><option value="academic">أكاديمي</option><option value="premium">فخم</option><option value="ornate">كلاسيكي مزخرف</option><option value="custom_land">تصميمي الخاص</option>
            </select>
            <label class="check small"><input type="checkbox" name="from" value="{{ $designId }}" checked> نسخ إعدادات «{{ $design['name'] }}»</label>
            <button class="btn btn--primary btn--sm" type="submit">إنشاء</button>
        </form>
    </details>
</div>

<form method="POST" action="{{ route('admin.certificates.studio.update') }}" enctype="multipart/form-data" id="studio" class="studio">
    @csrf @method('PUT')
    <input type="hidden" name="design" value="{{ $designId }}">
    <div class="studio__bar">
        <div>
            <h1 style="margin:0">استوديو الشهادات <small class="muted" style="font-size:1rem">— {{ $design['name'] }}</small></h1>
            <div class="row" style="gap:8px;margin-top:6px">
                <input class="input input--sm" name="design_name" value="{{ $design['name'] }}" maxlength="60" aria-label="اسم التصميم" style="max-width:220px">
                @if ($designId !== 'main')<select class="select input--sm" name="design_kind" aria-label="نوع الوثيقة" style="max-width:130px">@foreach ($kinds as $kk => $kl)<option value="{{ $kk }}" @selected($design['kind'] === $kk)>{{ $kl }}</option>@endforeach</select>@else<span class="badge badge--blue">{{ $kinds[$design['kind']] }}</span>@endif
                @if ($defaults[$design['kind']] !== $designId)<button class="btn btn--ghost btn--sm" type="submit" form="make-default">جعله الافتراضي</button>@endif
                @if ($designId !== 'main' && empty($design['virtual']))<button class="btn btn--ghost btn--sm" type="submit" form="delete-design" style="color:var(--red)">حذف التصميم</button>@endif
            </div>
        </div>
        <div class="row">
            <div class="seg" role="group" aria-label="لغة المعاينة">
                @foreach ($langs as $k => $l)<button type="button" data-preview-lang="{{ $k }}" aria-pressed="{{ $s['lang'] === $k ? 'true' : 'false' }}">{{ strtoupper($k) }}</button>@endforeach
            </div>
            <button type="button" class="btn btn--outline btn--sm" id="studio-pdf"><x-icon name="download" size="16"/> PDF تجريبي</button>
            <button class="btn btn--primary" type="submit"><x-icon name="check" size="18"/> حفظ التصميم</button>
        </div>
    </div>

    <div class="studio__grid">
        <div class="studio__panel">
            <div class="studio__tabs" role="tablist">
                @foreach (['tpl' => ['layers', 'القالب'], 'style' => ['sparkles', 'الألوان والخط'], 'texts' => ['file-text', 'النصوص'], 'org' => ['award', 'الجهة والتوقيعات'], 'qr' => ['qr', 'QR والتحقق'], 'fm' => ['file-text', 'شهادة تكوين'], 'bi' => ['list', 'الدبلوم ثنائي اللغة'], 'bg' => ['eye', 'تصميم خاص']] as $k => [$icon, $label])
                    <button type="button" role="tab" data-tab="{{ $k }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}"><x-icon :name="$icon" size="16"/> {{ $label }}</button>
                @endforeach
            </div>

            <section class="studio__pane" data-pane="tpl">
                <input type="hidden" name="template" value="{{ $s['template'] }}" data-bind>
                <div class="form-grid">
                    <div class="field"><label for="type">نوع الشهادة (النص التلقائي)</label><select class="select" id="type" name="type" data-bind>@foreach ($types as $k => $l)<option value="{{ $k }}" @selected($s['type'] === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="field"><label for="lang">اللغة الافتراضية للشهادات</label><select class="select" id="lang" name="lang" data-bind>@foreach ($langs as $k => $l)<option value="{{ $k }}" @selected($s['lang'] === $k)>{{ $l }}</option>@endforeach</select></div>
                </div>
                <div class="studio__gallery" id="studio-gallery" role="listbox" aria-label="القوالب"></div>
            </section>

            <section class="studio__pane" data-pane="style" hidden>
                <div class="form-grid">
                    <div class="field"><label for="color">اللون الأساسي</label><input class="input color-input" type="color" id="color" name="color" value="{{ $s['color'] }}" data-bind></div>
                    <div class="field"><label for="color2">لون الزخرفة</label><input class="input color-input" type="color" id="color2" name="color2" value="{{ $s['color2'] }}" data-bind></div>
                    <div class="field"><label for="ink">لون الاسم</label><input class="input color-input" type="color" id="ink" name="ink" value="{{ $s['ink'] }}" data-bind></div>
                </div>
                <div class="palettes" aria-label="ألوان جاهزة">
                    @foreach ([['#3a2a9e', '#d99a0b', 'نيلي وذهبي'], ['#0f5c4a', '#c9a227', 'زمردي'], ['#7a1f3d', '#c9a227', 'عنابي'], ['#141b34', '#d4af37', 'كحلي فاخر'], ['#1d4ed8', '#38bdf8', 'أزرق'], ['#111827', '#10b981', 'فحمي وأخضر'], ['#a6461f', '#e9a83c', 'طيني'], ['#6d28d9', '#ec4899', 'بنفسجي']] as [$c1, $c2, $n])
                        <button type="button" class="palette" data-palette="{{ $c1 }},{{ $c2 }}" title="{{ $n }}"><i style="background:{{ $c1 }}"></i><i style="background:{{ $c2 }}"></i><span>{{ $n }}</span></button>
                    @endforeach
                </div>
                <div class="form-grid">
                    <div class="field"><label for="font">الخط</label><select class="select" id="font" name="font" data-bind><option value="default" @selected($s['font'] === 'default')>Tajawal / Inter</option><option value="serif" @selected($s['font'] === 'serif')>Serif كلاسيكي</option></select></div>
                    <div class="field"><label for="nameStyle">كتابة الاسم</label><select class="select" id="nameStyle" name="nameStyle" data-bind>@foreach (['bold' => 'عريض', 'script' => 'مائل أنيق', 'caps' => 'أحرف كبيرة'] as $k => $l)<option value="{{ $k }}" @selected($s['nameStyle'] === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="field"><label for="scale">حجم النصوص: <output data-out="scale">{{ $s['scale'] }}</output>%</label><input type="range" id="scale" name="scale" min="80" max="120" value="{{ $s['scale'] }}" data-bind></div>
                </div>
                <label class="check field"><input type="checkbox" name="prefix" value="1" @checked($s['prefix']) data-bind> اللقب قبل الاسم (السيد / السيدة)</label>
                <label class="check field"><input type="checkbox" name="showLogo" value="1" @checked($s['showLogo']) data-bind> إظهار الشعار</label>
                <label class="check field"><input type="checkbox" name="showNumber" value="1" @checked($s['showNumber']) data-bind> إظهار الرمز أعلى الشهادة أيضًا</label>
            </section>

            <section class="studio__pane" data-pane="texts" hidden>
                <p class="hint" style="margin-top:0">اترك الحقل فارغًا لاستعمال النص التلقائي حسب نوع الشهادة واللغة (يظهر كنص رمادي). المتغيرات: <code>{name}</code> <code>{course}</code> <code>{dur}</code> <code>{hours}</code> <code>{org}</code> <code>{city}</code> <code>{date}</code> <code>{code}</code></p>
                <div class="seg seg--block" role="tablist">
                    @foreach ($langs as $k => $l)<button type="button" data-text-lang="{{ $k }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}">{{ $l }}</button>@endforeach
                </div>
                @foreach ($langs as $k => $l)
                    <div data-text-pane="{{ $k }}" @unless ($loop->first) hidden @endunless>
                        <div class="form-grid">
                            <div class="field"><label for="t-{{ $k }}-1">العنوان (السطر 1)</label><input class="input" id="t-{{ $k }}-1" name="texts[{{ $k }}][title1]" value="{{ $s['texts'][$k]['title1'] ?? '' }}" maxlength="60" dir="{{ $k === 'ar' ? 'rtl' : 'ltr' }}" data-bind data-auto="title1" data-lang="{{ $k }}"></div>
                            <div class="field"><label for="t-{{ $k }}-2">العنوان (السطر 2)</label><input class="input" id="t-{{ $k }}-2" name="texts[{{ $k }}][title2]" value="{{ $s['texts'][$k]['title2'] ?? '' }}" maxlength="60" dir="{{ $k === 'ar' ? 'rtl' : 'ltr' }}" data-bind data-auto="title2" data-lang="{{ $k }}"></div>
                        </div>
                        <div class="field"><label for="t-{{ $k }}-i">العبارة قبل الاسم</label><input class="input" id="t-{{ $k }}-i" name="texts[{{ $k }}][intro]" value="{{ $s['texts'][$k]['intro'] ?? '' }}" maxlength="160" dir="{{ $k === 'ar' ? 'rtl' : 'ltr' }}" data-bind data-auto="intro" data-lang="{{ $k }}"></div>
                        <div class="field"><label for="t-{{ $k }}-b">نص الشهادة</label><textarea class="textarea" id="t-{{ $k }}-b" name="texts[{{ $k }}][body]" rows="4" maxlength="600" dir="{{ $k === 'ar' ? 'rtl' : 'ltr' }}" data-bind data-auto="body" data-lang="{{ $k }}">{{ $s['texts'][$k]['body'] ?? '' }}</textarea></div>
                    </div>
                @endforeach
            </section>

            <section class="studio__pane" data-pane="org" hidden>
                @include('admin.certificates._upload', ['k' => 'logo', 'label' => 'الشعار (يُستعمل شعار الموقع إن تُرك فارغًا)', 'url' => $img('logo')])
                <x-admin.tr name="org" label="اسم الجهة المانحة (فارغ = اسم الأكاديمية)" :value="$s['org']" :max="120"/>
                <x-admin.tr name="orgDesc" label="وصف الجهة" :value="$s['orgDesc']" :max="160"/>
                <x-admin.tr name="issueCity" label="مدينة الإصدار (حُرّر في …)" :value="$s['issueCity']" :max="60"/>
                <h3 class="studio__h">الموقّع الأول</h3>
                <div class="field"><label for="s1name">الاسم</label><input class="input" id="s1name" name="s1name" value="{{ $s['s1name'] }}" maxlength="80" data-bind dir="auto"></div>
                <x-admin.tr name="s1role" label="الصفة" :value="$s['s1role']" :max="80"/>
                @include('admin.certificates._upload', ['k' => 's1img', 'label' => 'صورة التوقيع (PNG شفاف)', 'url' => $img('s1img')])
                <h3 class="studio__h">الموقّع الثاني</h3>
                <div class="field"><label for="s2name">الاسم</label><input class="input" id="s2name" name="s2name" value="{{ $s['s2name'] }}" maxlength="80" data-bind dir="auto"></div>
                <x-admin.tr name="s2role" label="الصفة" :value="$s['s2role']" :max="80"/>
                @include('admin.certificates._upload', ['k' => 's2img', 'label' => 'صورة التوقيع (PNG شفاف)', 'url' => $img('s2img')])
                <h3 class="studio__h">الختم</h3>
                @include('admin.certificates._upload', ['k' => 'stamp', 'label' => 'صورة الختم (PNG شفاف)', 'url' => $img('stamp')])
            </section>

            <section class="studio__pane" data-pane="qr" hidden>
                <div class="form-grid">
                    <div class="field"><label for="qrPos">مكان رمز QR</label><select class="select" id="qrPos" name="qrPos" data-bind>@foreach (['foot' => 'أسفل الوسط (بين التوقيعين)', 'head' => 'أعلى الشهادة (مكان الرقم)', 'none' => 'بدون QR'] as $k => $l)<option value="{{ $k }}" @selected($s['qrPos'] === $k)>{{ $l }}</option>@endforeach</select></div>
                    <div class="field"><label for="qrSize">حجم QR: <output data-out="qrSize">{{ $s['qrSize'] }}</output>px</label><input type="range" id="qrSize" name="qrSize" min="60" max="160" value="{{ $s['qrSize'] }}" data-bind></div>
                </div>
                <label class="check field"><input type="checkbox" name="showCode" value="1" @checked($s['showCode']) data-bind> كتابة رمز التحقق تحت QR</label>
                <div class="alert alert--info small"><x-icon name="info"/> <span>كل شهادة تحمل رمز تحقق فريدًا (مثل NB-7KQ4-M2XP) ورمز QR يفتح صفحة التحقق مباشرة. المدينة والهاتف لا يُطبعان أبدًا.</span></div>
                <label class="check field"><input type="checkbox" name="publicPdf" value="1" @checked($s['publicPdf'])> السماح للحاصل على الشهادة بتحميلها PDF من صفحة التحقق (فقط إن كان الاسم ظاهرًا في التحقق)</label>
            </section>

            <section class="studio__pane" data-pane="fm" hidden>
                <p class="hint" style="margin-top:0">نصوص قالب «شهادة تكوين» بالفرنسية أو العربية (تُطبع حسب لغة الشهادة). المتغير <code>{org}</code> يُستبدل باسم المؤسسة.</p>
                <button type="button" class="btn btn--outline btn--sm" data-set-template="formation" style="margin-bottom:12px">استعمال قالب «شهادة تكوين»</button>
                <fieldset class="box"><legend class="label">الخانات المطبوعة</legend>
                    @foreach (['birth' => 'تاريخ الازدياد', 'idNumber' => 'رقم البطاقة الوطنية', 'course' => 'التخصص / الدورة', 'duration' => 'المدة', 'date' => 'تاريخ الحصول'] as $k => $l)
                        <label class="check small"><input type="checkbox" name="fmFields[{{ $k }}]" value="1" @checked($s['fmFields'][$k] ?? false)> {{ $l }}</label>
                    @endforeach
                    <p class="hint">«الاسم الكامل» يظهر دائمًا (بالعربية يُستعمل الاسم بالعربية إن وُجد).</p>
                </fieldset>
                <div class="seg seg--block" role="tablist">
                    @foreach ($langs as $k => $l)<button type="button" data-fm-lang="{{ $k }}" aria-pressed="{{ $k === 'fr' ? 'true' : 'false' }}">{{ $l }}</button>@endforeach
                </div>
                @foreach ($langs as $lk => $ll)
                    <div data-fm-pane="{{ $lk }}" @if ($lk !== 'fr') hidden @endif>
                        @foreach (['title' => ['العنوان', 'input'], 'intro' => ['الفقرة الأولى', 'textarea'], 'attest' => ['سطر الإشهاد', 'input'], 'name' => ['تسمية: الاسم', 'input'], 'birth' => ['تسمية: تاريخ الازدياد', 'input'], 'idNumber' => ['تسمية: رقم البطاقة', 'input'], 'course' => ['تسمية: التخصص', 'input'], 'duration' => ['تسمية: المدة', 'input'], 'date' => ['تسمية: تاريخ الحصول', 'input'], 'closing' => ['الجملة الختامية', 'input'], 'sign' => ['نص التوقيع', 'input']] as $fk => [$fl, $ft])
                            <div class="field"><label for="fm-{{ $lk }}-{{ $fk }}">{{ $fl }}</label>
                                @if ($ft === 'textarea')<textarea class="textarea" id="fm-{{ $lk }}-{{ $fk }}" name="fm[{{ $lk }}][{{ $fk }}]" rows="3" maxlength="600" dir="{{ $lk === 'ar' ? 'rtl' : 'ltr' }}">{{ $s['fm'][$lk][$fk] ?? '' }}</textarea>
                                @else<input class="input" id="fm-{{ $lk }}-{{ $fk }}" name="fm[{{ $lk }}][{{ $fk }}]" value="{{ $s['fm'][$lk][$fk] ?? '' }}" maxlength="200" dir="{{ $lk === 'ar' ? 'rtl' : 'ltr' }}">@endif</div>
                        @endforeach
                    </div>
                @endforeach
                @include('admin.certificates._upload', ['k' => 'hdrcenter', 'label' => 'صورة الوسط في الأعلى (شعار أو ختم تملك حق استعماله)', 'url' => $img('hdrcenter')])
                @include('admin.certificates._upload', ['k' => 'hdrimg', 'label' => 'صورة الزاوية اليمنى (اختياري)', 'url' => $img('hdrimg')])
                @include('admin.certificates._upload', ['k' => 'wmimg', 'label' => 'صورة العلامة المائية الكبيرة (فارغ = صورة الوسط أو الشعار)', 'url' => $img('wmimg')])
                <p class="hint">الشعار الأيسر والتوقيع والختم من تبويب «الجهة والتوقيعات». شفافية العلامة المائية من تبويب «الدبلوم ثنائي اللغة».</p>
            </section>

            <section class="studio__pane" data-pane="bi" hidden>
                <p class="hint" style="margin-top:0">نصوص قالب «دبلوم ثنائي اللغة» (الفرنسية يسارًا والعربية يمينًا). الاسم بالعربية ورقم البطاقة وتاريخ الازدياد وفترة الدبلوم تُدخل عند تسجيل كل شهادة.</p>
                <button type="button" class="btn btn--outline btn--sm" data-set-template="diploma" style="margin-bottom:12px">استعمال قالب الدبلوم ثنائي اللغة</button>
                @php $bi = $s['bi']; @endphp
                @foreach ([
                    ['kicker', 'السطر العلوي (فارغ = اسم المؤسسة)', 'ltr', 'input', 120],
                    ['title', 'العنوان بالفرنسية', 'ltr', 'input', 120],
                    ['titleAr', 'العنوان بالعربية (اختياري)', 'rtl', 'input', 120],
                    ['intro', 'الفقرة التمهيدية (فرنسية)', 'ltr', 'textarea', 900],
                    ['stmtFr', 'شهادة المدير (فرنسية — يسار)', 'ltr', 'textarea', 400],
                    ['stmtAr', 'شهادة المدير (عربية — يمين)', 'rtl', 'textarea', 400],
                    ['closing', 'الفقرة الختامية (فرنسية)', 'ltr', 'textarea', 500],
                    ['sig1Ar', 'الموقّع الأول — الصفة بالعربية', 'rtl', 'input', 80],
                    ['sig1Fr', 'الموقّع الأول — الصفة بالفرنسية', 'ltr', 'input', 80],
                    ['sig2Ar', 'الموقّع الثاني — الصفة بالعربية', 'rtl', 'input', 80],
                    ['sig2Fr', 'الموقّع الثاني — الصفة بالفرنسية', 'ltr', 'input', 80],
                    ['noteAr', 'ملاحظة بالعربية أسفل الشهادة (بالأحمر، اختياري)', 'rtl', 'input', 200],
                    ['remark', 'ملاحظة بالفرنسية أسفل الشهادة (اختياري)', 'ltr', 'textarea', 400],
                ] as [$k, $label, $d, $type, $max])
                    <div class="field"><label for="bi-{{ $k }}">{{ $label }}</label>
                        @if ($type === 'textarea')<textarea class="textarea" id="bi-{{ $k }}" name="bi[{{ $k }}]" rows="3" maxlength="{{ $max }}" dir="{{ $d }}">{{ $bi[$k] }}</textarea>
                        @else<input class="input" id="bi-{{ $k }}" name="bi[{{ $k }}]" value="{{ $bi[$k] }}" maxlength="{{ $max }}" dir="{{ $d }}">@endif</div>
                @endforeach
                <p class="hint">صورة الزاوية العلوية تُرفع من تبويب «شهادة تكوين».</p>
                <div class="field"><label for="wm">شفافية العلامة المائية (الشعار في الخلفية): <output data-out="wm">{{ $s['wm'] }}</output>%</label><input type="range" id="wm" name="wm" min="0" max="20" value="{{ $s['wm'] }}" data-bind></div>
            </section>

            <section class="studio__pane" data-pane="bg" hidden>
                <p class="hint" style="margin-top:0">صمّمت شهادتك في Canva أو Photoshop؟ ارفع التصميم كصورة خلفية (A4، دون الاسم والنص) واختر قالب «تصميمي الخاص»، وسنكتب فوقه الاسم والنص ورمز QR تلقائيًا. يمكن أيضًا إضافة الخلفية فوق أي قالب آخر.</p>
                @include('admin.certificates._upload', ['k' => 'bg', 'label' => 'صورة الخلفية (JPG/PNG — 3508×2480 للأفقي أو 2480×3508 للعمودي)', 'url' => $img('bg')])
                <div class="row" style="margin:6px 0 14px">
                    <button type="button" class="btn btn--outline btn--sm" data-set-template="custom_land">استعمال «تصميمي الخاص» أفقي</button>
                    <button type="button" class="btn btn--outline btn--sm" data-set-template="custom_port">عمودي</button>
                </div>
                <div class="form-grid">
                    <div class="field"><label for="padX">الهامش الجانبي للنص: <output data-out="padX">{{ $s['padX'] }}</output>px</label><input type="range" id="padX" name="padX" min="30" max="200" value="{{ $s['padX'] }}" data-bind></div>
                    <div class="field"><label for="padY">الهامش العلوي والسفلي: <output data-out="padY">{{ $s['padY'] }}</output>px</label><input type="range" id="padY" name="padY" min="30" max="200" value="{{ $s['padY'] }}" data-bind></div>
                </div>
                <p class="hint">الهوامش تُطبَّق على قالب «تصميمي الخاص» لتناسب إطار تصميمك.</p>
            </section>
        </div>

        <div class="studio__preview">
            <div class="cert-frame" id="studio-frame"></div>
            <p class="hint" style="text-align:center">معاينة مباشرة ببيانات تجريبية. احفظ لتطبيق التصميم على كل الشهادات.</p>
        </div>
    </div>
</form>
@if ($designId !== 'main' && empty($design['virtual']))<form id="delete-design" method="POST" action="{{ route('admin.certificates.studio.destroy', $designId) }}" data-confirm="حذف هذا التصميم؟ الوثائق التي تستعمله ستستعمل التصميم الافتراضي." hidden>@csrf @method('DELETE')</form>@endif
<form id="make-default" method="POST" action="{{ route('admin.certificates.studio.default', $designId) }}" hidden>@csrf</form>
@endsection
@push('scripts')
<script>window.STUDIO = @json(['samples' => $samples, 'images' => collect(\App\Support\CertStudio::IMAGES)->mapWithKeys(fn ($k) => [$k => $img($k)])->all(), 'siteLogo' => \App\Support\Settings::get('logo_path') ? \App\Support\Media::url(\App\Support\Settings::get('logo_path')) : asset('favicon.svg')]);</script>
<script src="{{ asset('js/cert-studio.js') }}?v={{ filemtime(public_path('js/cert-studio.js')) }}"></script>
@endpush
