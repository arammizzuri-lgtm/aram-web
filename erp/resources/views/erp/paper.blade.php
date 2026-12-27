{{--
    One invoice or price offer: the words come from PaperSheet, and paper.js cuts it into A4 pages.
    A statement is one too (Statement): it has no number and no order, and $parts in place of $rows.
    What was typed by a person stands in a <bdi>, so an English name in a Kurdish line (or the other way round) keeps its order.
    With a $bar it is opened by a client, by itself (ClientPageController).
--}}
@use('App\Support\PaperWords')
@php
    $file = fn (string $name) => asset($name).'?v='.filemtime(public_path($name));
@endphp
<!doctype html>
<html lang="{{ $language }}" dir="{{ $language === 'ckb' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=813">
    <meta name="robots" content="noindex">
    <title>{{ $name }}</title>
    <link rel="stylesheet" href="/fonts/brand-fonts.css">
    <link rel="stylesheet" href="{{ $file('paper.css') }}">
    <script src="{{ $file('paper.js') }}"></script>
    @isset($bar)<script src="{{ $file('client.js') }}" defer></script>@endisset
</head>
<body @isset($bar) class="is-alone" @endisset>
@isset($bar)
    <nav class="bar">
        <a href="{{ $bar['back'] }}">{{ PaperWords::get('back', $language) }}</a>
        <button type="button" data-save>{{ PaperWords::get('save_pdf', $language) }}</button>
        @if ($bar['accept'])<a class="bar__yes" href="{{ $bar['accept'] }}">{{ PaperWords::get('accept', $language) }}</a>@endif
    </nav>
@endisset
<article class="sheet">
    <header class="head" data-first>
        <div class="from">
            <img src="{{ $file('paper-mark.svg') }}" alt="" width="54" height="52">
            <div>
                <p class="from__name"><bdi>{{ $from['name'] }}</bdi></p>
                @foreach ($from['lines'] as $line)<p><bdi>{{ $line }}</bdi></p>@endforeach
            </div>
        </div>
        <div class="what">
            <h1>{{ $title }}</h1>
            @if ($number)<p><bdi>{{ $number }}</bdi></p>@endif
            <p><bdi>{{ $date }}</bdi></p>
            @if ($updated)<p class="is-updated">{{ PaperWords::get('updated', $language) }} <bdi>{{ $updated }}</bdi></p>@endif
        </div>
    </header>

    @if ($stamp)<p class="stamp" data-first>{{ $stamp }}</p>@endif

    <section class="for" data-first>
        <div>
            <p class="for__what">{{ PaperWords::get('for', $language) }}</p>
            <p class="for__name"><bdi>{{ $for['name'] }}</bdi></p>
            @foreach ($for['lines'] as $line)<p><bdi>{{ $line }}</bdi></p>@endforeach
        </div>
        @if ($order)
            <div>
                <p class="for__what">{{ PaperWords::get('order', $language) }}</p>
                <p><bdi>{{ $order }}</bdi></p>
            </div>
        @endif
    </section>

    <p class="again" data-next>{{ $title }} <bdi>{{ $number ?? $date }}</bdi></p>

    @isset ($parts)
        @include('erp.movements')
    @else
    <table>
        <colgroup>
            @if ($photos)<col class="is-photo">@endif
            <col>
            @if ($quantities)<col class="is-quantity"><col class="is-price">@endif
            <col class="is-amount">
        </colgroup>
        {{-- a paper with only a delivery on it needs no names for its columns --}}
        @if ($quantities)
            <thead><tr>
                <th @if ($photos) colspan="2" @endif>{{ PaperWords::get('item', $language) }}</th>
                <th class="is-number">{{ PaperWords::get('quantity', $language) }}</th>
                <th class="is-number">{{ PaperWords::get('price', $language) }}</th>
                <th class="is-number">{{ PaperWords::get('amount', $language) }}</th>
            </tr></thead>
        @endif
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @if ($photos)<td>@if ($row['photo'])<img class="photo" src="{{ $row['photo'] }}" alt="" width="58" height="58">@endif</td>@endif
                    <td @if ($quantities && ! $row['quantity']) colspan="3" @endif>
                        <p class="name"><bdi>{{ $row['name'] }}</bdi></p>
                        @if (filled($row['more']))<p class="more"><bdi>{{ $row['more'] }}</bdi></p>@endif
                    </td>
                    @if ($row['quantity'])<td class="is-number">{{ $row['quantity'] }}</td><td class="is-number">{{ $row['price'] }}</td>@endif
                    <td class="is-number">{{ $row['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @endisset

    <div class="end">
        <dl>
            @foreach ($sums as [$what, $amount])<div><dt>{{ $what }}</dt><dd class="is-number">{{ $amount }}</dd></div>@endforeach
            <img src="{{ $file('paper-line.svg') }}" alt="" width="320" height="12">
            @foreach ($dues ?? [$due] as [$what, $amount])<div class="due"><dt>{{ $what }}</dt><dd>{{ $amount }}</dd></div>@endforeach
        </dl>
        @if (filled($notes))<p class="notes"><bdi>{{ $notes }}</bdi></p>@endif
    </div>

    <footer class="foot"><span><bdi>{{ $from['name'] }}</bdi></span><span data-page="{{ PaperWords::get('page', $language) }}"></span></footer>
</article>
</body>
</html>
