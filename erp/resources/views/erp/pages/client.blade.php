@use('function Filament\Support\generate_href_html')
<x-filament-panels::page>
    <div class="am-two">
        <section class="aram-card" aria-labelledby="erp-left">
            <header class="erp-owed"><h2 class="aram-card__title" id="erp-left">Left to pay</h2><p>{{ $left }}</p></header>
            <x-erp.lines :rows="$unpaid" />
            @if ($earlier || $free)
                <dl class="erp-left erp-left--plain">
                    @if ($earlier)<div><dt>Earlier balance</dt><dd>{{ $earlier }}</dd></div>@endif
                    @if ($free)<div><dt>{{ $free }} waits for the next invoice</dt></div>@endif
                </dl>
            @endif
        </section>

        <section class="aram-card" aria-labelledby="erp-paid">
            <header class="aram-card__head"><h2 class="aram-card__title" id="erp-paid">Payments</h2>@if ($allPayments)<a class="aram-card__link" {{ generate_href_html($allPayments) }}>All payments</a>@endif</header>
            @if ($payments)
                <x-erp.lines :rows="$payments" />
            @else
                <p class="aram-msg__empty">No payments yet. Press + Payment when they pay.</p>
            @endif
        </section>
    </div>

    <section class="aram-card erp-list" aria-labelledby="erp-orders">
        <header class="aram-card__head"><h2 class="aram-card__title" id="erp-orders">Orders</h2>@if ($allOrders)<a class="aram-card__link" {{ generate_href_html($allOrders) }}>All orders</a>@endif</header>
        @if ($orders)
            <ul>@foreach ($orders as $row)@include('erp.pages.order-row', ['name' => $row['number'], 'says' => [$row['date']]])@endforeach</ul>
        @else
            <p class="aram-msg__empty">No orders yet. Press New order to start one for them.</p>
        @endif
    </section>
</x-filament-panels::page>
