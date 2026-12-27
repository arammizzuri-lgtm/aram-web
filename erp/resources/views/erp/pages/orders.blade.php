@use('App\Erp\Pages\Orders')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
    <div class="erp-tools">
        <div class="am-seg" role="group" aria-label="Which orders">
            @foreach (Orders::TABS as $key => $name)
                <button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}">@if ($key === 'owed')<span class="am-phone">Not paid</span><span class="am-wide">{{ $name }}</span>@else{{ $name }}@endif <b>{{ $counts[$key] }}</b></button>
            @endforeach
        </div>
        <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find an order</span>
            <input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="Client, number or item" autocomplete="off" dir="auto">
        </label>
    </div>

    @if ($rows)
        <section class="aram-card erp-list" aria-label="Orders">
            <p class="erp-row erp-row--names" aria-hidden="true"><span></span><span>Client</span><span>Goods</span><span>Left to pay</span><span>My profit</span></p>
            <ul>
                @foreach ($rows as $row)@include('erp.pages.order-row', ['name' => $row['client'], 'says' => [$row['number'], $row['date']]])@endforeach
            </ul>
            @if ($more)<p class="aram-card__foot"><button type="button" class="am-btn" wire:click="more">Show more</button></p>@endif
        </section>
    @else
        <section class="aram-card"><div class="aram-msg__empty">
            @if (trim($q) !== '')
                <p>Nothing found for “{{ trim($q) }}”{{ $show === 'all' ? '' : ' under '.Orders::TABS[$show] }}. The search looks for a client, a number or an item.</p>
            @elseif (! $counts['all'])
                <p>No orders yet. Press New order, choose the client and drop in the photos.</p>
            @else
                <p>{{ ['open' => 'No open orders: everything is handed over, billed and paid.', 'owed' => 'Nobody owes you anything on an invoice.', 'finished' => 'No finished orders yet.'][$show] }}</p>
            @endif
        </div></section>
    @endif
</x-filament-panels::page>
