{{-- The room's home: a greeting, the studio's note, where the project is (a
     dimension line: a length to each stage), what waits for them, and the
     latest from the site. Someone let in to post updates can do it here at
     once. When every stage is done (or the project is completed), what they
     keep comes first. --}}
@extends('room.layout')

@section('body')
    @php
        $cover = $project->orderedVariantUrls('lg')[0] ?? null;
        $hour = now('Asia/Baghdad')->hour;
        $hello = $first ? 'room_welcome' : 'room_hello_'.match (true) {
            $hour >= 5 && $hour < 12 => 'morning', $hour >= 12 && $hour < 17 => 'day', default => 'evening',
        };
        $timeline = $v->sees('progress') ? $room->timeline() : collect();
        $now = $timeline->first(fn ($s) => ! $s->isDone());
        $finished = $timeline->isNotEmpty() ? ! $now : $project->statusKey() === 'completed';
        $waiting = $v->member ? collect() : $room->forClient();
        $updates = $v->sees('progress') ? $room->updates()->filter(fn ($u) => $v->seesUpdate($u))->values() : collect();
        $shots = $updates->flatMap(fn ($u) => array_map(null, $u->imageUrls('sm'), $u->imageUrls('thumb'), $u->imageUrls('lg')))->take(5)->values();
        $length = $room->stageLengths();
    @endphp

    @if ($cover)
        <img class="rm-photo" src="{{ $cover }}" alt="" style="object-position: {{ $project->coverPosition() }}">
    @endif

    <div class="rm-wrap">
        <div class="rm-hello">
            <h1 class="rm-h1">{{ strtr(bival($hello), ['{name}' => $v->name()]) }}</h1>
            <p class="rm-hello__project"><bdi>{{ $name }}</bdi></p>
        </div>

        @if (filled($room->note) && ! $v->member)
            <div class="rm-letter">
                @if ($face = \App\Support\Architect::portrait())<img src="{{ $face }}" width="48" height="48" alt="">@endif
                <div>
                    <p class="rm-text" dir="auto">{{ $room->note }}</p>
                    <p class="rm-meta">{{ bival('room_architect') }}</p>
                </div>
            </div>
        @endif

        @if ($v->posts())
            @include('room.post')
        @endif

        @if ($finished)
            <section class="rm-sec">
                <h2 class="rm-h2">{{ bival('room_done_title') }}</h2>
                <p class="rm-lead">{{ bival('room_done_text') }}</p>
                <div class="rm-book">
                    @foreach (['materials' => 'room_mat_title', 'documents' => 'room_nav_docs', 'progress' => 'room_site_all'] as $s => $text)
                        @isset($menu[$s])<a href="{{ $v->path('/'.$s) }}"><x-rm-i :n="$s"/><b>{{ bival($text) }}</b></a>@endisset
                    @endforeach
                </div>
            </section>
        @elseif ($now)
            <a class="rm-dim" href="{{ $v->path('/progress') }}">
                <span class="rm-dim__line" aria-hidden="true">
                    @foreach ($timeline as $s)
                        <i style="--w:{{ $length[$s->id] }};--p:{{ $s->percent }}%" @class(['is-done' => $s->isDone(), 'is-now' => $s->is($now)])><u></u>@if ($s->is($now))<b dir="ltr">{{ $s->percent }}%</b>@endif @if ($loop->last)<u class="is-end"></u>@endif</i>
                    @endforeach
                </span>
                <span class="rm-dim__names" aria-hidden="true">
                    @foreach ($timeline as $s)
                        <span style="--w:{{ $length[$s->id] }}" @class(['is-now' => $s->is($now)]) dir="auto">{{ $s->name }}</span>
                    @endforeach
                </span>
                <span class="rm-dim__now">
                    @if ($end = $now->plannedEnd())
                        {!! strtr(e(bival('room_stage_until')), ['{stage}' => '<b>'.e($now->name).'</b>', '{date}' => e(site_date($end, $lang))]) !!}
                    @else
                        <b>{{ $now->name }}</b>
                    @endif
                </span>
            </a>
        @endif

        @if ($waiting->isNotEmpty())
            <section class="rm-turn">
                <h2 class="rm-h2">{{ bival('room_turn') }}</h2>
                <ul>
                    @foreach ($waiting as $w)
                        <li><a href="{{ $v->path('/'.$w['section']).'#'.$w['type'].'-'.$w['id'] }}">
                            <span>
                                <b dir="auto">{{ $w['title'] ?: bival('room_meeting') }}</b>
                                <small>{!! strtr(e(bival('room_turn_'.$w['type'])), ['{price}' => '<bdi>'.e((float) $w['amount'] > 0 ? $room->money($w['amount'], $lang) : bival('room_change_free')).'</bdi>']) !!}</small>
                            </span>
                            <span class="rm-turn__go">{{ bival('room_go_'.(in_array($w['type'], ['meeting', 'document'], true) ? 'read' : $w['type'])) }}</span>
                        </a></li>
                    @endforeach
                </ul>
            </section>
        @elseif (! $v->member && ! $finished)
            <p class="rm-calm"><x-rm-i n="check"/>{{ bival('room_calm') }}</p>
        @endif

        @if ($latest = $updates->first())
            <section class="rm-sec">
                <div class="rm-sec__top">
                    <h2 class="rm-h2">{{ bival('room_site_latest') }}</h2>
                    <a class="rm-link" href="{{ $v->path('/progress') }}">{{ bival('room_site_all') }}</a>
                </div>
                @if ($shots->isNotEmpty())
                    @include('room.shots', ['shots' => $shots, 'home' => true])
                @endif
                @if ($latest->anyTitle())<h3 class="rm-h3" dir="auto">{{ $latest->anyTitle() }}</h3>@endif
                @if ($latest->anyNote())<p class="rm-text rm-clip" dir="auto">{{ $latest->anyNote() }}</p>@endif
                @include('room.byline', ['u' => $latest])
            </section>
        @endif

        <div class="rm-sec">@include('room.arch')</div>
    </div>
@endsection
