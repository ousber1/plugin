<!doctype html>
<html lang="ar" dir="rtl">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>{{ $title }}</title></head>
<body style="margin:0;background:#f4f4f7;font-family:Tahoma,Arial,sans-serif;color:#1f2937">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f4f7;padding:24px 12px"><tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5e7eb">
    <tr><td style="background:{{ \App\Support\Settings::get('theme_primary') ?: '#3b2f9e' }};color:#fff;padding:18px 24px;font-size:18px;font-weight:bold;text-align:right">{{ \App\Support\Settings::siteName() }}</td></tr>
    <tr><td style="padding:24px;text-align:right;line-height:1.7">
        <h1 style="font-size:20px;margin:0 0 12px">{{ $title }}</h1>
        @if ($intro)<p style="margin:0 0 14px">{{ $intro }}</p>@endif
        @if ($lines)
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 16px">
            @foreach ($lines as $label => $value)
            <tr><td style="padding:8px;border-bottom:1px solid #f0f0f0;color:#6b7280;width:38%;vertical-align:top">{{ $label }}</td><td style="padding:8px;border-bottom:1px solid #f0f0f0;font-weight:bold" dir="auto">{{ $value }}</td></tr>
            @endforeach
        </table>
        @endif
        @if ($url)<p style="margin:18px 0 0"><a href="{{ $url }}" style="display:inline-block;background:#3b2f9e;color:#fff;text-decoration:none;padding:10px 18px;border-radius:8px">فتح في لوحة التحكم</a></p>@endif
    </td></tr>
    <tr><td style="padding:14px 24px;background:#fafafa;color:#9ca3af;font-size:12px;text-align:right">رسالة آلية من {{ url('/') }}</td></tr>
</table>
</td></tr></table>
</body>
</html>
