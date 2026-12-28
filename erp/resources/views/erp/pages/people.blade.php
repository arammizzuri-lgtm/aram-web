{{-- The list of clients, and of suppliers. --}}
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
    <div class="erp-tools">
        <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find a {{ $kind }}</span>
            <input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="{{ $kind === 'client' ? 'Name or phone' : 'Name, WeChat or phone' }}" autocomplete="off" dir="auto">
        </label>
    </div>

    @if ($top ?? [])
        <div class="am-two">
            @foreach ($top as $title => $best)
                <section class="aram-card" aria-label="{{ $title }}">
                    <header class="aram-card__head"><h2 class="aram-card__title">{{ $title }}</h2><span class="aram-card__note">All the time</span></header>
                    <x-erp.bars :rows="$best" />
                </section>
            @endforeach
        </div>
    @endif

    <section class="aram-card" aria-label="{{ ucfirst($kind) }}s">
        @if ($rows)
            <x-erp.lines :rows="$rows" />
        @else
            <p class="aram-msg__empty">{{ trim($q) !== '' ? 'Nobody found for “'.trim($q).'”.' : $nothing }}</p>
        @endif
    </section>
</x-filament-panels::page>
