{{-- Shared fields for create/edit. $cert (may be new), $fromRequest optional --}}
@php $studio = \App\Support\CertStudio::get(); @endphp
<div class="form-grid">
    <div class="field"><label for="holder_name">الاسم كما يُطبع على الشهادة <span class="req">*</span></label><input class="input" id="holder_name" name="holder_name" value="{{ old('holder_name', $cert->holder_name ?? ($fromRequest?->printed_name ?: $fromRequest?->user?->name)) }}" required maxlength="190" dir="auto"></div>
    <div class="field"><label for="gender">اللقب</label><select class="select" id="gender" name="gender">@foreach (['m' => 'السيد / Monsieur', 'f' => 'السيدة / Madame', 'n' => 'بدون لقب'] as $k => $l)<option value="{{ $k }}" @selected(old('gender', $cert->gender ?? 'm') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="field"><label for="course_title">عنوان الدورة كما يُطبع <span class="req">*</span></label><input class="input" id="course_title" name="course_title" value="{{ old('course_title', $cert->course_title ?? $fromRequest?->course?->tr('title', 'ar')) }}" required maxlength="190" dir="auto"></div>
    <div class="field"><label for="duration">المدة (اختياري)</label><input class="input" id="duration" name="duration" value="{{ old('duration', $cert->duration ?? '') }}" maxlength="60" placeholder="مثال: 120 ساعة" dir="auto"></div>
    <div class="field"><label for="issued_on">تاريخ الإصدار <span class="req">*</span></label><input class="input" type="date" id="issued_on" name="issued_on" value="{{ old('issued_on', isset($cert->issued_on) ? $cert->issued_on->format('Y-m-d') : now()->toDateString()) }}" max="{{ now()->toDateString() }}" required></div>
    <div class="field"><label for="public_note">ملاحظة عامة (تظهر في التحقق)</label><input class="input" id="public_note" name="public_note" value="{{ old('public_note', $cert->public_note ?? '') }}" maxlength="255" dir="auto"></div>
</div>
<fieldset class="box">
    <legend class="label"><x-icon name="user" size="14"/> بيانات الهوية — تُطبع على الشهادة، ولا تظهر في صفحة التحقق العامة</legend>
    <div class="form-grid">
        <div class="field"><label for="holder_name_ar">الاسم بالعربية</label><input class="input" id="holder_name_ar" name="holder_name_ar" value="{{ old('holder_name_ar', $cert->holder_name_ar ?? '') }}" maxlength="190" dir="rtl" placeholder="إدريس الكراد"></div>
        <div class="field"><label for="id_number">رقم البطاقة الوطنية / Numéro d’identification</label><input class="input ltr" id="id_number" name="id_number" value="{{ old('id_number', $cert->id_number ?? '') }}" maxlength="40" placeholder="AB123456"></div>
        <div class="field"><label for="birth_date">تاريخ الازدياد</label><input class="input" type="date" id="birth_date" name="birth_date" value="{{ old('birth_date', isset($cert->birth_date) ? $cert->birth_date->format('Y-m-d') : '') }}"></div>
        <div class="field"><label for="period">فترة الحصول على الدبلوم (اختياري)</label><input class="input ltr" id="period" name="period" value="{{ old('period', $cert->period ?? '') }}" maxlength="40" placeholder="2024/2026"></div>
        <div class="field"><label for="serial">الرقم المطبوع N° (اختياري)</label><input class="input ltr" id="serial" name="serial" value="{{ old('serial', $cert->serial ?? '') }}" maxlength="40" placeholder="يُستعمل رمز التحقق إن تُرك فارغًا"></div>
    </div>
</fieldset>
<fieldset class="box private-box">
    <legend class="label"><x-icon name="lock" size="14"/> بيانات خاصة — تظهر في لوحة التحكم فقط، ولا تظهر أبدًا في صفحة التحقق العامة أو على الشهادة</legend>
    <div class="form-grid">
        <div class="field"><label for="city">المدينة</label><input class="input" id="city" name="city" value="{{ old('city', $cert->city ?? '') }}" maxlength="80" dir="auto"></div>
        <div class="field"><label for="phone">رقم الهاتف</label><input class="input ltr" id="phone" name="phone" value="{{ old('phone', $cert->phone ?? $fromRequest?->user?->phone) }}" maxlength="40" inputmode="tel" placeholder="06XXXXXXXX"></div>
    </div>
</fieldset>
<details class="box" @if (! empty($cert?->lang) || ! empty($cert?->template) || ! empty($cert?->cert_type)) open @endif>
    <summary class="label" style="cursor:pointer">خيارات الطباعة لهذه الشهادة (اختياري)</summary>
    <div class="form-grid" style="margin-top:10px">
        <div class="field"><label for="lang">لغة الشهادة</label><select class="select" id="lang" name="lang"><option value="">الافتراضية ({{ ['ar' => 'العربية', 'fr' => 'Français', 'en' => 'English'][$studio['lang']] }})</option>@foreach (['ar' => 'العربية', 'fr' => 'Français', 'en' => 'English'] as $k => $l)<option value="{{ $k }}" @selected(old('lang', $cert->lang ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="cert_type">نوع الشهادة</label><select class="select" id="cert_type" name="cert_type"><option value="">الافتراضي</option>@foreach (['success' => 'نجاح', 'participation' => 'مشاركة', 'appreciation' => 'شكر وتقدير', 'training' => 'تكوين', 'internship' => 'تدريب', 'work' => 'عمل'] as $k => $l)<option value="{{ $k }}" @selected(old('cert_type', $cert->cert_type ?? '') === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="field"><label for="template">القالب</label><select class="select" id="template" name="template"><option value="">قالب الاستوديو</option>@foreach (\App\Support\CertStudio::TEMPLATES as $t)<option value="{{ $t }}" @selected(old('template', $cert->template ?? '') === $t)>{{ $t }}</option>@endforeach</select></div>
    </div>
    <p class="hint">يُحدَّد التصميم والألوان والتوقيعات من <a href="{{ route('admin.certificates.studio') }}">استوديو الشهادات</a>.</p>
</details>
