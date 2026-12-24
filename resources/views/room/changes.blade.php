{{-- Changes with a price: offered by the studio, or asked for here and priced
     by it. Accepted, the price becomes a payment stage of its own. --}}
@extends('room.layout')

@section('body')
    @php $changes = $room->getRelationValue('changes')->sortByDesc(fn ($c) => $c->isOpen())->values(); @endphp
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>

        @if ($v->decides())
            <details class="rm-fold rm-panel" id="ask" @if ($errors->has('title')) open @endif>
                <summary class="rm-btn rm-btn--line"><x-rm-i n="plus"/>{{ bival('room_change_ask') }}</summary>
                <form class="rm-form" method="post" action="{{ $v->path('/changes') }}">
                    @csrf
                    <input name="title" maxlength="160" required dir="auto" value="{{ old('title') }}" placeholder="{{ bival('room_changes_ph') }}" aria-label="{{ bival('room_changes_ph') }}">
                    <textarea name="details" rows="3" maxlength="2000" dir="auto" placeholder="{{ bival('room_change_details_ph') }}" aria-label="{{ bival('room_change_details_ph') }}">{{ old('details') }}</textarea>
                    <button class="rm-btn" type="submit">{{ bival('room_changes_send') }}</button>
                </form>
            </details>
        @endif

        <div class="rm-items">
            @forelse ($changes as $c)
                @php $file = $c->fileExists() ? $v->path('/changes/'.$c->id) : null; @endphp
                <article @class(['rm-item', 'rm-item--pic' => $file]) id="change-{{ $c->id }}">
                    @if ($file)
                        @include('room.pic', ['image' => $c->isImage(), 'title' => $c->title])
                    @endif
                    <div class="rm-item__body">
                        <div>
                            <h2 class="rm-h3" dir="auto">{{ $c->title }}</h2>
                            <p class="rm-meta">{{ site_date($c->created_at, $lang) }}@if ($c->asked_by_client)<span class="rm-tag">{{ $v->member ? strtr(bival('room_update_by'), ['{name}' => $room->client_name]) : bival('room_change_by_you') }}</span>@endif</p>
                        </div>
                        @if (filled($c->details))<p class="rm-text" dir="auto">{{ $c->details }}</p>@endif
                        @if ($c->price !== null && $v->prices())
                            <p class="rm-price">
                                <bdi>{{ $c->price > 0 ? $room->money($c->price, $lang) : bival('room_change_free') }}</bdi>
                                @if ($c->extra_days)<span>{!! str_replace('{days}', '<bdi dir="ltr">+'.(int) $c->extra_days.'</bdi>', e(bival('room_change_days'))) !!}</span>@endif
                            </p>
                        @endif
                        @if (filled($c->note))
                            <div class="rm-msg">
                                <span class="rm-msg__who">{{ bival('room_studio') }}</span>
                                <p class="rm-msg__body" dir="auto">{{ $c->note }}</p>
                            </div>
                        @endif
                        @if ($file)<p class="rm-links">@include('room.links')</p>@endif

                        @if ($c->status === \App\Models\RoomChange::ASKED)
                            <p class="rm-st"><x-rm-i n="clock"/>{{ bival('room_change_wait') }}</p>
                        @elseif ($c->isOpen())
                            @include('room.waits')
                            @if ($v->decides())
                                @include('room.decide', [
                                    'to' => $v->path('/changes/'.$c->id), 'field' => 'decision', 'item' => 'change-'.$c->id, 'read' => $c->updated_at->timestamp,
                                    'yes' => [\App\Models\RoomChange::ACCEPTED, bival('room_change_accept')], 'sure' => bival('room_change_accept_sure'),
                                    'no' => [\App\Models\RoomChange::DECLINED, bival('room_change_decline')], 'why' => bival('room_change_decline_ph'),
                                ])
                            @endif
                        @else
                            @php $yes = $c->status === \App\Models\RoomChange::ACCEPTED; @endphp
                            <p @class(['rm-st', 'rm-st--ok' => $yes])><x-rm-i :n="$yes ? 'check' : 'close'"/>{{ strtr(bival($yes ? 'room_change_accepted' : 'room_change_declined'), ['{date}' => site_date($c->decided_at ?? $c->updated_at, $lang)]) }}</p>
                            @if ($yes && $c->room_payment_id && $v->sees('payments'))<a class="rm-link" href="{{ $v->path('/payments').'#payment-'.$c->room_payment_id }}">{{ bival('room_change_in_payments') }}</a>@endif
                            @if (filled($c->decline_note))<blockquote class="rm-said" dir="auto">{{ $c->decline_note }}</blockquote>@endif
                        @endif
                    </div>
                </article>
            @empty
                <p class="rm-empty">{{ bival('room_no_changes') }}</p>
            @endforelse
        </div>
    </div>
@endsection
