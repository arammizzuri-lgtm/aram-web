@php
    /**
     * @var \App\Models\ClientRoom $room
     * @var \App\Models\Project $project
     * @var \Illuminate\Support\Collection<int, \App\Models\ProjectUpdate> $updates
     * @var \Illuminate\Support\Collection<int, \Illuminate\Support\Collection<int, \App\Models\RoomComment>> $comments
     * @var bool $preview  a signed-in studio account, looking without the PIN
     */
    $lang = site_lang();
    $isKu = site_rtl($lang);   // right to left: Kurdish or Arabic
    $name = bi($project->name, $project->name_ku, $project->name_ar);
    $brand = trim(explode('|', bival('seo_title'))[0]);
    $base = site_url('/room/'.$room->token);
    $cover = $project->orderedVariantUrls('lg')[0] ?? null;
    $fill = fn (string $key, array $with) => str_replace(array_keys($with), array_values($with), bival($key));

    $drawings = $room->drawings;
    $payments = $room->payments;
    $waiting = $drawings->filter->isPending()->count();
    $changes = $room->changes;
    $openChanges = $changes->filter->isOpen()->count();
    $choices = $room->choices;
    $toChoose = $choices->filter->isPending()->count();
    $picked = $choices->reject->isPending();
    $meetings = $room->meetings;
    $timeline = $room->timeline();
    $documents = $room->documents;
    $toRead = $documents->filter(fn ($d) => $d->needs_reading && ! $d->read_at)->count();
    $shelf = $documents->groupBy('group')->sortBy(fn ($docs, $group) => array_search($group, array_keys(\App\Models\RoomDocument::GROUPS)));
    $now = $timeline->first(fn ($s) => ! $s->isDone()) ?? $timeline->last();
    $span = fn (?\DateTimeInterface $a, ?\DateTimeInterface $b) => collect([$a, $b])->filter()->map(fn ($d) => site_date($d, $lang))->join(' – ');
    // "+7" isolated left to right, or Kurdish shows "7+"
    $plusDays = fn (string $key, int $n) => str_replace('{days}', '<bdi dir="ltr">+'.$n.'</bdi>', e(bival($key)));
    $toConfirm = $meetings->filter->isPending()->count();
    $totals = $room->paymentTotals();
    $flash = session('room_flash');
    // every progress photo, for the viewer (each update's set steps on its own)
    $photos = $updates->flatMap(fn ($u) => $u->imageUrls('lg'))->values()->all();
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}" dir="{{ $isKu ? 'rtl' : 'ltr' }}">
<head>
    @include('partials.room-head', ['roomTitle' => $name.' — '.$brand])
