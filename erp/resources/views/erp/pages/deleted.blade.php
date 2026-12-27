<x-filament-panels::page>
    <section class="aram-card" aria-label="Deleted">
        @if ($rows)
            <x-erp.lines :rows="$rows" />
        @else
            <p class="aram-msg__empty">Nothing was deleted yet. What you delete anywhere stands here, and you can bring it back.</p>
        @endif
    </section>
    @if ($more)<p><button type="button" class="am-btn" wire:click="more">Show more</button></p>@endif
</x-filament-panels::page>
