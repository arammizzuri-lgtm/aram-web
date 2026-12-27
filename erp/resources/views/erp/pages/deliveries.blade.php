@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<x-filament-panels::page>
    <div class="erp-lanes">
        @foreach ($columns as $column)
            <section @class(['aram-card', 'erp-lane', 'is-empty' => ! $column['cards']]) aria-label="{{ $column['name'] }}">
                <header class="aram-card__head"><h2 class="aram-card__title">{{ $column['name'] }} <span class="erp-count">{{ count($column['cards']) }}</span></h2></header>
                @if ($column['cards'])
                    <ul>@each('erp.pages.delivery-card', $column['cards'], 'card')</ul>
                @else
                    <p class="aram-msg__empty">{{ ['Collecting in China' => 'Start a delivery and tick what goes on it. It waits here until it leaves.', 'On the way' => 'Nothing is on the way.', 'Arrived' => 'Nothing is waiting to be handed over.'][$column['name']] }}</p>
                @endif
            </section>
        @endforeach
    </div>

    @if ($done)
        <details class="aram-card erp-done">
            <summary class="aram-card__head"><h2 class="aram-card__title">Handed over <span class="erp-count">{{ $doneCount }}</span></h2></summary>
            <ul>@each('erp.pages.delivery-card', $done, 'card')</ul>
            @if ($doneCount > count($done))<p class="aram-card__foot"><button type="button" class="am-btn" wire:click="more">Show more</button></p>@endif
        </details>
    @endif
</x-filament-panels::page>
