{{-- Once, after the new ERP took over: the questions first, then every old number that is different now. --}}
<x-filament-panels::page>
    @forelse ($cards as $key => $card)
        <section class="aram-card" aria-labelledby="erp-{{ $key }}" wire:key="{{ $key }}">
            <header class="erp-owed">
                <h2 class="aram-card__title" id="erp-{{ $key }}">{{ $card['title'] }}</h2>
                @isset($card['total'])<p>{{ $card['total'] }}</p>@endisset
                <small>{{ $card['says'] }}</small>
            </header>
            <x-erp.lines :rows="$card['rows']" />
            @isset($card['foot'])<p class="aram-card__foot">{{ $card['foot'] }}</p>@endisset
        </section>
    @empty
        <section class="aram-card"><p class="aram-msg__empty">Nothing changed. Every old number is the same as before.</p></section>
    @endforelse
    @if ($cards)<p class="erp-note">“What I owe” is shorter too: it counts only what you marked as bought. The old ERP counted every order.</p>@endif
</x-filament-panels::page>
