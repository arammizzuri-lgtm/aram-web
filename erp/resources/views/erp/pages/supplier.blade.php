@use('function Filament\Support\generate_href_html')
<x-filament-panels::page>
    <div class="am-two">
        <section class="aram-card" aria-labelledby="erp-left">
            <header class="erp-owed"><h2 class="aram-card__title" id="erp-left">{{ $holds ? 'They hold for me' : 'I owe them' }}</h2><p>{{ $holds ?? $left }}</p></header>
            @if ($earlier)<dl class="erp-left erp-left--plain"><div><dt>Earlier balance</dt><dd>{{ $earlier }}</dd></div></dl>@endif
        </section>

        <section class="aram-card" aria-labelledby="erp-paid">
            <header class="aram-card__head"><h2 class="aram-card__title" id="erp-paid">Payments</h2>@if ($allPayments)<a class="aram-card__link" {{ generate_href_html($allPayments) }}>All payments</a>@endif</header>
            @if ($payments)
                <x-erp.lines :rows="$payments" />
            @else
                <p class="aram-msg__empty">Nothing paid yet.</p>
            @endif
        </section>
    </div>

    <section class="aram-card" aria-labelledby="erp-orders">
        <header class="aram-card__head"><h2 class="aram-card__title" id="erp-orders">Orders with their items</h2></header>
        @if ($orders)
            <x-erp.lines :rows="$orders" />
        @else
            <p class="aram-msg__empty">No items from them yet. Type their name beside an item of an order.</p>
        @endif
    </section>
</x-filament-panels::page>