</head>
<body class="pp pp--lite pp--room">

    @include('partials.page-top', ['otherUrl' => site_url('/room/'.$room->token, $isKu ? 'en' : 'ku'), 'backHref' => site_url('/'), 'backLabel' => bival('careers_home'), 'withSaved' => false, 'withMenu' => false])

    @if ($preview)
        <p class="rm-preview" dir="ltr">
            <b>Studio preview</b> — this is what {{ $room->client_name }} sees once they enter the PIN.
            Approving drawings and commenting are left to them.
        </p>
    @endif

    <main>
        <section class="pp-hero rm-hero" data-always-dark>
            @if ($cover)
                <img class="pp-hero__img" src="{{ $cover }}" alt="" decoding="async" style="object-position: {{ $project->coverPosition() }}">
            @endif
            <div class="pp-hero__shade" aria-hidden="true"></div>
            <div class="pp-hero__text">
                <p class="pp-label">{{ bival('room_label') }}</p>
                <h1 class="pp-hero__title"><bdi>{{ $name }}</bdi></h1>
                <p class="rm-hero__hello">{{ $fill('room_welcome', ['{name}' => $room->client_name]) }}</p>
                @if (filled($room->note))
                    <p class="rm-hero__note" dir="auto">{{ $room->note }}</p>
                @endif
            </div>
        </section>

        @if ($now)
            <a class="rm-now" href="#timeline">
                <span class="rm-now__text">{{ $fill('room_now', ['{stage}' => $now->name]) }} — <bdi dir="ltr">{{ $now->percent }}%</bdi></span>
                <span class="rm-bar" aria-hidden="true"><i style="width: {{ $now->percent }}%"></i></span>
            </a>
        @endif

        <nav class="rm-tabs" aria-label="{{ $name }}">
            @if ($timeline->isNotEmpty())
                <a class="rm-tab" href="#timeline">{{ bival('room_nav_timeline') }}</a>
            @endif
            <a class="rm-tab" href="#progress">{{ bival('room_nav_progress') }} <span class="rm-tab__n">{{ $updates->count() }}</span></a>
            <a class="rm-tab" href="#drawings">{{ bival('room_nav_drawings') }}
                @if ($waiting)<span class="rm-tab__n rm-tab__n--ask">{{ $waiting }}</span>@else<span class="rm-tab__n">{{ $drawings->count() }}</span>@endif
            </a>
            <a class="rm-tab" href="#changes">{{ bival('room_nav_changes') }}
                @if ($openChanges)<span class="rm-tab__n rm-tab__n--ask">{{ $openChanges }}</span>@elseif ($changes->isNotEmpty())<span class="rm-tab__n">{{ $changes->count() }}</span>@endif
            </a>
            <a class="rm-tab" href="#choices">{{ bival('room_nav_choices') }}
                @if ($toChoose)<span class="rm-tab__n rm-tab__n--ask">{{ $toChoose }}</span>@elseif ($choices->isNotEmpty())<span class="rm-tab__n">{{ $choices->count() }}</span>@endif
            </a>
            <a class="rm-tab" href="#meetings">{{ bival('room_nav_meetings') }}
                @if ($toConfirm)<span class="rm-tab__n rm-tab__n--ask">{{ $toConfirm }}</span>@elseif ($meetings->isNotEmpty())<span class="rm-tab__n">{{ $meetings->count() }}</span>@endif
            </a>
            <a class="rm-tab" href="#documents">{{ bival('room_nav_docs') }}
                @if ($toRead)<span class="rm-tab__n rm-tab__n--ask">{{ $toRead }}</span>@elseif ($documents->isNotEmpty())<span class="rm-tab__n">{{ $documents->count() }}</span>@endif
            </a>
            <a class="rm-tab" href="#payments">{{ bival('room_nav_payments') }}
                @if ($payments->isNotEmpty())<span class="rm-tab__n">{{ $totals['percent'] }}%</span>@endif
            </a>
        </nav>

        @if ($flash)
            <p class="rm-flash" role="status">{{ bival($flash) }}</p>
        @endif

        {{-- The timeline: each stage with its planned dates (pushed by accepted
             changes), when it really started and finished, and how far along. --}}
        @if ($timeline->isNotEmpty())
            <section class="rm-section" id="timeline">
                <h2 class="pp-label">{{ bival('room_nav_timeline') }}</h2>
                <ol class="rm-stages">
                    @foreach ($timeline as $s)
                        <li class="rm-stage {{ $s->isDone() ? 'rm-stage--done' : ($s->is($now) ? 'rm-stage--now' : '') }}">
                            <p class="rm-stage__head">
                                <b dir="auto">{{ $s->name }}</b>
                                @if ($s->isLate())<span class="rm-badge rm-badge--late">{{ bival('room_stage_late') }}</span>@endif
                                <bdi dir="ltr" class="rm-stage__pc">{{ $s->percent }}%</bdi>
                            </p>
                            <span class="rm-bar" aria-hidden="true"><i style="width: {{ $s->percent }}%"></i></span>
                            @if ($s->planned_start || $s->planned_end)
                                <p class="rm-stage__meta">
                                    {{ $fill('room_stage_planned', ['{dates}' => $span($s->plannedStart(), $s->plannedEnd())]) }}
                                    @if ($s->pushEnd) · {!! $plusDays('room_stage_pushed', $s->pushEnd) !!}@endif
                                </p>
                            @endif
                            @if ($s->started_on || $s->finished_on)
                                <p class="rm-stage__meta">
                                    @if ($s->started_on){{ $fill('room_stage_started', ['{date}' => site_date($s->started_on, $lang)]) }}@endif
                                    @if ($s->started_on && $s->finished_on) · @endif
                                    @if ($s->finished_on){{ $fill('room_stage_finished', ['{date}' => site_date($s->finished_on, $lang)]) }}@endif
                                </p>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </section>
        @endif

        {{-- Progress: every update of the project, the private ones marked, each
             with this room's conversation under it. --}}
        <section class="rm-section" id="progress">
            <h2 class="pp-label">{{ bival('room_nav_progress') }}</h2>
            @forelse ($updates as $u)
                @php $big = $u->imageUrls('lg'); $small = $u->imageUrls('thumb'); @endphp
                <article class="rm-update" id="update-{{ $u->id }}">
                    <p class="rm-update__meta">
                        <time datetime="{{ $u->date->toDateString() }}">{{ site_date($u->date, $lang) }}</time>
                        @if ($u->is_private)<span class="rm-badge">{{ bival('room_private') }}</span>@endif
                    </p>
                    @if (filled($u->title($lang)))
                        <h3 class="rm-update__title" dir="auto">{{ $u->title($lang) }}</h3>
                    @endif
                    @if (filled($u->note($lang)))
                        <p class="rm-update__note" dir="auto">{{ $u->note($lang) }}</p>
                    @endif
                    @if ($big)
                        <div class="pp-step__photos" data-images='@json($big)'>
                            @foreach ($small as $i => $src)
                                <button class="pp-step__photo" type="button" data-open="{{ $i }}" aria-label="{{ site_date($u->date, $lang) }} — {{ $i + 1 }} / {{ count($small) }}">
                                    <img src="{{ $src }}" alt="" loading="lazy" decoding="async">
                                </button>
                            @endforeach
                        </div>
                    @endif

                    <div class="rm-thread">
                        @foreach ($comments[$u->id] ?? [] as $c)
                            <div class="rm-msg {{ $c->from_studio ? 'rm-msg--studio' : 'rm-msg--client' }}">
                                <span class="rm-msg__who">{{ $c->from_studio ? bival('room_studio') : bival('room_you') }} · {{ site_date($c->created_at, $lang) }}</span>
                                <p class="rm-msg__body" dir="auto">{{ $c->body }}</p>
                            </div>
                        @endforeach
                        @unless ($preview)
                            <form class="rm-reply" method="post" action="{{ $base }}/updates/{{ $u->id }}/comments">
                                @csrf
                                <textarea name="body" rows="1" maxlength="2000" required dir="auto" placeholder="{{ bival('room_comment_ph') }}" aria-label="{{ bival('room_comment_ph') }}"></textarea>
                                <button class="pp-act" type="submit">{{ bival('room_comment_send') }}</button>
                            </form>
                        @endunless
                    </div>
                </article>
            @empty
                <p class="rm-empty">{{ bival('room_no_updates') }}</p>
            @endforelse
        </section>

        {{-- Drawings to approve, or send back with what to change. A decision
             stands as given; a revision comes as a new drawing. --}}
        <section class="rm-section" id="drawings">
            <h2 class="pp-label">{{ bival('room_nav_drawings') }}</h2>
            @if ($drawings->isEmpty())
                <p class="rm-empty">{{ bival('room_no_drawings') }}</p>
            @else
                <div class="rm-drawings">
                    @foreach ($drawings as $d)
                        @php
                            $file = $base.'/drawings/'.$d->id;
                            $viewer = ['id' => $d->id, 'title' => $d->title, 'file' => $file, 'pdf' => ! $d->isImage(), 'post' => $file.'/pins', 'pins' => $d->pinData($lang)];
                        @endphp
                        <article class="rm-drawing rm-drawing--{{ $d->status }}" id="drawing-{{ $d->id }}" data-drawing='@json($viewer)'>
                            <a class="rm-drawing__file" href="{{ $file }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_open') }}: {{ $d->title }}">
                                @if ($d->isImage())
                                    <img src="{{ $file }}" alt="" loading="lazy" decoding="async">
                                @else
                                    <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h8l5 5v15H6z"/><path d="M14 2v5h5M9 13h7M9 17h7M9 9h2"/></svg>
                                    <span>PDF</span>
                                @endif
                            </a>
                            <div class="rm-drawing__body">
                                <h3 class="rm-drawing__title" dir="auto">{{ $d->title }}</h3>
                                <p class="rm-drawing__date">{{ site_date($d->created_at, $lang) }}</p>
                                @if (filled($d->note))
                                    <p class="rm-drawing__note" dir="auto">{{ $d->note }}</p>
                                @endif
                                <p class="rm-drawing__links">
                                    <a href="{{ $file }}" target="_blank" rel="noopener noreferrer">{{ bival('room_open') }}</a>
                                    <a href="{{ $file }}?download=1">{{ bival('room_download') }}</a>
                                </p>
                                {{-- comments pinned to spots on it (room-pins.js), numbered --}}
                                @if (! $preview || $d->comments->isNotEmpty())
                                    <button class="pp-act rm-pins-open" type="button" data-pins-open>
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 22s7-6.2 7-12a7 7 0 1 0-14 0c0 5.8 7 12 7 12z"/><circle cx="12" cy="10" r="2.5"/></svg>
                                        {{ bival('room_pins_open') }} <span class="rm-tab__n" data-count hidden></span>
                                    </button>
                                @endif
                                <ol class="rm-marks"></ol>

                                @if ($d->isPending())
                                    <p class="rm-status rm-status--pending">{{ bival('room_waiting') }}</p>
                                    @unless ($preview)
                                        <div class="rm-decide">
                                            <form method="post" action="{{ $base }}/drawings/{{ $d->id }}"
                                                  onsubmit="return confirm(this.dataset.sure)" data-sure="{{ bival('room_approve_sure') }}">
                                                @csrf
                                                <input type="hidden" name="decision" value="approved">
                                                <button class="pp-btn rm-approve" type="submit">✓ {{ bival('room_approve') }}</button>
                                            </form>
                                            <details class="rm-changes" @if ($errors->has('note') && old('drawing') == $d->id) open @endif>
                                                <summary class="pp-act">{{ bival('room_changes') }}</summary>
                                                <form method="post" action="{{ $base }}/drawings/{{ $d->id }}">
                                                    @csrf
                                                    <input type="hidden" name="decision" value="changes">
                                                    <input type="hidden" name="drawing" value="{{ $d->id }}">
                                                    <textarea name="note" rows="3" maxlength="2000" required dir="auto" placeholder="{{ bival('room_changes_ph') }}" aria-label="{{ bival('room_changes_ph') }}"></textarea>
                                                    <button class="pp-act" type="submit">{{ bival('room_changes_send') }}</button>
                                                </form>
                                            </details>
                                        </div>
                                    @endunless
                                @else
                                    <p class="rm-status rm-status--{{ $d->status }}">
                                        {{ $d->status === \App\Models\RoomDrawing::APPROVED ? '✓' : '✎' }}
                                        {{ $fill($d->status === \App\Models\RoomDrawing::APPROVED ? 'room_approved' : 'room_changes_asked', ['{date}' => site_date($d->decided_at ?? $d->updated_at, $lang)]) }}
                                    </p>
                                    @if (filled($d->decision_note))
                                        <blockquote class="rm-drawing__said" dir="auto">{{ $d->decision_note }}</blockquote>
                                    @endif
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Changes with a price: offered by the studio, or asked for here and
             priced by it. Accepted, the price becomes a payment stage of its own. --}}
        <section class="rm-section" id="changes">
            <h2 class="pp-label">{{ bival('room_nav_changes') }}</h2>
            @if ($changes->isEmpty())
                <p class="rm-empty">{{ bival('room_no_changes') }}</p>
            @else
                <div class="rm-drawings">
                    @foreach ($changes as $c)
                        @php $file = $c->fileExists() ? $base.'/changes/'.$c->id : null; @endphp
                        <article class="rm-drawing rm-drawing--{{ $c->isOpen() ? 'pending' : $c->status }} @unless ($file) rm-drawing--text @endunless" id="change-{{ $c->id }}">
                            @if ($file)
                                <a class="rm-drawing__file" href="{{ $file }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_open') }}: {{ $c->title }}">
                                    @if ($c->isImage())
                                        <img src="{{ $file }}" alt="" loading="lazy" decoding="async">
                                    @else
                                        <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h8l5 5v15H6z"/><path d="M14 2v5h5M9 13h7M9 17h7M9 9h2"/></svg>
                                        <span>PDF</span>
                                    @endif
                                </a>
                            @endif
                            <div class="rm-drawing__body">
                                <h3 class="rm-drawing__title" dir="auto">{{ $c->title }}</h3>
                                <p class="rm-drawing__date">{{ site_date($c->created_at, $lang) }}@if ($c->asked_by_client) · {{ bival('room_change_by_you') }}@endif</p>
                                @if (filled($c->details))
                                    <p class="rm-drawing__note" dir="auto">{{ $c->details }}</p>
                                @endif
                                @if ($c->price !== null)
                                    <p class="rm-change__price">
                                        <bdi>{{ $c->price > 0 ? $room->money($c->price, $lang) : bival('room_change_free') }}</bdi>
                                        @if ($c->extra_days)<span>{!! $plusDays('room_change_days', (int) $c->extra_days) !!}</span>@endif
                                    </p>
                                @endif
                                @if (filled($c->note))
                                    <div class="rm-msg rm-msg--studio rm-change__note">
                                        <span class="rm-msg__who">{{ bival('room_studio') }}</span>
                                        <p class="rm-msg__body" dir="auto">{{ $c->note }}</p>
                                    </div>
                                @endif
                                @if ($file)
                                    <p class="rm-drawing__links">
                                        <a href="{{ $file }}" target="_blank" rel="noopener noreferrer">{{ bival('room_open') }}</a>
                                        <a href="{{ $file }}?download=1">{{ bival('room_download') }}</a>
                                    </p>
                                @endif

                                @if ($c->status === \App\Models\RoomChange::ASKED)
                                    <p class="rm-status rm-status--pending">{{ bival('room_change_wait') }}</p>
                                @elseif ($c->isOpen())
                                    <p class="rm-status rm-status--pending">{{ bival('room_waiting') }}</p>
                                    @unless ($preview)
                                        <div class="rm-decide">
                                            <form method="post" action="{{ $base }}/changes/{{ $c->id }}"
                                                  onsubmit="return confirm(this.dataset.sure)" data-sure="{{ bival('room_change_accept_sure') }}">
                                                @csrf
                                                <input type="hidden" name="decision" value="accepted">
                                                <input type="hidden" name="v" value="{{ $c->updated_at->timestamp }}">
                                                <button class="pp-btn rm-approve" type="submit">✓ {{ bival('room_change_accept') }}</button>
                                            </form>
                                            <details class="rm-changes" @if ($errors->has('note') && old('change') == $c->id) open @endif>
                                                <summary class="pp-act">{{ bival('room_change_decline') }}</summary>
                                                <form method="post" action="{{ $base }}/changes/{{ $c->id }}">
                                                    @csrf
                                                    <input type="hidden" name="decision" value="declined">
                                                    <input type="hidden" name="change" value="{{ $c->id }}">
                                                    <input type="hidden" name="v" value="{{ $c->updated_at->timestamp }}">
                                                    <textarea name="note" rows="3" maxlength="2000" required dir="auto" placeholder="{{ bival('room_change_decline_ph') }}" aria-label="{{ bival('room_change_decline_ph') }}"></textarea>
                                                    <button class="pp-act" type="submit">{{ bival('room_changes_send') }}</button>
                                                </form>
                                            </details>
                                        </div>
                                    @endunless
                                @else
                                    @php $yes = $c->status === \App\Models\RoomChange::ACCEPTED; @endphp
                                    <p class="rm-status rm-status--{{ $c->status }}">
                                        {{ $yes ? '✓' : '✕' }}
                                        {{ $fill($yes ? 'room_change_accepted' : 'room_change_declined', ['{date}' => site_date($c->decided_at ?? $c->updated_at, $lang)]) }}@if ($yes && $c->room_payment_id) · <a href="#payments">{{ bival('room_change_in_payments') }}</a>@endif
                                    </p>
                                    @if (filled($c->decline_note))
                                        <blockquote class="rm-drawing__said" dir="auto">{{ $c->decline_note }}</blockquote>
                                    @endif
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
            @unless ($preview)
                <details class="rm-changes rm-change-ask" @if ($errors->has('title')) open @endif>
                    <summary class="pp-act">+ {{ bival('room_change_ask') }}</summary>
                    <form method="post" action="{{ $base }}/changes">
                        @csrf
                        <input name="title" maxlength="160" required dir="auto" value="{{ old('title') }}" placeholder="{{ bival('room_changes_ph') }}" aria-label="{{ bival('room_changes_ph') }}">
                        <textarea name="details" rows="3" maxlength="2000" dir="auto" placeholder="{{ bival('room_change_details_ph') }}" aria-label="{{ bival('room_change_details_ph') }}">{{ old('details') }}</textarea>
                        <button class="pp-act" type="submit">{{ bival('room_changes_send') }}</button>
                    </form>
                </details>
            @endunless
        </section>

        {{-- Finish choices: one option to pick for each, final once picked (the
             studio can reopen it); an extra cost becomes a payment stage. --}}
        <section class="rm-section" id="choices">
            <h2 class="pp-label">{{ bival('room_nav_choices') }}</h2>
            @if ($choices->isEmpty())
                <p class="rm-empty">{{ bival('room_no_choices') }}</p>
            @else
                @if ($picked->isNotEmpty())
                    <div class="rm-picks">
                        <h3 class="rm-picks__title">{{ bival('room_choice_summary') }}</h3>
                        <ul>
                            @foreach ($picked as $c)
                                <li>
                                    <a href="#choice-{{ $c->id }}" dir="auto">{{ $c->title }}</a>
                                    <b dir="auto">{{ $c->chosen?->name }}</b>
                                    <time datetime="{{ $c->decided_at?->toDateString() }}">{{ site_date($c->decided_at ?? $c->updated_at, $lang) }}</time>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="rm-drawings">
                    @foreach ($choices as $c)
                        <article class="rm-drawing rm-drawing--text @if ($c->isPending()) rm-drawing--pending @endif" id="choice-{{ $c->id }}">
                            <div class="rm-drawing__body">
                                <h3 class="rm-drawing__title" dir="auto">{{ $c->title }}</h3>
                                @if (filled($c->note))
                                    <p class="rm-drawing__note" dir="auto">{{ $c->note }}</p>
                                @endif
                                @if ($c->isPending())
                                    <p class="rm-status rm-status--pending">{{ bival('room_waiting') }}</p>
                                    @if ($preview)
                                        <div class="rm-options">
                                            @foreach ($c->options as $o)
                                                @include('partials.room-option', ['radio' => false])
                                            @endforeach
                                        </div>
                                    @else
                                        <form method="post" action="{{ $base }}/choices/{{ $c->id }}"
                                              onsubmit="return confirm(this.dataset.sure)" data-sure="{{ bival('room_choice_sure') }}">
                                            @csrf
                                            <input type="hidden" name="v" value="{{ $c->version() }}">
                                            <div class="rm-options">
                                                @foreach ($c->options as $o)
                                                    @include('partials.room-option', ['radio' => true])
                                                @endforeach
                                            </div>
                                            <div class="rm-choose">
                                                <textarea name="note" rows="2" maxlength="2000" dir="auto" placeholder="{{ bival('room_choice_note_ph') }}" aria-label="{{ bival('room_choice_note_ph') }}"></textarea>
                                                <button class="pp-btn rm-approve" type="submit">✓ {{ bival('room_choice_confirm') }}</button>
                                            </div>
                                        </form>
                                    @endif
                                @else
                                    @if ($o = $c->chosen)
                                        <div class="rm-options rm-options--chosen">
                                            @include('partials.room-option', ['radio' => false])
                                        </div>
                                    @endif
                                    <p class="rm-status rm-status--approved">
                                        ✓ {{ $fill('room_choice_chosen', ['{date}' => site_date($c->decided_at ?? $c->updated_at, $lang)]) }}@if ($c->room_payment_id) · <a href="#payments">{{ bival('room_change_in_payments') }}</a>@endif
                                    </p>
                                    @if (filled($c->client_note))
                                        <blockquote class="rm-drawing__said" dir="auto">{{ $c->client_note }}</blockquote>
                                    @endif
                                @endif
                            </div>
                        </article>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- Meeting notes: what was decided, numbered, for the client to agree
             to or to say what is not right (the studio then corrects them). --}}
        <section class="rm-section" id="meetings">
            <h2 class="pp-label">{{ bival('room_nav_meetings') }}</h2>
            @forelse ($meetings as $m)
                @if ($loop->first)<div class="rm-drawings">@endif
                @php $file = $m->fileExists() ? $base.'/meetings/'.$m->id : null; @endphp
                <article class="rm-drawing @if ($m->isPending()) rm-drawing--pending @endif @unless ($file) rm-drawing--text @endunless" id="meeting-{{ $m->id }}">
                    @if ($file)
                        <a class="rm-drawing__file" href="{{ $file }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_open') }}: {{ $m->title ?: bival('room_meeting') }}">
                            @if ($m->isImage())
                                <img src="{{ $file }}" alt="" loading="lazy" decoding="async">
                            @else
                                <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 2h8l5 5v15H6z"/><path d="M14 2v5h5M9 13h7M9 17h7M9 9h2"/></svg>
                                <span>PDF</span>
                            @endif
                        </a>
                    @endif
                    <div class="rm-drawing__body">
                        <h3 class="rm-drawing__title" dir="auto">{{ $m->title ?: bival('room_meeting') }}</h3>
                        <p class="rm-drawing__date"><time datetime="{{ $m->met_on->toDateString() }}">{{ site_date($m->met_on, $lang) }}</time></p>
                        @if (filled($m->attendees))
                            <p class="rm-drawing__note" dir="auto">{{ $fill('room_meeting_who', ['{who}' => $m->attendees]) }}</p>
                        @endif
                        <ol class="rm-decisions" dir="auto">
                            @foreach ($m->decisionList() as $line)
                                <li>{{ $line }}</li>
                            @endforeach
                        </ol>
                        @if ($file)
                            <p class="rm-drawing__links">
                                <a href="{{ $file }}" target="_blank" rel="noopener noreferrer">{{ bival('room_open') }}</a>
                                <a href="{{ $file }}?download=1">{{ bival('room_download') }}</a>
                            </p>
                        @endif

                        @if ($m->isPending())
                            <p class="rm-status rm-status--pending">{{ bival('room_meeting_wait') }}</p>
                            @unless ($preview)
                                <div class="rm-decide">
                                    <form method="post" action="{{ $base }}/meetings/{{ $m->id }}"
                                          onsubmit="return confirm(this.dataset.sure)" data-sure="{{ bival('room_meeting_agree_sure') }}">
                                        @csrf
                                        <input type="hidden" name="answer" value="agreed">
                                        <input type="hidden" name="v" value="{{ $m->updated_at->timestamp }}">
                                        <button class="pp-btn rm-approve" type="submit">✓ {{ bival('room_meeting_agree') }}</button>
                                    </form>
                                    <details class="rm-changes" @if ($errors->has('note') && old('meeting') == $m->id) open @endif>
                                        <summary class="pp-act">{{ bival('room_meeting_object') }}</summary>
                                        <form method="post" action="{{ $base }}/meetings/{{ $m->id }}">
                                            @csrf
                                            <input type="hidden" name="answer" value="objected">
                                            <input type="hidden" name="meeting" value="{{ $m->id }}">
                                            <input type="hidden" name="v" value="{{ $m->updated_at->timestamp }}">
                                            <textarea name="note" rows="3" maxlength="2000" required dir="auto" placeholder="{{ bival('room_meeting_object_ph') }}" aria-label="{{ bival('room_meeting_object_ph') }}"></textarea>
                                            <button class="pp-act" type="submit">{{ bival('room_changes_send') }}</button>
                                        </form>
                                    </details>
                                </div>
                            @endunless
                        @else
                            @php $yes = $m->status === \App\Models\RoomMeeting::AGREED; @endphp
                            <p class="rm-status rm-status--{{ $yes ? 'approved' : 'changes' }}">
                                {{ $yes ? '✓' : '✎' }}
                                {{ $fill($yes ? 'room_meeting_agreed' : 'room_meeting_objected', ['{date}' => site_date($m->decided_at ?? $m->updated_at, $lang)]) }}
                            </p>
                            @if (filled($m->client_note))
                                <blockquote class="rm-drawing__said" dir="auto">{{ $m->client_note }}</blockquote>
                            @endif
                        @endif
                    </div>
                </article>
                @if ($loop->last)</div>@endif
            @empty
                <p class="rm-empty">{{ bival('room_no_meetings') }}</p>
            @endforelse
        </section>

        {{-- The documents shelf, in fixed groups: the studio's papers and what
             the client adds; "I have read it" where the studio asks. --}}
        <section class="rm-section" id="documents">
            <h2 class="pp-label">{{ bival('room_nav_docs') }}</h2>
            @forelse ($shelf as $group => $docs)
                <h3 class="rm-docs__group">{{ bival('room_doc_'.$group) }}</h3>
                <ul class="rm-docs">
                    @foreach ($docs as $doc)
                        @php $file = $base.'/documents/'.$doc->id; @endphp
                        <li class="rm-doc" id="document-{{ $doc->id }}">
                            <a class="rm-doc__icon" href="{{ $file }}" target="_blank" rel="noopener noreferrer" tabindex="-1" aria-hidden="true">
                                <svg viewBox="0 0 24 24"><path d="M6 2h8l5 5v15H6z"/><path d="M14 2v5h5M9 13h7M9 17h7M9 9h2"/></svg>
                            </a>
                            <div class="rm-doc__body">
                                <a class="rm-doc__title" href="{{ $file }}" target="_blank" rel="noopener noreferrer" dir="auto">{{ $doc->title }}</a>
                                <p class="rm-doc__meta">
                                    {{ site_date($doc->created_at, $lang) }}@if ($doc->from_client) · {{ bival('room_doc_from_you') }}@endif
                                    @if ($doc->expires_on)
                                        · <span @class(['rm-doc__expiry' => $doc->isExpired() || $doc->expiresSoon()])>{{ $fill($doc->isExpired() ? 'room_doc_expired' : 'room_doc_expires', ['{date}' => site_date($doc->expires_on, $lang)]) }}</span>
                                    @endif
                                    · <a href="{{ $file }}?download=1">{{ bival('room_download') }}</a>
                                </p>
                                @if ($doc->needs_reading && $doc->read_at)
                                    <p class="rm-status rm-status--approved">✓ {{ $fill('room_doc_read_on', ['{date}' => site_date($doc->read_at, $lang)]) }}</p>
                                @elseif ($doc->needs_reading)
                                    <p class="rm-status rm-status--pending">{{ bival('room_doc_please_read') }}</p>
                                    @unless ($preview)
                                        <form class="rm-decide" method="post" action="{{ $file }}/read"
                                              onsubmit="return confirm(this.dataset.sure)" data-sure="{{ bival('room_doc_read_sure') }}">
                                            @csrf
                                            <button class="pp-btn rm-approve" type="submit">✓ {{ bival('room_doc_read') }}</button>
                                        </form>
                                    @endunless
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @empty
                <p class="rm-empty">{{ bival('room_no_docs') }}</p>
            @endforelse
            @unless ($preview)
                <details class="rm-changes rm-change-ask" @if ($errors->hasAny(['doc_title', 'file'])) open @endif>
                    <summary class="pp-act">+ {{ bival('room_doc_add') }}</summary>
                    <form method="post" action="{{ $base }}/documents" enctype="multipart/form-data">
                        @csrf
                        <input name="doc_title" maxlength="160" required dir="auto" value="{{ old('doc_title') }}" placeholder="{{ bival('room_doc_title_ph') }}" aria-label="{{ bival('room_doc_title_ph') }}">
                        <input type="file" name="file" required accept="application/pdf,image/jpeg,image/png,image/webp" aria-describedby="rmDocHint">
                        <p @class(['rm-doc__hint', 'rm-doc__hint--error' => $errors->has('file')]) id="rmDocHint">{{ bival('room_doc_file_hint') }}</p>
                        <button class="pp-act" type="submit">{{ bival('room_changes_send') }}</button>
                    </form>
                </details>
            @endunless
        </section>

        {{-- Payment stages: the studio's record, shown — nothing is paid here. --}}
        <section class="rm-section" id="payments">
            <h2 class="pp-label">{{ bival('room_nav_payments') }}</h2>
            @if ($payments->isEmpty())
                <p class="rm-empty">{{ bival('room_no_payments') }}</p>
            @else
                <div class="rm-paybar" role="img" aria-label="{{ $totals['percent'] }}%"><span style="width: {{ $totals['percent'] }}%"></span></div>
                {{-- each amount isolated, or "$19,000" reads "19,000$" inside Kurdish --}}
                <p class="rm-paysum">{!! str_replace(['{paid}', '{total}'],
                    ['<bdi>'.e($room->money($totals['paid'], $lang)).'</bdi>', '<bdi>'.e($room->money($totals['total'], $lang)).'</bdi>'],
                    e(bival('room_paid_of'))) !!}</p>
                <ol class="rm-pays">
                    @foreach ($payments as $p)
                        <li class="rm-pay rm-pay--{{ $p->state() }}">
                            <span class="rm-pay__dot" aria-hidden="true"></span>
                            <span class="rm-pay__label" dir="auto">{{ $p->label }}</span>
                            <span class="rm-pay__amount"><bdi>{{ $room->money($p->amount, $lang) }}</bdi></span>
                            <span class="rm-pay__state">
                                @if ($p->isPaid())
                                    {{ $fill('room_pay_paid', ['{date}' => site_date($p->paid_on, $lang)]) }}
                                @elseif ($p->isOverdue())
                                    {{ $fill('room_pay_overdue', ['{date}' => site_date($p->due_on, $lang)]) }}
                                @elseif ($p->due_on)
                                    {{ $fill('room_pay_due', ['{date}' => site_date($p->due_on, $lang)]) }}
                                @else
                                    {{ bival('room_pay_due_open') }}
                                @endif
                                @if ($p->receiptExists())
                                    · <a href="{{ $base }}/receipts/{{ $p->id }}" target="_blank" rel="noopener noreferrer">{{ bival('room_pay_receipt') }}</a>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ol>
            @endif
        </section>

        @if ($wa = whatsapp_url($fill('room_wa_text', ['{name}' => $room->client_name, '{project}' => $name])))
            <section class="rm-cta">
                <a class="pp-btn pp-btn--wa" href="{{ $wa }}" target="_blank" rel="noopener noreferrer">
                    @include('partials.icon-whatsapp')
                    <span>{{ bival('room_wa') }}</span>
                </a>
            </section>
        @endif
    </main>

    @include('partials.page-foot')

    {{-- The progress photos' viewer (project.js), as on a project page. --}}
    <dialog class="pp-lightbox" id="ppLightbox" data-images='@json($photos)' aria-label="{{ $name }}">
        <img class="pp-lightbox__img" alt="">
        <span class="pp-lightbox__count" aria-live="polite"></span>
        <button class="pp-lightbox__btn pp-lightbox__close" type="button" aria-label="Close">✕</button>
        <button class="pp-lightbox__btn pp-lightbox__prev" type="button" aria-label="Previous image">←</button>
        <button class="pp-lightbox__btn pp-lightbox__next" type="button" aria-label="Next image">→</button>
    </dialog>

    {{-- A drawing, with the comments pinned to it (room-pins.js); read-only in the studio's preview. --}}
    @if ($drawings->isNotEmpty())
        <dialog class="rm-pins" id="rmPins" aria-label="{{ bival('room_nav_drawings') }}" @if ($preview) data-readonly @endif
                data-pdfjs="{{ asset('vendor/presentations/pdf.min.js') }}" data-worker="{{ asset('vendor/presentations/pdf.worker.min.js') }}"
                data-error="{{ bival('room_pins_error') }}" data-open-label="{{ bival('room_open') }}">
            <header class="rm-pins__bar">
                <h2 class="rm-pins__title" dir="auto"></h2>
                <span class="rm-pins__pages" dir="ltr" hidden>
                    <button class="rm-pins__btn" type="button" data-go="-1" aria-label="Previous page">‹</button>
                    <span class="rm-pins__page"></span>
                    <button class="rm-pins__btn" type="button" data-go="1" aria-label="Next page">›</button>
                </span>
                <span class="rm-pins__zoom" dir="ltr">
                    <button class="rm-pins__btn" type="button" data-zoom="-1" aria-label="Zoom out">−</button>
                    <button class="rm-pins__btn" type="button" data-zoom="1" aria-label="Zoom in">+</button>
                </span>
                <button class="rm-pins__btn" type="button" data-close aria-label="Close">✕</button>
            </header>
            <div class="rm-pins__view">
                <div class="rm-pins__sheet"></div>
                <p class="rm-pins__loading">{{ bival('room_pins_loading') }}</p>
            </div>
            <aside class="rm-pins__side">
                <p class="rm-pins__hint">
                    @if ($preview)
                        <span dir="ltr">Studio preview — the client's comments, numbered on the drawing. Tap a number to read one; answer it in the admin, under Conversation.</span>
                    @else
                        {{ bival('room_pins_hint') }}
                    @endif
                </p>
                <div class="rm-thread rm-pins__thread"></div>
                @unless ($preview)
                    <form class="rm-reply rm-pins__form" hidden>
                        @csrf
                        <textarea name="body" rows="2" maxlength="2000" required dir="auto" placeholder="{{ bival('room_pins_ph') }}" aria-label="{{ bival('room_pins_ph') }}"></textarea>
                        <button class="pp-act" type="submit">{{ bival('room_comment_send') }}</button>
                    </form>
                    <p class="rm-pins__error" role="alert" hidden></p>
                @endunless
            </aside>
        </dialog>
        <script src="{{ asset('room-pins.js') }}?v={{ filemtime(public_path('room-pins.js')) }}" defer></script>
    @endif

    <script src="{{ asset('project.js') }}?v={{ filemtime(public_path('project.js')) }}" defer></script>
</body>
</html>
