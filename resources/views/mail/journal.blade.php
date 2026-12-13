{{-- What a journal reader receives: the welcome, or a new essay (App\Mail\JournalMail). --}}
@php
    use App\Mail\JournalMail;
    $rtl = in_array($lang, ['ku', 'ar'], true);
    $font = $rtl ? "'Noto Kufi Arabic',Tahoma,'Segoe UI',Arial,sans-serif" : "Montserrat,-apple-system,'Segoe UI',Arial,sans-serif";
    $align = $rtl ? 'right' : 'left';
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width"></head>
<body style="margin:0;padding:24px 12px;background:#F6F3EE;font:15px/1.7 {!! $font !!};color:#221E1A;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#fff;border-top:4px solid #E8B834;" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
    <tr><td style="padding:26px 32px 0;text-align:{{ $align }};">
        <div style="font-size:12px;letter-spacing:{{ $rtl ? '0' : '4px' }};font-weight:700;color:#221E1A;">{{ JournalMail::t('brand', $lang) }}</div>
        <div style="height:1px;background:#221E1A;margin-top:14px;"></div>
    </td></tr>
    @if ($image)
        <tr><td style="padding:24px 32px 0;"><a href="{{ $link }}"><img src="{{ $image }}" alt="" width="536" style="display:block;width:100%;height:auto;border:0;"></a></td></tr>
    @endif
    <tr><td style="padding:26px 32px 32px;text-align:{{ $align }};">
        @if ($kicker)
            <div style="font-size:12px;letter-spacing:{{ $rtl ? '0' : '3px' }};font-weight:700;color:#8A6212;text-transform:uppercase;margin-bottom:8px;">{{ $kicker }}</div>
        @endif
        <h1 style="margin:0 0 14px;font-size:24px;line-height:1.35;font-weight:700;color:#221E1A;">{{ $title }}</h1>
        @if (filled($text))
            <p style="margin:0 0 24px;font-size:15px;color:#4A443D;">{{ $text }}</p>
        @endif
        <a href="{{ $link }}" style="display:inline-block;padding:13px 22px;background:#E8B834;color:#221E1A;font:700 14px/1 {!! $font !!};text-decoration:none;">{{ $button }}</a>
    </td></tr>
</table>
<p style="max-width:600px;margin:16px auto 0;text-align:center;color:#8C857B;font-size:12px;line-height:1.6;" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
    {{ JournalMail::t('why', $lang) }}<br>
    <a href="{{ $leaveUrl }}" style="color:#8A6212;">{{ JournalMail::t('leave', $lang) }}</a>
</p>
</body>
</html>
