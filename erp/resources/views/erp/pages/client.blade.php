@use('App\Erp\Quick')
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

    @php($does = fn (string $what) => Quick::opens('clientPage', ['client' => $this->clientId, 'do' => $what]))
    <section class="aram-card" aria-labelledby="erp-their">
        <header class="aram-card__head"><h2 class="aram-card__title" id="erp-their">Their page</h2>@if ($page)<a class="aram-card__link" href="{{ $page['link'] }}">See it as they do</a>@endif</header>
        @if ($page)
            <p class="aram-msg__empty erp-pin"><span>PIN <b>{{ $page['pin'] }}</b></span> <span>{{ $page['seen'] }}</span></p>
            @if ($page['unsent'])
                <p class="erp-note"><span>Not on it until you send {{ count($page['unsent']) === 1 ? 'it' : 'them' }}: @foreach ($page['unsent'] as $paper)<a class="aram-card__link" {{ generate_href_html($paper['url']) }}>{{ $paper['name'] }}</a>{{ $loop->last ? '' : ', ' }}@endforeach</span></p>
            @endif
            <div class="erp-acts">
                <a class="am-btn" href="{{ $page['sendLink'] }}" target="_blank" rel="noopener">Send the link</a>
                <a class="am-btn" href="{{ $page['sendPin'] }}" target="_blank" rel="noopener">Send the PIN</a>
                <button type="button" class="am-btn" x-data x-on:click="$copy(@js($page['link']))">Copy the link</button>
                <button type="button" class="am-btn" x-data x-on:click="{{ $does('pin') }}">New PIN</button>
                <button type="button" class="am-btn" x-data x-on:click="{{ $does('off') }}">Switch it off</button>
            </div>
        @else
            <p class="aram-msg__empty">A private page where they see their orders, invoices and what is left to pay, and accept your price offers. It opens with a link and a PIN.</p>
            <div class="erp-acts"><button type="button" class="am-btn" x-data x-on:click="{{ $does('on') }}">Switch it on</button></div>
        @endif
    </section>
</x-filament-panels::page>
