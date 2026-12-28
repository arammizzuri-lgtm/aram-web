@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<x-filament-panels::page>
    <div class="am-two">
        <div class="erp-column-of">
            <section class="aram-card erp-balance" aria-labelledby="erp-balance">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-balance">Balance</h2></header>
                @foreach ($balance as $one)
                    <div class="erp-balance__one is-{{ $one['is'] }}" wire:key="balance-{{ $loop->index }}-{{ $one['sum'] }}">
                        <p><b x-data="erpCount">{{ $one['sum'] }}</b> <span>{{ ['credit' => 'Their credit with you', 'owed' => 'They owe you', 'even' => $one['bars'] ? 'Everything is paid' : 'Nothing happened yet'][$one['is']] }}</span></p>
                        @if ($one['bars'])<x-erp.bars class="erp-chart--slim" :rows="array_map(fn ($bar) => $bar + ['key' => $bar['name'], 'other' => $bar['name'] !== 'They paid'], $one['bars'])" />@endif
                    </div>
                @endforeach
                @if ($ordered || $free)
                    <dl class="erp-left erp-left--plain">
                        @if ($ordered)<div><dt>Ordered, not invoiced yet</dt><dd>{{ $ordered }}</dd></div>@endif
                        @if ($free)<div><dt>{{ $free }} waits for the next invoice</dt></div>@endif
                    </dl>
                @endif
            </section>

            <section class="aram-card" aria-labelledby="erp-left">
                <header class="erp-owed"><h2 class="aram-card__title" id="erp-left">Left to pay</h2><p>{{ $left }}</p></header>
                @if ($unpaid)<x-erp.lines :rows="$unpaid" />@endif
                @if ($earlier)<dl class="erp-left erp-left--plain"><div><dt>Earlier balance</dt><dd>{{ $earlier }}</dd></div></dl>@endif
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

        <div class="erp-column-of">
            <section class="aram-card" aria-labelledby="erp-earned">
                <header class="erp-owed"><h2 class="aram-card__title" id="erp-earned">My profit with them</h2>@if ($profit)<p @class(['is-loss' => $profit['loss']])>{{ $profit['sum'] }}@if ($profit['percent']) <span>{{ $profit['percent'] }}</span>@endif</p>@endif</header>
                @if ($profit)
                    <x-erp.bars :rows="$profit['rows']" />
                    @if ($profit['more'])<p class="aram-card__foot"><button type="button" class="am-btn am-btn--small" wire:click="showProfit">Show all {{ $profit['more'] }}</button></p>@endif
                @else
                    <p class="aram-msg__empty">Nothing earned yet. An order counts once it is accepted, billed, bought or paid.</p>
                @endif
            </section>
        </div>
    </div>

    <section class="aram-card erp-list" aria-labelledby="erp-orders">
        <header class="aram-card__head"><h2 class="aram-card__title" id="erp-orders">Orders</h2>@if ($allOrders)<a class="aram-card__link" {{ generate_href_html($allOrders) }}>All orders</a>@endif</header>
        @if ($orders)
            <ul class="erp-list--pdf">@foreach ($orders as $row)@include('erp.pages.order-row', ['pdfs' => true, 'name' => $row['number'], 'says' => [$row['date']]])@endforeach</ul>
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
