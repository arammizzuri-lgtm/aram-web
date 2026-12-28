{{-- Home: what waits for the owner, each line with the button that solves it, and the numbers they look at every day. --}}
@use('App\Erp\Pages\Deliveries')
@use('App\Erp\Pages\Reports')
@use('App\Erp\Pages\WhatChanged')
@use('App\Erp\Pages\WhoOwesMe')
@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<x-filament-panels::page>
    @if ($changed)
        <p class="erp-note erp-note--amber"><span>Some old numbers are different: the new ERP counts what the old one left out. Look at them once.</span> <a class="am-btn am-btn--small" {{ generate_href_html(WhatChanged::getUrl()) }}>See what changed</a></p>
    @endif
    <div class="am-home">
        <div>
            <section class="aram-card" aria-labelledby="erp-now">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-now">Do now @if ($count)<span class="erp-count">{{ $count }}</span>@endif</h2></header>
                @if ($lines)
                    <ul class="erp-now">
                        @foreach ($lines as $line)
                            <li class="erp-line" wire:key="{{ $line['key'] }}">
                                <span class="erp-line__text">
                                    <span><a {{ generate_href_html($line['url']) }}><b dir="auto">{{ $line['what'] }}</b></a> <span @class(['is-late' => $line['days']])>{{ $line['says'] }}</span></span>
                                    <small>@foreach (explode(', ', $line['about']) as $part)<bdi @class(['is-whole' => mb_strlen($part) < 24])>{{ $part }}</bdi>{{ $loop->last ? '' : ', ' }}@endforeach</small>
                                </span>
                                <span class="erp-now__do">
                                    @if ($line['leads'])
                                        <a class="am-btn am-btn--small" {{ generate_href_html($line['leads']) }} aria-label="{{ $line['button'] }}: {{ $line['what'] }}">{{ $line['button'] }}</a>
                                    @else
                                        <button type="button" class="am-btn am-btn--small" x-on:click="{{ Quick::opens(...$line['opens']) }}" aria-label="{{ $line['button'] }}: {{ $line['what'] }}">{{ $line['button'] }}</button>
                                    @endif
                                    <button type="button" class="erp-later" wire:click="later('{{ $line['key'] }}')" title="Hide it for a week" aria-label="Hide for a week: {{ $line['what'] }} {{ $line['says'] }}">Later</button>
                                </span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($count > count($lines))<p class="aram-card__foot"><button type="button" class="am-btn am-btn--small" wire:click="showAll">Show all {{ $count }}</button></p>@endif
                @else
                    <p class="aram-msg__empty">{{ $noOrders ? 'No orders yet. Press "+ New" and start with the client.' : 'Nothing waits for you.' }}</p>
                @endif
                @if ($hidden)<p class="aram-card__foot">{{ $hidden === 1 ? '1 line is' : "{$hidden} lines are" }} hidden for a week. <button type="button" class="aram-card__link" wire:click="showHidden">Show {{ $hidden === 1 ? 'it' : 'them' }}</button></p>@endif
            </section>

            {{-- the bars are the switch: the month under the mouse, else the one that was pressed, stands above them --}}
            <section class="aram-card" aria-labelledby="erp-profit" x-data="{ at: 11, over: null }">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-profit">My profit</h2><a class="aram-card__link" {{ generate_href_html(Reports::getUrl()) }}>All reports</a></header>
                <div class="erp-months" aria-live="polite">
                    @foreach ($months as $i => $month)
                        <div @class(['erp-month', 'is-on' => $loop->last]) x-bind:class="{ 'is-on': (over ?? at) === {{ $i }} }">
                            <h3>{{ $month['full'] }}</h3>
                            <dl>
                                <div><dt>{{ $month['orders'] }}</dt><dd>{{ $month['earned'] }}</dd></div>
                                @if ($month['general'])<div><dt>General expenses</dt><dd>{{ $month['general'] }}</dd></div>@endif
                                <div><dt>Left for me</dt><dd @class(['is-loss' => $month['amount'] < 0])>{{ $month['left'] }}</dd></div>
                            </dl>
                            @if ($month['expected'])<p>Expected, not final yet: {{ $month['expected'] }}</p>@endif
                        </div>
                    @endforeach
                </div>
                @if (array_filter(array_column($months, 'amount')))
                    <div class="erp-bars" role="group" aria-label="The last 12 months" style="--zero: {{ max(array_column($months, 'down')) }}%" x-on:mouseleave="over = null">
                        @foreach ($months as $i => $month)
                            <button type="button" aria-label="{{ $month['full'] }}, {{ $month['left'] }}" aria-pressed="{{ $loop->last ? 'true' : 'false' }}" x-bind:aria-pressed="at === {{ $i }}" x-on:click="at = {{ $i }}" x-on:mouseenter="over = {{ $i }}">
                                <span><i @class(['is-below' => $month['down']]) style="height: {{ $month['down'] ?: $month['up'] }}%"></i></span>
                                <small>{{ $month['name'] }}</small>
                            </button>
                        @endforeach
                    </div>
                @endif
            </section>
        </div>
        <div>
            <section class="aram-card" aria-labelledby="erp-owed">
                <header class="erp-owed"><h2 class="aram-card__title" id="erp-owed">Who owes me</h2>@if ($debts)<p>{{ $owed }}</p>@endif</header>
                @if ($debts)
                    <x-erp.lines :rows="$debts" />
                    @if ($moreDebts)<p class="aram-card__foot"><a class="aram-card__link" {{ generate_href_html(WhoOwesMe::getUrl()) }}>All {{ $moreDebts }} clients</a></p>@endif
                @else
                    <p class="aram-msg__empty">Nobody owes you anything.</p>
                @endif
            </section>
            <section class="aram-card" aria-labelledby="erp-way">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-way">Goods on the way @if ($moreWay)<span class="erp-count">{{ $moreWay }}</span>@endif</h2><a class="aram-card__link" {{ generate_href_html(Deliveries::getUrl()) }}>All deliveries</a></header>
                @if ($way)
                    <x-erp.lines :rows="$way" />
                @else
                    <p class="aram-msg__empty">Nothing is on the way.</p>
                @endif
            </section>
        </div>
    </div>
    @if ($charts)@livewire(\App\Erp\Charts::class, [], key('charts'))@endif
</x-filament-panels::page>
