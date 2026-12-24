{{-- Finishes to choose: the options side by side, one to pick for each — final
     once picked (the studio can reopen it); an extra cost becomes a payment
     stage. What was chosen stays below. --}}
@extends('room.layout')

@section('body')
    @php [$open, $chosen] = $room->choices->partition(fn ($c) => $c->isPending()); @endphp
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>
        <div class="rm-items">
            @foreach ($open as $c)
                <article class="rm-item" id="choice-{{ $c->id }}">
                    <div class="rm-item__body">
                        <h2 class="rm-h3" dir="auto">{{ $c->title }}</h2>
                        @if (filled($c->note))<p class="rm-text" dir="auto">{{ $c->note }}</p>@endif
                        @include('room.waits')
                        @if ($v->decides())
                            <form class="rm-choose" method="post" action="{{ $v->path('/choices/'.$c->id) }}" data-sure="{{ bival('room_choice_sure') }}">
                                @csrf
                                <input type="hidden" name="v" value="{{ $c->version() }}">
                                <div class="rm-opts">
                                    @foreach ($c->options as $o)
                                        @include('room.option', ['radio' => true])
                                    @endforeach
                                </div>
                                <div class="rm-form">
                                    <textarea name="note" rows="2" maxlength="2000" dir="auto" placeholder="{{ bival('room_choice_note_ph') }}" aria-label="{{ bival('room_choice_note_ph') }}"></textarea>
                                    <button class="rm-btn" type="submit"><x-rm-i n="check"/>{{ bival('room_choice_confirm') }}</button>
                                </div>
                            </form>
                        @else
                            <div class="rm-opts">
                                @foreach ($c->options as $o)
                                    @include('room.option', ['radio' => false])
                                @endforeach
                            </div>
                        @endif
                    </div>
                </article>
            @endforeach
            @if ($room->choices->isEmpty())
                <p class="rm-empty">{{ bival('room_no_choices') }}</p>
            @endif
        </div>

        @if ($chosen->isNotEmpty())
            <section @class(['rm-sec' => $open->isNotEmpty()])>
                @if ($open->isNotEmpty() && ! $v->member)<h2 class="rm-h2 rm-sec__top">{{ bival('room_choice_summary') }}</h2>@endif
                <div class="rm-opts">
                    @foreach ($chosen as $c)
                        <article class="rm-picked" id="choice-{{ $c->id }}">
                            <h3 class="rm-meta" dir="auto">{{ $c->title }}</h3>
                            @if ($o = $c->chosen)
                                @include('room.option', ['radio' => false])
                            @endif
                            <p class="rm-st rm-st--ok"><x-rm-i n="check"/>{{ strtr(bival('room_choice_chosen'), ['{date}' => site_date($c->decided_at ?? $c->updated_at, $lang)]) }}</p>
                            @if ($c->room_payment_id && $v->sees('payments'))<a class="rm-link" href="{{ $v->path('/payments').'#payment-'.$c->room_payment_id }}">{{ bival('room_change_in_payments') }}</a>@endif
                            @if (filled($c->client_note))<blockquote class="rm-said" dir="auto">{{ $c->client_note }}</blockquote>@endif
                        </article>
                    @endforeach
                </div>
            </section>
        @endif
    </div>
@endsection
