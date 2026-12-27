@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
    <div class="erp-tools">
        <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find goods in every list</span>
            <input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="Find goods in every list" autocomplete="off" dir="auto">
        </label>
    </div>

    <section class="aram-card" aria-label="{{ trim($q) === '' ? 'Suppliers with a price list' : 'Goods' }}">
        @if ($rows)
            <x-erp.lines :rows="$rows" />
            @if ($more)<p class="aram-card__foot"><button type="button" class="am-btn" wire:click="more">Show more</button></p>@endif
        @else
            <p class="aram-msg__empty">{{ trim($q) !== '' ? 'Nothing found for “'.trim($q).'”.' : 'No price lists yet. Press Add goods and type what a supplier sells and what it costs. In an order you then pick it by its name, and its photo, supplier and cost come along.' }}</p>
        @endif
    </section>
</x-filament-panels::page>
