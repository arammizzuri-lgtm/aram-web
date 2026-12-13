{{-- The welcome a new journal reader receives after the footer's sign-up (App\Mail\JournalMail, no essay). --}}
@php
    use App\Mail\JournalMail;
    $rtl = in_array($lang, ['ku', 'ar'], true);
    $dir = $rtl ? 'rtl' : 'ltr';
    $font = $rtl ? "'Noto Kufi Arabic',Tahoma,'Segoe UI',Arial,sans-serif" : "Montserrat,-apple-system,'Segoe UI',Helvetica,Arial,sans-serif";
    $align = $rtl ? 'right' : 'left';
    $ls = fn ($px) => $rtl ? '0' : $px;   // spaced capitals in English only; Kurdish and Arabic letters must join
    $t = fn ($k) => JournalMail::t($k, $lang);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $dir }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width">
    <meta name="color-scheme" content="light only">
</head>
<body style="margin:0;padding:32px 12px;background:#F6F3EE;font-family:{!! $font !!};color:#221E1A;">
{{-- the preview line mail apps show beside the subject --}}
<div style="display:none;max-height:0;overflow:hidden;">{{ $t('welcome_promise') }}</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#FFFFFF;" dir="{{ $dir }}">
    <tr><td style="height:6px;background:#E8B834;font-size:0;line-height:0;">&nbsp;</td></tr>

    {{-- masthead: the mark, the name, and what this is --}}
    <tr><td style="padding:32px 44px 26px;text-align:{{ $align }};">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}"><tr>
            <td width="46" style="vertical-align:middle;"><img src="{{ $logo }}" width="40" height="39" alt="" style="display:block;border:0;"></td>
            <td style="vertical-align:middle;padding-{{ $rtl ? 'right' : 'left' }}:12px;text-align:{{ $align }};">
                <div style="font-size:15px;font-weight:700;letter-spacing:{{ $ls('3px') }};line-height:1.2;">{{ $rtl ? JournalMail::t('signature', $lang) : 'ARAM MIZURI' }}</div>
                <div style="font-size:11px;font-weight:600;letter-spacing:{{ $ls('4px') }};color:#8A6212;line-height:1.6;">{{ ['en' => 'THE JOURNAL', 'ku' => 'ڕۆژنامە', 'ar' => 'المجلة'][$lang] ?? 'THE JOURNAL' }}</div>
            </td>
        </tr></table>
        <div style="height:1px;background:#221E1A;margin-top:24px;font-size:0;line-height:0;">&nbsp;</div>
    </td></tr>

    {{-- the welcome --}}
    <tr><td style="padding:10px 44px 6px;text-align:{{ $align }};">
        <div style="font-size:12px;font-weight:700;letter-spacing:{{ $ls('4px') }};color:#8A6212;text-transform:uppercase;">{{ $t('welcome_kicker') }}</div>
        <h1 style="margin:10px 0 20px;font-size:30px;line-height:1.3;font-weight:700;color:#221E1A;">{{ $title }}</h1>
        <p style="margin:0 0 16px;font-size:16px;line-height:1.8;color:#221E1A;">{{ $text }}</p>
        <p style="margin:0;font-size:16px;line-height:1.8;color:#4A443D;">{{ $t('welcome_promise') }}</p>
    </td></tr>

    {{-- what arrives: four kinds of writing, numbered like a drawing's notes --}}
    <tr><td style="padding:34px 44px 8px;text-align:{{ $align }};">
        <div style="font-size:12px;font-weight:700;letter-spacing:{{ $ls('4px') }};color:#6E675E;text-transform:uppercase;padding-bottom:12px;border-bottom:1px solid #E6E0D6;">{{ $t('welcome_list') }}</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}">
            @foreach ($t('welcome_items') as $i => [$name, $about])
                <tr>
                    <td width="52" style="padding:18px 0;border-bottom:1px solid #E6E0D6;vertical-align:top;font-size:22px;font-weight:700;color:#C89A1E;font-family:Montserrat,-apple-system,'Segoe UI',Arial,sans-serif;" dir="ltr">{{ sprintf('%02d', $i + 1) }}</td>
                    <td style="padding:18px 0;border-bottom:1px solid #E6E0D6;vertical-align:top;text-align:{{ $align }};">
                        <div style="font-size:16px;font-weight:700;line-height:1.4;color:#221E1A;">{{ $name }}</div>
                        <div style="font-size:14px;line-height:1.7;color:#4A443D;margin-top:4px;">{{ $about }}</div>
                    </td>
                </tr>
            @endforeach
        </table>
    </td></tr>

    {{-- a first read: the newest essays --}}
    @if ($latest->isNotEmpty())
        <tr><td style="padding:34px 44px 0;text-align:{{ $align }};">
            <div style="font-size:12px;font-weight:700;letter-spacing:{{ $ls('4px') }};color:#6E675E;text-transform:uppercase;padding-bottom:12px;">{{ $t('welcome_latest') }}</div>
            @foreach ($latest as $essay)
                <a href="{{ $essay->url($lang) }}" style="display:block;text-decoration:none;color:#221E1A;background:#F6F3EE;padding:18px 20px;margin-bottom:10px;border-{{ $rtl ? 'right' : 'left' }}:3px solid #E8B834;">
                    <span style="display:block;font-size:12px;color:#8A6212;font-weight:600;" dir="ltr">{{ $essay->date?->format($rtl ? 'Y/n/j' : 'j M Y') }}</span>
                    <span style="display:block;font-size:16px;font-weight:700;line-height:1.5;margin-top:4px;">{{ $essay->tr('title', $lang) }}</span>
                </a>
            @endforeach
        </td></tr>
    @endif

    {{-- the way in, and who it is from --}}
    <tr><td style="padding:28px 44px 40px;text-align:{{ $align }};">
        <a href="{{ $link }}" style="display:inline-block;padding:15px 28px;background:#E8B834;color:#221E1A;font-family:{!! $font !!};font-size:14px;font-weight:700;letter-spacing:{{ $ls('1px') }};text-decoration:none;">{{ $button }}</a>
        <div style="height:1px;background:#E6E0D6;margin:36px 0 22px;font-size:0;line-height:0;">&nbsp;</div>
        <div style="font-size:17px;font-weight:700;color:#221E1A;">{{ $t('signature') }}</div>
        <div style="font-size:13px;color:#6E675E;margin-top:2px;">{{ $t('signature_role') }}</div>
    </td></tr>
</table>

<p style="max-width:600px;margin:20px auto 0;text-align:center;color:#8C857B;font-size:12px;line-height:1.7;" dir="{{ $dir }}">
    {{ $t('why') }}<br>
    <a href="{{ $leaveUrl }}" style="color:#8A6212;">{{ $t('leave') }}</a>
</p>
</body>
</html>
