{{-- App\Filament\Pages\Dashboard --}}
@use('App\Filament\Widgets')
<x-filament-panels::page>
    <div class="am-home">
        <div>
            @livewire(Widgets\NeedsAttention::class, key('waiting'))
            @livewire(Widgets\LatestActivity::class, key('activity'))
        </div>
        <div>
            @livewire(Widgets\TasksDue::class, key('tasks'))
            @livewire(Widgets\ContentHealth::class, key('content'))
        </div>
    </div>

    <section class="am-web" aria-labelledby="am-web">
        <div class="am-web__head">
            <h2 id="am-web">Your website</h2>
            {{ $this->getFiltersForm() }}
        </div>
        <div class="am-web__body" wire:loading.class="is-busy" wire:target="filters">
            @livewire(Widgets\StudioStatsOverview::class, ['pageFilters' => $this->filters, 'lazy' => true], key('figures'))
            @livewire(Widgets\VisitsChart::class, ['pageFilters' => $this->filters, 'lazy' => true], key('visits'))
            @livewire(Widgets\TrafficSources::class, ['pageFilters' => $this->filters, 'lazy' => true], key('sources'))
            @livewire(Widgets\TopProjects::class, ['pageFilters' => $this->filters, 'lazy' => true], key('projects'))
        </div>
    </section>
</x-filament-panels::page>
