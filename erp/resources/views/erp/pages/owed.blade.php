{{-- Who owes me, and what I owe: the sum, then everybody with their part of it, the biggest first. --}}
<x-filament-panels::page>
    <section class="aram-card" aria-labelledby="erp-owed">
        @if ($rows)
            <header class="erp-owed"><h2 class="aram-card__title" id="erp-owed">{{ $title }}</h2><p>{{ $total }}</p></header>
            <x-erp.lines :rows="$rows" />
        @else
            <p class="aram-msg__empty" id="erp-owed">{{ $nothing }}</p>
        @endif
    </section>

    @if ($credits)
        <section class="aram-card" aria-labelledby="erp-held">
            <header class="aram-card__head"><h2 class="aram-card__title" id="erp-held">{{ $creditTitle }}</h2><p class="aram-card__note">{{ $creditSays }}</p></header>
            <x-erp.lines :rows="$credits" />
        </section>
    @endif
</x-filament-panels::page>
