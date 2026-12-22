<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $subjectLine }}</title>
</head>
<body style="margin:0;padding:0;background:#f5f5f7;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#1d1d1f;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#f5f5f7;padding:32px 16px;">
    <tr>
        <td align="center">
            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="max-width:560px;background:#ffffff;border-radius:16px;overflow:hidden;">
                <tr>
                    <td style="background:{{ $brandColor }};padding:24px 32px;color:#ffffff;font-size:18px;font-weight:600;">
                        @if ($logo)
                        <img src="{{ $message->embedData($logo['png'], 'logo.png', 'image/png') }}" alt="{{ $restaurantName }}" width="{{ $logo['width'] }}" height="{{ $logo['height'] }}" style="display:block;border:0;color:#ffffff;{{ $logo['plate'] ? 'padding:8px;border-radius:8px;background:'.$logo['plate'].';' : '' }}">
                        @else
                        {{ $restaurantName }}
                        @endif
                    </td>
                </tr>
                <tr>
                    <td style="padding:32px;font-size:15px;line-height:1.6;">
                        {!! $htmlBody !!}
                        @if ($attachmentNote)
                        <p style="margin:24px 0 0;padding:12px 16px;background:#f5f5f7;border-radius:10px;font-size:14px;">{{ $attachmentNote }}</p>
                        @endif
                    </td>
                </tr>
                @if ($footer)
                <tr>
                    <td style="padding:0 32px 32px;font-size:12px;color:#86868b;">{{ $footer }}</td>
                </tr>
                @endif
            </table>
        </td>
    </tr>
</table>
</body>
</html>
