{{-- Progress: the stages with their dates, and every update of the project
     with its photos and this room's conversation under it. --}}
@extends('room.layout')

@section('body')
    @php
        $timeline = $room->timeline();
        $now = $timeline->first(fn ($s) => ! $s->isDone());
        $updates = $room->updates()->filter(fn ($u) => $v->seesUpdate($u))->load('member');
        $threads = $room->comments->whereNotNull('project_update_id')->groupBy('project_update_id');
        $span = fn (?\DateTimeInterface $a, ?\DateTimeInterface $b) => collect([$a, $b])->filter()->map(fn ($d) => site_date($d, $lang))->join(' – ');
    @endphp
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>
        @if ($v->posts())
            @include('room.post')
        @endif

        <div @class(['rm-prog', 'rm-prog--two' => $timeline->isNotEmpty()])>
            @if ($timeline->isNotEmpty())
                <section class="rm-plan" id="stages">
                    <div class="rm-plan__in">
                        <h2 class="rm-h2">{{ bival('room_nav_timeline') }}</h2>
                        <ol class="rm-stages">
                            @foreach ($timeline as $s)
                                <li @class(['rm-stage', 'rm-stage--done' => $s->isDone(), 'rm-stage--now' => $s->is($now), 'rm-stage--ahead' => ! $s->isDone() && ! $s->is($now)])>
                                    <p class="rm-stage__top"><b class="rm-h3" dir="auto">{{ $s->name }}</b>@if ($s->percent || $s->is($now))<bdi dir="ltr">{{ $s->percent }}%</bdi>@endif</p>
                                    @if ($s->planned_start || $s->planned_end)
                                        <p class="rm-meta">{{ strtr(bival('room_stage_planned'), ['{dates}' => $span($s->plannedStart(), $s->plannedEnd())]) }}</p>
                                    @endif
                                    @if ($s->pushEnd)
                                        <p class="rm-meta">{!! str_replace('{days}', '<bdi dir="ltr">+'.$s->pushEnd.'</bdi>', e(bival('room_stage_pushed'))) !!}</p>
                                    @endif
                                    @if ($s->started_on && ! $s->finished_on)
                                        <p class="rm-meta">{{ strtr(bival('room_stage_started'), ['{date}' => site_date($s->started_on, $lang)]) }}</p>
                                    @endif
                                    @if ($s->finished_on)
                                        <p class="rm-meta">{{ strtr(bival('room_stage_finished'), ['{date}' => site_date($s->finished_on, $lang)]) }}</p>
                                    @endif
                                    @if ($s->isLate() && ! $s->isDone())<p class="rm-st rm-st--warn">{{ bival('room_stage_late') }}</p>@endif
                                </li>
                            @endforeach
                        </ol>
                    </div>
                </section>
            @endif

            <section>
                <h2 class="rm-h2 rm-updates__title">{{ bival('room_updates') }}</h2>
                <div class="rm-updates">
                    @forelse ($updates as $u)
                        <article class="rm-update" id="update-{{ $u->id }}">
                            @include('room.byline')
                            @if ($u->anyTitle())<h3 class="rm-h3" dir="auto">{{ $u->anyTitle() }}</h3>@endif
                            @if ($u->anyNote())<p class="rm-text" dir="auto">{{ $u->anyNote() }}</p>@endif
                            @if ($shots = array_map(null, $u->imageUrls('sm'), $u->imageUrls('thumb'), $u->imageUrls('lg')))
                                @include('room.shots', ['shots' => $shots, 'home' => false])
                            @endif
                            <div class="rm-thread">
                                @foreach ($threads[$u->id] ?? [] as $c)
                                    <div @class(['rm-msg', 'rm-msg--mine' => $c->isBy($v)])>
                                        <span class="rm-msg__who">{{ $c->who($v) }}{{ site_rtl($lang) ? '، ' : ', ' }}{{ site_date($c->created_at, $lang) }}</span>
                                        <p class="rm-msg__body" dir="auto">{{ $c->body }}</p>
                                    </div>
                                @endforeach
                            </div>
                            @if ($v->comments())
                                <form class="rm-reply" method="post" action="{{ $v->path('/updates/'.$u->id.'/comments') }}">
                                    @csrf
                                    <textarea name="body" rows="1" maxlength="2000" required dir="auto" placeholder="{{ bival('room_comment_ph') }}" aria-label="{{ bival('room_comment_ph') }}"></textarea>
                                    <button class="rm-btn rm-btn--line rm-btn--small" type="submit">{{ bival('room_comment_send') }}</button>
                                </form>
                            @endif
                            @if ($v->removes($u))
                                <form method="post" action="{{ $v->path('/updates/'.$u->id.'/remove') }}" data-sure="{{ bival('room_post_remove_sure') }}">
                                    @csrf
                                    <button class="rm-link" type="submit">{{ bival('room_post_remove') }}</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p class="rm-empty">{{ bival('room_no_updates') }}</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
@endsection
