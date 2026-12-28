{{-- A client's page. All it says is worked out in ClientPage; what is long folds, and it works without a script. --}}
@extends('client.frame')
@use('App\Support\PaperWords')
@php
    $word = fn (string $word, array $with = []) => strtr(PaperWords::get($word, $language), $with);
    $begun = $left || $credit || $offers || $orders || $earlier || $services || $payments;
    // "Invoice CI-2026-0001": a number never breaks in two
    $named = fn (string $name) => new \Illuminate\Support\HtmlString(preg_replace('/\S+$/u', '<span class="whole">$0</span>', e($name)));
@endphp

@section('first')
    @if ($looking)
        <p class="looking" lang="en" dir="ltr">You see it as <bdi>{{ $looking['name'] }}</bdi> does. <a href="{{ $looking['url'] }}">Back to the ERP</a></p>
    @endif
@endsection

@section('body')
<main class="page">
    @if ($said)<p class="said" role="status">{{ $word($said) }}</p>@endif

    <section class="left">
        <h1><bdi>{{ $name }}</bdi></h1>
        @if ($left)
            <p>{{ $word('left') }}</p>
            <p class="left__sum">{{ implode(' + ', $left) }}</p>
        @elseif ($credit)
            <p>{{ $word('credit') }}</p>
            <p class="left__sum">{{ implode(' + ', $credit) }}</p>
        @elseif ($begun)
            <p>{{ $word('nothing_left') }}</p>
        @else
            <p>{{ $word('nothing_yet') }}</p>
        @endif
        @if ($credit && $left)<p>{{ $word('credit') }}: <b>{{ implode(' + ', $credit) }}</b></p>@endif
        @if ($before)<p class="sub">{{ $word('before') }}: {{ $before }}</p>@endif
    </section>

    @if ($offers || $orders || $earlier || $services)
        <div class="orders">
            @if ($offers)
                <section id="offer">
                    <h2>{{ $word('waiting') }}</h2>
                    @foreach ($offers as $offer)
                        <article class="card card--yours">
                            <p class="paper__line"><span>{{ $named($offer['name']) }}</span><b>{{ $offer['total'] }}</b></p>
                            <p class="sub">{{ $word('order') }} <bdi class="whole">{{ $offer['order'] }}</bdi>{{ $language === 'ckb' ? '،' : ',' }} <bdi>{{ $offer['date'] }}</bdi></p>
                            <div class="card__do">
                                <a class="btn" href="{{ $offer['url'] }}">{{ $word('see_it') }}</a>
                                <details{{ $asked === $offer['id'] ? ' open' : '' }}>
                                    <summary class="btn btn--gold">{{ $word('accept') }}</summary>
                                    <form method="post" action="{{ route('client.accept', [$token, $offer['id']], false) }}">
                                        <p>{{ $word('accept_sure', ['{total}' => $offer['total']]) }}</p>
                                        @if ($looking)
                                            <p class="sub" lang="en" dir="ltr">Only your client can press this.</p>
                                        @else
                                            <button class="btn btn--gold">{{ $word('accept_yes') }}</button>
                                        @endif
                                    </form>
                                </details>
                            </div>
                        </article>
                    @endforeach
                </section>
            @endif

            @foreach ($orders as $order)
                @include('client.order')
            @endforeach

            @if ($services)
                <section>
                    <h2>{{ $word('services') }}</h2>
                    <div class="card">
                        <ul class="papers">
                            @foreach ($services as $service)
                                <li><a href="{{ $service['url'] }}"><span><bdi>{{ $service['name'] }}</bdi></span><b>{{ $service['total'] }}</b><small>{{ $service['date'] }}</small><small>{{ $service['says'] }}</small></a></li>
                            @endforeach
                        </ul>
                    </div>
                </section>
            @endif

            @if ($earlier)
                <details class="earlier">
                    <summary>{{ $word('earlier_orders') }} ({{ count($earlier) }})</summary>
                    @foreach ($earlier as $order)
                        @include('client.order')
                    @endforeach
                </details>
            @endif
        </div>
    @endif

    @if ($payments)
        <section class="payments">
            <h2>{{ $word('payments') }}</h2>
            <div class="card">
                @foreach (array_filter([array_slice($payments, 0, 5), array_slice($payments, 5)]) as $some)
                    @if (! $loop->first)<details class="fold"><summary>{{ $word('more', ['{count}' => count($some)]) }}</summary>@endif
                    <ul>
                        @foreach ($some as $payment)
                            <li class="paper__line">
                                <span>{{ $payment['date'] }}@if ($payment['back'])<small>{{ $word('money_back') }}</small>@endif</span>
                                <span><b>{{ $payment['amount'] }}</b>@if ($payment['counted'])<small>{{ $word('counted', ['{amount}' => $payment['counted']]) }}</small>@endif</span>
                            </li>
                        @endforeach
                    </ul>
                    @if (! $loop->first)</details>@endif
                @endforeach
            </div>
        </section>
    @endif
</main>
@endsection
