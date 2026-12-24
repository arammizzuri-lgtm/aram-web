{{-- Materials and codes: the project's sample board. Each material with its
     colour, photo or the way an architect draws it, the code to copy, where
     it is, its supplier and its papers; found by a word, a category or a
     room (room.js), and printed as a list to keep. --}}
@extends('room.layout')

@section('body')
    @php
        $names = \App\Models\ProjectMaterial::categories($lang);
        $order = array_flip(array_keys($names));
        $mats = $project->materialsUsed->sortBy(fn ($m) => $order[$m->category] ?? 99)->values();
        $cats = $mats->countBy('category');
        $rooms = $mats->flatMap(fn ($m) => $m->placeNames($lang))->countBy()->sortDesc()->keys();
    @endphp
    <div class="rm-wrap">
        <header class="rm-head rm-head__row">
            <div>
                <h1 class="rm-h1">{{ bival('room_mat_title') }}</h1>
                <p class="rm-lead rm-noprint">{{ bival($mats->isEmpty() ? 'room_no_materials' : 'room_mat_text') }}</p>
                <p class="rm-printed">{{ $name }}. {{ bival('room_architect') }}</p>
            </div>
            @if ($mats->isNotEmpty())
                <button class="rm-btn rm-btn--line rm-btn--small rm-noprint" type="button" data-print><x-rm-i n="print"/>{{ bival('room_mat_print') }}</button>
            @endif
        </header>

        @if ($mats->isNotEmpty())
            <div class="rm-find" data-find>
                <label class="rm-find__box"><x-rm-i n="search"/>
                    <input type="search" data-word autocomplete="off" placeholder="{{ bival('room_mat_search') }}" aria-label="{{ bival('room_mat_search') }}">
                </label>
                <div class="rm-chips">
                    @if ($rooms->count() > 1)
                        <select class="rm-chip" data-room aria-label="{{ bival('room_mat_everywhere') }}">
                            <option value="">{{ bival('room_mat_everywhere') }}</option>
                            @foreach ($rooms as $r)<option>{{ $r }}</option>@endforeach
                        </select>
                    @endif
                    @if ($cats->count() > 1)
                        <button class="rm-chip" type="button" data-cat="" aria-pressed="true">{{ bival('room_mat_all') }} <bdi>{{ $mats->count() }}</bdi></button>
                        @foreach ($cats as $c => $n)
                            <button class="rm-chip" type="button" data-cat="{{ $c }}" aria-pressed="false">{{ $names[$c] ?? $names['other'] }} <bdi>{{ $n }}</bdi></button>
                        @endforeach
                    @endif
                </div>
            </div>

            <div class="rm-mats">
                @foreach ($mats as $m)
                    @php
                        $places = $m->placeNames($lang);
                        $cat = isset($names[$m->category]) ? $m->category : 'other';
                        $img = $m->imageExists() ? $v->path('/materials/'.$m->id.'/image') : null;
                        $tel = phone_digits($m->supplierPhone());
                        $more = whatsapp_url(strtr(bival('room_mat_more_text'), ['{name}' => $v->name(), '{project}' => $name, '{material}' => trim($m->fullName().' '.$m->code)]));
                    @endphp
                    <article class="rm-mat" id="material-{{ $m->id }}" data-cat="{{ $m->category }}" data-rooms='@json($places)' data-words="{{ $m->searchText() }}">
                        @if ($img)
                            <a class="rm-mat__face" href="{{ $img }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_open') }}: {{ $m->fullName() }}"><img src="{{ $img }}" alt="" loading="lazy" decoding="async"></a>
                        @else
                            <span class="rm-mat__face" @if ($m->hex()) style="--c:{{ $m->hex() }}" @endif>@unless ($m->hex())<svg class="rm-m" aria-hidden="true"><use href="#m-{{ $cat }}"/></svg>@endunless</span>
                        @endif
                        <div class="rm-mat__body">
                            <p class="rm-meta">{{ $names[$cat] }}</p>
                            <h2 class="rm-h3" dir="auto">{{ $m->fullName() }}</h2>
                            @if (filled($m->code))
                                <p class="rm-mat__code"><bdi>{{ $m->code }}</bdi>
                                    <button class="rm-copy" type="button" data-copy="{{ $m->code }}" data-done="{{ bival('room_mat_copied') }}"><x-rm-i n="copy"/><span>{{ bival('room_mat_copy') }}</span></button>
                                </p>
                            @endif
                            <p class="rm-meta rm-mat__where" dir="auto">{{ $places ? implode(site_rtl($lang) ? '، ' : ', ', $places) : bival('room_mat_everywhere') }}</p>
                            @if (filled($m->details) || $m->supplierName() || $m->warranty_until || $m->fileExists() || $more)
                                <details class="rm-fold">
                                    <summary>{{ bival('room_mat_details') }}<x-rm-i n="plus"/></summary>
                                    <dl>
                                        @if (filled($m->details))<div><dd dir="auto">{{ $m->details }}</dd></div>@endif
                                        @if ($m->supplierName() || $tel)
                                            <div><dt>{{ bival('room_choice_supplier') }}</dt>
                                                <dd>{{ $m->supplierName() }}@if ($tel)
                                                    <a class="rm-link" href="tel:+{{ $tel }}" dir="ltr">{{ $m->supplierPhone() }}</a>@endif</dd></div>
                                        @endif
                                        @if ($m->warranty_until)<div><dt>{{ bival('room_mat_warranty') }}</dt><dd>{{ site_date($m->warranty_until, $lang) }}</dd></div>@endif
                                        @if ($m->fileExists())<div class="rm-noprint"><dd><a class="rm-link" href="{{ $v->path('/materials/'.$m->id.'/file') }}" target="_blank" rel="noopener noreferrer">{{ bival('room_mat_paper') }}</a></dd></div>@endif
                                        @if ($more)<div class="rm-noprint"><dd><a class="rm-link" href="{{ $more }}" target="_blank" rel="noopener noreferrer">{{ bival('room_mat_more') }}</a></dd></div>@endif
                                    </dl>
                                </details>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
            <p class="rm-empty" data-none role="status" hidden>{{ bival('room_mat_none') }}</p>
        @endif
    </div>
@endsection
