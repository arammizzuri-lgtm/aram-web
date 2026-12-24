{{-- Meeting notes: what was decided, numbered, for the client to agree to or
     to say what is not right (the studio then corrects them). --}}
@extends('room.layout')

@section('body')
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>
        <div class="rm-items">
            @forelse ($room->meetings->sortByDesc(fn ($m) => $m->isPending())->values() as $m)
                @php $file = $m->fileExists() ? $v->path('/meetings/'.$m->id) : null; $title = $m->title ?: bival('room_meeting'); @endphp
                <article @class(['rm-item', 'rm-item--pic' => $file]) id="meeting-{{ $m->id }}">
                    @if ($file)
                        @include('room.pic', ['image' => $m->isImage(), 'title' => $title])
                    @endif
                    <div class="rm-item__body">
                        <div>
                            <h2 class="rm-h3" dir="auto">{{ $title }}</h2>
                            <p class="rm-meta"><time datetime="{{ $m->met_on->toDateString() }}">{{ site_date($m->met_on, $lang) }}</time></p>
                            @if (filled($m->attendees))<p class="rm-meta" dir="auto">{{ strtr(bival('room_meeting_who'), ['{who}' => $m->attendees]) }}</p>@endif
                        </div>
                        <ol class="rm-ol">
                            @foreach ($m->decisionList() as $line)<li><bdi>{{ $line }}</bdi></li>@endforeach
                        </ol>
                        @if ($file)<p class="rm-links">@include('room.links')</p>@endif

                        @if ($m->isPending())
                            @include('room.waits', ['text' => 'room_meeting_wait'])
                            @if ($v->decides())
                                @include('room.decide', [
                                    'to' => $v->path('/meetings/'.$m->id), 'field' => 'answer', 'item' => 'meeting-'.$m->id, 'read' => $m->updated_at->timestamp,
                                    'yes' => [\App\Models\RoomMeeting::AGREED, bival('room_meeting_agree')], 'sure' => bival('room_meeting_agree_sure'),
                                    'no' => [\App\Models\RoomMeeting::OBJECTED, bival('room_meeting_object')], 'why' => bival('room_meeting_object_ph'),
                                ])
                            @endif
                        @else
                            @php $yes = $m->status === \App\Models\RoomMeeting::AGREED; @endphp
                            <p @class(['rm-st', 'rm-st--ok' => $yes])><x-rm-i :n="$yes ? 'check' : 'changes'"/>{{ strtr(bival($yes ? 'room_meeting_agreed' : 'room_meeting_objected'), ['{date}' => site_date($m->decided_at ?? $m->updated_at, $lang)]) }}</p>
                            @if (filled($m->client_note))<blockquote class="rm-said" dir="auto">{{ $m->client_note }}</blockquote>@endif
                        @endif
                    </div>
                </article>
            @empty
                <p class="rm-empty">{{ bival('room_no_meetings') }}</p>
            @endforelse
        </div>
    </div>
@endsection
