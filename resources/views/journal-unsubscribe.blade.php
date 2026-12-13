{{-- Leaving the journal's e-mail list: the link in every JournalMail (SubscribeController::leave / destroy). --}}
@php
    $T = [
        'title' => ['Leave the journal?', 'لە لیستی ڕۆژنامەکە دەرچیت؟', 'إلغاء الاشتراك في المجلة؟'],
        'ask' => ['You will no longer receive our essays by e-mail at', 'چیتر وتارەکانمان بە ئیمەیڵ ناگات بۆ', 'لن تصلك مقالاتنا بالبريد بعد الآن على'],
        'button' => ['Unsubscribe', 'دەرچوون لە لیستەکە', 'إلغاء الاشتراك'],
        'done_title' => ['You have left the list', 'لە لیستەکە دەرچوویت', 'تم إلغاء اشتراكك'],
        'done' => ['We will not e-mail you again. You can sign up again any time at the foot of our website.', 'چیتر ئیمەیڵت بۆ نانێرین. هەر کاتێک بتەوێت دەتوانیت لە خوارەوەی ماڵپەڕەکەمان دووبارە بەشداربیت.', 'لن نراسلك مجدداً. يمكنك الاشتراك من جديد في أي وقت من أسفل موقعنا.'],
        'gone' => ['This link is no longer on our list, so there is nothing to leave.', 'ئەم بەستەرە چیتر لە لیستەکەماندا نییە، کەواتە هیچ شتێک نییە بۆ دەرچوون.', 'هذا الرابط لم يعد في قائمتنا، فلا شيء لإلغائه.'],
        'home' => ['Back to the website', 'گەڕانەوە بۆ ماڵپەڕ', 'العودة إلى الموقع'],
    ];
    $t = fn ($k) => $T[$k][['en' => 0, 'ku' => 1, 'ar' => 2][$lang] ?? 0];
    $rtl = in_array($lang, ['ku', 'ar'], true);
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $rtl ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $done ? $t('done_title') : $t('title') }} · Aram Mizuri</title>
    <style>
        @font-face { font-family: 'Montserrat'; src: url('/fonts/montserrat-latin.woff2') format('woff2'); font-weight: 300 700; }
        @font-face { font-family: 'Noto Kufi Arabic'; src: url('/fonts/noto-kufi-arabic-arabic.woff2') format('woff2'); font-weight: 400 900; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; background: #F6F3EE; color: #221E1A;
            font: 16px/1.7 {!! $rtl ? "'Noto Kufi Arabic', Montserrat" : 'Montserrat' !!}, sans-serif; padding: 24px; box-sizing: border-box; }
        main { max-width: 480px; width: 100%; background: #fff; border-top: 4px solid #E8B834; padding: 36px 32px; box-sizing: border-box; }
        .brand { font-size: 12px; font-weight: 700; letter-spacing: {{ $rtl ? '0' : '4px' }}; padding-bottom: 14px; border-bottom: 1px solid #221E1A; margin-bottom: 26px; }
        h1 { font-size: 24px; line-height: 1.35; margin: 0 0 12px; }
        p { margin: 0 0 24px; color: #4A443D; }
        button, .home { display: inline-block; font-family: inherit; font-size: 14px; font-weight: 700; line-height: 1; padding: 14px 22px; border: 0; cursor: pointer; text-decoration: none; }
        button { background: #E8B834; color: #221E1A; }
        .home { background: none; color: #8A6212; padding-inline: 0; }
        button:focus-visible, .home:focus-visible { outline: 2px solid #8A6212; outline-offset: 3px; }
    </style>
</head>
<body>
<main>
    <div class="brand">{{ \App\Mail\JournalMail::t('brand', $lang) }}</div>
    @if ($done)
        <h1>{{ $t('done_title') }}</h1>
        <p>{{ $t('done') }}</p>
    @elseif ($reader)
        <h1>{{ $t('title') }}</h1>
        <p>{{ $t('ask') }} <bdi>{{ $reader->email }}</bdi>.</p>
        <form method="post" action="{{ $reader->unsubscribeUrl() }}">
            @csrf
            <button type="submit">{{ $t('button') }}</button>
        </form>
    @else
        <h1>{{ $t('done_title') }}</h1>
        <p>{{ $t('gone') }}</p>
    @endif
    <a class="home" href="{{ site_url('/', $lang) }}">{{ $t('home') }}</a>
</main>
</body>
</html>
