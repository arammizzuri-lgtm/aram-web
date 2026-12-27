@use('App\Erp\Pages\Payments')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
    <div class="erp-tools">
        <div class="am-seg" role="group" aria-label="Which payments">
            @foreach (Payments::TABS as $key => $name)
                <button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}">{{ $name }}</button>
            @endforeach
        </div>
        <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find payments of a client or a supplier</span>
            <input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="Client or supplier" autocomplete="off" dir="auto">
        </label>
    </div>

    <section class="aram-card" aria-label="Payments">
        @if ($rows)
            <x-erp.lines :rows="$rows" />
            @if ($more)<p class="aram-card__foot"><button type="button" class="am-btn" wire:click="more">Show more</button></p>@endif
        @else
            <p class="aram-msg__empty">{{ trim($q) !== '' ? 'No payments found for “'.trim($q).'”.' : 'No payments yet. Press + New when a client pays you or you pay a supplier.' }}</p>
        @endif
    </section>
</x-filament-panels::page>
