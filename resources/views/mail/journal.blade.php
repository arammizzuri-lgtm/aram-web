{{-- A new essay, sent to every journal reader from the essay's page in the admin (App\Mail\JournalMail). --}}
@php
    use App\Mail\JournalMail;
    $rtl = in_array($lang, ['ku', 'ar'], true);
    $dir = $rtl ? 'rtl' : 'ltr';
    $font = $rtl ? "'Noto Kufi Arabic',Tahoma,'Segoe UI',Arial,sans-serif" : "Montserrat,-apple-system,'Segoe UI',Helvetica,Arial,sans-serif";
    $align = $rtl ? 'right' : 'left';
    $ls = fn ($px) => $rtl ? '0' : $px;   // spaced capitals in English only; Kurdish and Arabic letters must join
    $t = fn ($k) => JournalMail::t($k, $lang);
    $dateFormat = $rtl ? 'Y/n/j' : 'j M Y';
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
<div style="display:none;max-height:0;overflow:hidden;">{{ \Illuminate\Support\Str::limit((string) $text, 140) }}</div>

<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#FFFFFF;" dir="{{ $dir }}">
    <tr><td style="height:6px;background:#E8B834;font-size:0;line-height:0;">&nbsp;</td></tr>

    {{-- masthead: the mark, the name, and the date --}}
    <tr><td style="padding:32px 44px 0;text-align:{{ $align }};">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" dir="{{ $dir }}"><tr>
            <td width="46" style="vertical-align:middle;"><img src="{{ $logo }}" width="40" height="39" alt="" style="display:block;border:0;"></td>
            <td style="vertical-align:middle;padding-{{ $rtl ? 'right' : 'left' }}:12px;text-align:{{ $align }};">
                <div style="font-size:15px;font-weight:700;letter-spacing:{{ $ls('3px') }};line-height:1.2;">{{ $rtl ? $t('signature') : 'ARAM MIZURI' }}</div>
                <div style="font-size:11px;font-weight:600;letter-spacing:{{ $ls('4px') }};color:#8A6212;line-height:1.6;">{{ ['en' => 'THE JOURNAL', 'ku' => 'ڕۆژنامە', 'ar' => 'المجلة'][$lang] ?? 'THE JOURNAL' }}</div>
            </td>
            @if ($date)
                <td style="vertical-align:middle;text-align:{{ $rtl ? 'left' : 'right' }};font-size:12px;font-weight:600;color:#6E675E;white-space:nowrap;" dir="ltr">{{ $date->format($dateFormat) }}</td>
            @endif
        </tr></table>
        <div style="height:1px;background:#221E1A;margin-top:24px;font-size:0;line-height:0;">&nbsp;</div>
    </td></tr>

    {{-- the essay: kicker, title, byline --}}
    <tr><td style="padding:30px 44px 0;text-align:{{ $align }};">
        <div style="font-size:12px;font-weight:700;letter-spacing:{{ $ls('4px') }};color:#8A6212;text-transform:uppercase;">{{ $kicker }}</div>
        <h1 style="margin:12px 0 12px;font-size:30px;line-height:1.3;font-weight:700;color:#221E1A;"><a href="{{ $link }}" style="color:#221E1A;text-decoration:none;">{{ $title }}</a></h1>
        <div style="font-size:13px;font-weight:600;color:#6E675E;">{{ $t('essay_by') }}</div>
    </td></tr>

    {{-- its picture, full width of the column --}}
    @if ($image)
        <tr><td style="padding:26px 44px 0;"><a href="{{ $link }}"><img src="{{ $image }}" alt="{{ $title }}" width="512" style="display:block;width:100%;height:auto;border:0;"></a></td></tr>
    @endif

    {{-- what it is about, and the way in --}}
    <tr><td style="padding:26px 44px 8px;text-align:{{ $align }};">
        @if (filled($text))
            <p style="margin:0 0 26px;font-size:16px;line-height:1.85;color:#221E1A;white-space:pre-line;">{{ $text }}</p>
        @endif
        <a href="{{ $link }}" style="display:inline-block;padding:15px 28px;background:#E8B834;color:#221E1A;font-family:{!! $font !!};font-size:14px;font-weight:700;letter-spacing:{{ $ls('1px') }};text-decoration:none;">{{ $button }} {!! $rtl ? '&larr;' : '&rarr;' !!}</a>
    </td></tr>

    {{-- more to read --}}
    @if ($latest->isNotEmpty())
        <tr><td style="padding:38px 44px 0;text-align:{{ $align }};">
            <div style="font-size:12px;font-weight:700;letter-spacing:{{ $ls('4px') }};color:#6E675E;text-transform:uppercase;padding-bottom:12px;">{{ $t('essay_more') }}</div>
            @foreach ($latest as $other)
                <a href="{{ $other->url($lang) }}" style="display:block;text-decoration:none;color:#221E1A;background:#F6F3EE;padding:18px 20px;margin-bottom:10px;border-{{ $rtl ? 'right' : 'left' }}:3px solid #E8B834;">
                    <span style="display:block;font-size:12px;color:#8A6212;font-weight:600;" dir="ltr">{{ $other->date?->format($dateFormat) }}</span>
                    <span style="display:block;font-size:16px;font-weight:700;line-height:1.5;margin-top:4px;">{{ $other->tr('title', $lang) }}</span>
                </a>
            @endforeach
        </td></tr>
    @endif

    {{-- who it is from --}}
    <tr><td style="padding:26px 44px 40px;text-align:{{ $align }};">
        <div style="height:1px;background:#E6E0D6;margin:8px 0 22px;font-size:0;line-height:0;">&nbsp;</div>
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
