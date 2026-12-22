@props(['title', 'subtitle', 'link'])
{{-- Tables and inline styles, because that is what email programs understand. --}}
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="color-scheme" content="light"><title>{{ $title }}</title></head>
<body style="margin:0;padding:0;background:#f3f4f6;font-family:Inter,Arial,sans-serif;font-size:15px;line-height:1.5;color:#111827">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6"><tr><td align="center" style="padding:16px 8px">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px"><tr><td style="padding:24px 20px">
<p style="margin:0;font-size:13px;color:#4b5563">{{ app(\App\Domain\Support\Settings::class)->string('company.name') }}</p>
<h1 style="margin:2px 0 0;font-size:22px;line-height:1.3">{{ $title }}</h1>
<p style="margin:2px 0 0;font-size:14px;color:#4b5563">{{ $subtitle }}</p>
{{ $slot }}
<p style="margin:28px 0 0"><a href="{{ $link }}" style="display:inline-block;padding:12px 20px;border-radius:8px;background:#3a3ad6;color:#ffffff;font-weight:600;text-decoration:none">Open in CRM</a></p>
</td></tr></table>
<p style="margin:12px 0 0;font-size:12px;color:#4b5563">An admin chooses who gets this email under Settings, Report emails.</p>
</td></tr></table>
</body>
</html>
