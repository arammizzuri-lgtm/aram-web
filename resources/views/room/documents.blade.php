{{-- The documents shelf, in its fixed groups: the studio's papers and what the
     client adds; "I have read it" where the studio asks for it. --}}
@extends('room.layout')

@section('body')
    @php $shelf = collect(\App\Models\RoomDocument::GROUPS)->map(fn ($name, $group) => $room->documents->where('group', $group))->filter->isNotEmpty(); @endphp
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>

        @if ($v->decides())
            <details class="rm-fold rm-panel" id="add" @if ($errors->hasAny(['doc_title', 'file'])) open @endif>
                <summary class="rm-btn rm-btn--line"><x-rm-i n="plus"/>{{ bival('room_doc_add') }}</summary>
                <form class="rm-form" method="post" action="{{ $v->path('/documents') }}" enctype="multipart/form-data">
                    @csrf
                    <input name="doc_title" maxlength="160" required dir="auto" value="{{ old('doc_title') }}" placeholder="{{ bival('room_doc_title_ph') }}" aria-label="{{ bival('room_doc_title_ph') }}">
                    <input type="file" name="file" required accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="rmDocHint"
                           data-mb="{{ \App\Http\Controllers\RoomController::MAX_DOCUMENT_KB / 1024 }}" data-big="{{ bival('room_doc_file_hint') }}">
                    <p @class(['rm-meta', 'rm-error' => $errors->has('file')]) id="rmDocHint">{{ bival('room_doc_file_hint') }}</p>
                    <button class="rm-btn" type="submit">{{ bival('room_changes_send') }}</button>
                </form>
            </details>
        @endif

        @forelse ($shelf as $group => $docs)
            <section class="rm-shelf">
                <h2 class="rm-h2">{{ bival('room_doc_'.$group) }}</h2>
                <ul class="rm-rows">
                    @foreach ($docs as $doc)
                        @php $file = $v->path('/documents/'.$doc->id); $soon = $doc->isExpired() || $doc->expiresSoon(); @endphp
                        <li class="rm-row" id="document-{{ $doc->id }}">
                            <div>
                                <a class="rm-h3" href="{{ $file }}" target="_blank" rel="noopener noreferrer" dir="auto">{{ $doc->title }}</a>
                                <p class="rm-meta">
                                    {{ site_date($doc->created_at, $lang) }}
                                    @if ($doc->from_client)<span class="rm-tag">{{ $v->member ? strtr(bival('room_update_by'), ['{name}' => $room->client_name]) : bival('room_doc_from_you') }}</span>@endif
                                </p>
                                @if ($doc->expires_on)
                                    <p @class(['rm-st', 'rm-st--warn' => $soon])><x-rm-i :n="$soon ? 'warn' : 'clock'"/>{{ strtr(bival($doc->isExpired() ? 'room_doc_expired' : 'room_doc_expires'), ['{date}' => site_date($doc->expires_on, $lang)]) }}</p>
                                @endif
                                @if ($doc->needs_reading && $doc->read_at && ! $v->member)
                                    <p class="rm-st rm-st--ok"><x-rm-i n="check"/>{{ strtr(bival('room_doc_read_on'), ['{date}' => site_date($doc->read_at, $lang)]) }}</p>
                                @endif
                            </div>
                            <p class="rm-links rm-row__end">@include('room.links')</p>
                            @if ($doc->needs_reading && ! $doc->read_at && ! $v->member)
                                <div class="rm-decide">
                                    @include('room.waits', ['text' => 'room_doc_please_read'])
                                    @if ($v->decides())
                                        <form method="post" action="{{ $file }}/read" data-sure="{{ bival('room_doc_read_sure') }}">
                                            @csrf
                                            <button class="rm-btn" type="submit"><x-rm-i n="check"/>{{ bival('room_doc_read') }}</button>
                                        </form>
                                    @endif
                                </div>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @empty
            <p class="rm-empty">{{ bival('room_no_docs') }}</p>
        @endforelse
    </div>
@endsection
