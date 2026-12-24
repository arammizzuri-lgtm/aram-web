{{-- Something happened in a client's room (App\Mail\RoomActivity), told to the
     studio in the look of the journal's e-mails. Inline styles and tables
     only: mail apps ignore stylesheets. --}}
@php
    /** @var \App\Models\ClientRoom $room */
    $font = "Montserrat,-apple-system,'Segoe UI',Helvetica,Arial,sans-serif";
    $accent = ['good' => '#3F7A50', 'warn' => '#A8461C'][$tone] ?? '#E8B834';
    $btn = "display:inline-block;margin:0 8px 8px 0;padding:14px 22px;font:700 14px/1.2 {$font};text-decoration:none;";
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width">
    <meta name="color-scheme" content="light only">
</head>
<body style="margin:0;padding:32px 12px;background:#F6F3EE;font:15px/1.7 {!! $font !!};color:#221E1A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#FFFFFF;">
    <tr><td style="height:6px;background:{{ $accent }};font-size:0;line-height:0;">&nbsp;</td></tr>
    <tr><td style="padding:28px 36px 0;">
        <table role="presentation" cellpadding="0" cellspacing="0"><tr>
            <td width="46" style="vertical-align:middle;"><img src="{{ url('images/mail/logo-mark.png') }}" width="40" height="39" alt="" style="display:block;border:0;"></td>
            <td style="vertical-align:middle;padding-left:12px;">
                <div style="font-size:15px;font-weight:700;line-height:1.3;">{{ $room->project->name }}</div>
                <div style="font-size:13px;color:#6E675E;line-height:1.5;">The room of {{ $room->client_name }}</div>
            </td>
        </tr></table>
    </td></tr>
    <tr><td style="padding:26px 36px 32px;">
        <h1 style="margin:0 0 18px;font-size:22px;line-height:1.4;font-weight:700;">{{ $headline }}</h1>
        @if (filled($words))
            <div style="margin-bottom:20px;padding:16px 18px;background:#F6F3EE;white-space:pre-line;" dir="auto">{{ $words }}</div>
        @endif
        @foreach ($photos as $photo)
            <img src="{{ $photo }}" alt="" width="528" style="display:block;width:100%;height:auto;margin-bottom:8px;border:0;">
        @endforeach
        <div style="margin-top:22px;">
            <a href="{{ $adminUrl }}" style="{{ $btn }}background:#E8B834;color:#221E1A;">Open the room</a>
            @if ($whatsapp)
                <a href="{{ $whatsapp }}" style="{{ $btn }}background:#FFFFFF;color:#221E1A;border:1px solid #221E1A;">WhatsApp {{ $who }}</a>
            @endif
        </div>
    </td></tr>
</table>
<p style="max-width:600px;margin:18px auto 0;text-align:center;color:#8C857B;font-size:12px;">Sent by your website when something happens in a client’s room.</p>
</body>
</html>
