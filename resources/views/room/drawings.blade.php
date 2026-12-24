{{-- Drawings: what waits for the client first. Each is approved, or sent back
     with what to change; corrected, it comes as a new version in its place,
     the ones before it folded underneath. --}}
@extends('room.layout')

@section('body')
    @php
        $all = $room->drawings->keyBy('id');
        $drawings = $room->latestDrawings()->sortByDesc(fn ($d) => $d->isPending())->values();
        $before = function ($d) use ($all) {
            $old = collect();
            while (($d = $all->get($d->replaces_id)) && ! $old->contains($d)) {
                $old->push($d);
            }

            return $old;
        };
        $viewer = fn ($d) => [
            'id' => $d->id, 'title' => $d->title, 'file' => $v->path('/drawings/'.$d->id), 'pdf' => ! $d->isImage(),
            'post' => $v->path('/drawings/'.$d->id.'/pins'), 'pins' => $d->pinData($v),
        ];
        $state = fn ($d) => strtr(bival($d->status === \App\Models\RoomDrawing::APPROVED ? 'room_approved' : 'room_changes_asked'), ['{date}' => site_date($d->decided_at ?? $d->updated_at, $lang)]);
    @endphp
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>
        <div class="rm-items">
            @forelse ($drawings as $d)
                @php $file = $v->path('/drawings/'.$d->id); $old = $before($d); @endphp
                <article class="rm-item rm-item--pic" id="drawing-{{ $d->id }}" data-drawing='@json($viewer($d))'>
                    @include('room.pic', ['image' => $d->isImage(), 'title' => $d->title, 'pins' => true])
                    <div class="rm-item__body">
                        <div>
                            <h2 class="rm-h3" dir="auto">{{ $d->title }}</h2>
                            <p class="rm-meta">{{ site_date($d->created_at, $lang) }}@if ($old->isNotEmpty())<span class="rm-tag">{{ bival('room_drawing_new') }}</span>@endif</p>
                        </div>
                        @if (filled($d->note))<p class="rm-text" dir="auto">{{ $d->note }}</p>@endif

                        @if ($d->isPending())
                            @include('room.waits')
                            @if ($v->decides())
                                @include('room.decide', [
                                    'to' => $file, 'field' => 'decision', 'item' => 'drawing-'.$d->id,
                                    'yes' => [\App\Models\RoomDrawing::APPROVED, bival('room_approve')], 'sure' => bival('room_approve_sure'),
                                    'no' => [\App\Models\RoomDrawing::CHANGES, bival('room_changes')], 'why' => bival('room_changes_ph'),
                                ])
                            @endif
                        @else
                            @php $yes = $d->status === \App\Models\RoomDrawing::APPROVED; @endphp
                            <p @class(['rm-st', 'rm-st--ok' => $yes])><x-rm-i :n="$yes ? 'check' : 'changes'"/>{{ $state($d) }}</p>
                            @if (filled($d->decision_note))<blockquote class="rm-said" dir="auto">{{ $d->decision_note }}</blockquote>@endif
                        @endif

                        <p class="rm-links">
                            @if ($v->comments())
                                <button class="rm-link" type="button" data-pins-open><x-rm-i n="pin"/>{{ bival('room_pins_open') }}</button>
                            @endif
                            @include('room.links', ['open' => ! $v->comments()])
                        </p>
                        {{-- the comments pinned to it, numbered (room-pins.js) --}}
                        <ol class="rm-marks"></ol>

                        @if ($old->isNotEmpty())
                            <details class="rm-fold rm-older">
                                <summary class="rm-link">{{ bival('room_drawings_old') }}</summary>
                                <ul class="rm-rows">
                                    @foreach ($old as $o)
                                        <li class="rm-row" id="drawing-{{ $o->id }}" data-drawing='@json($viewer($o))'>
                                            <div>
                                                <b class="rm-h3" dir="auto">{{ $o->title }}</b>
                                                <p class="rm-meta">{{ $o->isPending() ? site_date($o->created_at, $lang) : $state($o) }}</p>
                                                @if (filled($o->decision_note))<p class="rm-text" dir="auto">{{ $o->decision_note }}</p>@endif
                                            </div>
                                            <button class="rm-link rm-row__end" type="button" data-pins-open>{{ bival('room_open') }}</button>
                                            <ol class="rm-marks"></ol>
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        @endif
                    </div>
                </article>
            @empty
                <p class="rm-empty">{{ bival('room_no_drawings') }}</p>
            @endforelse
        </div>
    </div>
    @if ($drawings->isNotEmpty())
        @push('end')
            @include('room.pins')
        @endpush
    @endif
@endsection
