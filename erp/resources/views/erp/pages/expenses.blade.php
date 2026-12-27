@use('App\Erp\Pages\Expenses')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
    <div class="erp-tools">
        <div class="am-seg" role="group" aria-label="Which expenses">
            @foreach (Expenses::TABS as $key => $name)
                <button type="button" wire:click="$set('show', '{{ $key }}')" aria-pressed="{{ $show === $key ? 'true' : 'false' }}">{{ $name }}</button>
            @endforeach
        </div>
        <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find an expense</span>
            <input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="Note, kind, order or client" autocomplete="off" dir="auto">
        </label>
    </div>

    @forelse ($months as $month)
        <section class="aram-card" aria-labelledby="erp-{{ Str::slug($month['name']) }}" wire:key="{{ $month['name'] }}">
            <header class="aram-card__head">
                <h2 class="aram-card__title" id="erp-{{ Str::slug($month['name']) }}">{{ $month['name'] }}</h2>
                <dl class="erp-sides">
                    @if ($month['general'])<div><dt>General expenses</dt><dd>{{ $month['general'] }}</dd></div>@endif
                    @if ($month['orders'])<div><dt>Costs of orders</dt><dd>{{ $month['orders'] }}</dd></div>@endif
                </dl>
            </header>
            <x-erp.lines :rows="$month['rows']" />
        </section>
    @empty
        <section class="aram-card"><p class="aram-msg__empty">{{ match (true) {
            trim($q) !== '' => 'Nothing found for “'.trim($q).'”.',
            $show === 'orders' => 'No order has other costs yet. Add one on the page of the order.',
            default => 'No expenses yet. Rent, phone, travel: press New expense, and it comes off the profit of its month.',
        } }}</p></section>
    @endforelse
    @if ($more)<p><button type="button" class="am-btn" wire:click="more">Show older months</button></p>@endif
</x-filament-panels::page>
