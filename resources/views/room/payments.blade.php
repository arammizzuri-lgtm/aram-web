{{-- Payment stages: the studio's record, shown. Nothing is paid here. --}}
@extends('room.layout')

@section('body')
    @php $totals = $room->paymentTotals(); @endphp
    <div class="rm-wrap">
        <header class="rm-head"><h1 class="rm-h1">{{ $label($at) }}</h1></header>
        @if ($room->payments->isEmpty())
            <p class="rm-empty">{{ bival('room_no_payments') }}</p>
        @else
            {{-- each amount isolated, or "$19,000" reads "19,000$" inside Kurdish --}}
            <p class="rm-sum">
                <span>{{ bival('room_pay_sum_paid') }}<b><bdi>{{ $room->money($totals['paid'], $lang) }}</bdi></b></span>
                <span>{{ bival('room_pay_sum_left') }}<b><bdi>{{ $room->money($totals['total'] - $totals['paid'], $lang) }}</bdi></b></span>
            </p>
            <div class="rm-meter" role="img" aria-label="{{ $totals['percent'] }}%"><i style="width:{{ $totals['percent'] }}%"></i></div>
            <ol class="rm-rows">
                @foreach ($room->payments as $p)
                    <li class="rm-row" id="payment-{{ $p->id }}">
                        <div>
                            <b class="rm-h3" dir="auto">{{ $p->label }}</b>
                            @if ($p->isPaid())
                                <p class="rm-st rm-st--ok"><x-rm-i n="check"/>{{ strtr(bival('room_pay_paid'), ['{date}' => site_date($p->paid_on, $lang)]) }}</p>
                            @elseif ($p->isOverdue())
                                <p class="rm-st rm-st--warn"><x-rm-i n="warn"/>{{ strtr(bival('room_pay_overdue'), ['{date}' => site_date($p->due_on, $lang)]) }}</p>
                            @else
                                <p class="rm-st"><x-rm-i n="clock"/>{{ $p->due_on ? strtr(bival('room_pay_due'), ['{date}' => site_date($p->due_on, $lang)]) : bival('room_pay_due_open') }}</p>
                            @endif
                            @if ($p->receiptExists())<a class="rm-link" href="{{ $v->path('/receipts/'.$p->id) }}" target="_blank" rel="noopener noreferrer">{{ bival('room_pay_receipt') }}</a>@endif
                        </div>
                        <bdi class="rm-money rm-row__end">{{ $room->money($p->amount, $lang) }}</bdi>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
@endsection
