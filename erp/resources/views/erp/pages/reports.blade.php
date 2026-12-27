{{-- Reports: what the orders of a time earned, and under it the same from one side at a time. --}}
@use('App\Erp\Pages\Reports')
@use('App\Erp\Report')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_href_html')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
    <div class="erp-time">
        <select class="am-field" wire:model.live="period" aria-label="Which time">@foreach (Reports::PERIODS as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>
        @if ($period === 'days')
            <label>From <input class="am-field" type="date" wire:model.live.debounce.600ms="from"></label>
            <label>To <input class="am-field" type="date" wire:model.live.debounce.600ms="to"></label>
        @endif
        <p>{{ $days }}</p>
    </div>

    <section class="aram-card erp-sum" aria-label="All together" x-data="{ sums: false }">
        <button type="button" class="erp-sum__bar" x-on:click="sums = ! sums" aria-expanded="false" x-bind:aria-expanded="sums.toString()" aria-controls="erp-sums">
            <span class="erp-sum__one"><small>Clients pay</small><b>{{ $sum['pays'] }}</b></span>
            <i aria-hidden="true">−</i>
            <span class="erp-sum__one"><small>It costs me</small><b>{{ $sum['costs'] }}</b></span>
            <i aria-hidden="true">=</i>
            <span @class(['erp-sum__one erp-sum__mine', 'is-loss' => $sum['loss']])><small>My profit</small><b>{{ $sum['profit'] }}</b><em>{{ $sum['percent'] }}</em></span>
            <span class="erp-sum__sure">@if ($sum['orders'])<span class="am-left {{ $sum['open'] ? 'am-left--warning' : 'am-left--good' }}">{{ $sum['open'] ? 'Expected' : 'Final' }}</span>@endif{{ generate_icon_html(Heroicon::ChevronDown) }}</span>
            @if ($sum['percent'] !== '' && ! $sum['loss'])<span class="erp-cut" aria-hidden="true" style="--cost: {{ $share }}%"><i></i><i></i></span>@endif
        </button>
        <dl class="erp-sides">
            <div><dt>General expenses</dt><dd>{{ $sum['general'] }}</dd></div>
            <div><dt>Left for me</dt><dd @class(['is-loss' => $sum['behind']])>{{ $sum['left'] }}</dd></div>
        </dl>
        <div id="erp-sums" class="erp-sums" x-show="sums" x-cloak>
            @foreach (['pays' => 'Clients pay', 'costs' => 'It costs me'] as $side => $title)
                <div><h3>{{ $title }}</h3>
                    @if ($parts[$side])<dl>@foreach ($parts[$side] as $name => $amount)<div><dt>{{ $name }}</dt><dd>{{ $amount }}</dd></div>@endforeach</dl>@else<p>Nothing yet</p>@endif</div>
            @endforeach
            <div><h3>{{ ['No orders', '1 order'][$sum['orders']] ?? "{$sum['orders']} orders" }}</h3>
                <p>@if ($sum['open']){{ $sum['open'] === '1' ? '1 is' : "{$sum['open']} are" }} not final yet. {{ $sum['expected'] }} of the profit is expected.@elseif ($sum['orders'])Everything is bought, delivered and paid for with its real cost.@endif</p></div>
        </div>
    </section>

    <div class="erp-tools">
        <div class="am-seg erp-seg" role="group" aria-label="Look at it by" x-data x-init="document.fonts.ready.then(() => $el.scrollLeft = $el.querySelector('[aria-pressed=true]').offsetLeft - $el.offsetLeft - 48)">
            @foreach (Report::TABLES as $key => [$name])
                <button type="button" wire:click="$set('table', '{{ $key }}')" aria-pressed="{{ $on === $key ? 'true' : 'false' }}">{{ $name }}</button>
            @endforeach
        </div>
        @if (in_array($on, Report::SORTED, true) && count($rows) > 1)
            <select class="am-field erp-sort" wire:model.live="sort" aria-label="Which rows first">@foreach (Reports::SORTS as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select>
        @endif
    </div>

    <section class="aram-card" aria-label="{{ Report::TABLES[$on][0] }}" wire:loading.class="is-waiting">
        @if ($rows)
            <div class="am-scroll"><table class="erp-report">
                <thead><tr><th scope="col">{{ Report::TABLES[$on][1] }}</th>@foreach ($columns as $column => $name)<th scope="col" @class(['is-main' => $column === $main])>{{ $name }}</th>@endforeach</tr></thead>
                <tbody>
                    @foreach ($rows as $row)
                        <tr wire:key="{{ $on }}-{{ $row['key'] }}">
                            <th scope="row">
                                @if ($row['url'])<a {{ generate_href_html($row['url']) }}><b dir="auto">{{ $row['name'] }}</b></a>@else<b dir="auto">{{ $row['name'] }}</b>@endif
                                @if ($row['key'] === 'rest')<small>Commission, discounts, other costs and cancelled orders</small>@elseif (array_filter($row['facts']))<small>{{ implode(', ', array_filter($row['facts'])) }}</small>@endif
                                <small class="erp-report__phone">@foreach ($row['phone']['name'] as $line)<span>{{ $line }}</span> @endforeach</small>
                                @if ($row['bar'])<i @class(['is-loss' => $row['loss']]) style="width: {{ $row['bar'] }}%"></i>@endif
                            </th>
                            @foreach ($columns as $column => $name)<td @class(['is-main' => $column === $main, 'is-loss' => str_starts_with($row['cells'][$column], '−')])>{{ $row['cells'][$column] }}@if ($column === $main && $row['phone']['amount'])<small class="erp-report__phone">{{ $row['phone']['amount'] }}</small>@endif</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
                <tfoot><tr><th scope="row">Together<small class="erp-report__phone">@foreach ($total['phone']['name'] as $line)<span>{{ $line }}</span> @endforeach</small></th>@foreach ($columns as $column => $name)<td @class(['is-main' => $column === $main, 'is-loss' => str_starts_with($total['cells'][$column], '−')])>{{ $total['cells'][$column] }}@if ($column === $main && $total['phone']['amount'])<small class="erp-report__phone">{{ $total['phone']['amount'] }}</small>@endif</td>@endforeach</tr></tfoot>
            </table></div>
            @if ($more)<p class="aram-card__foot"><button type="button" class="am-btn am-btn--small" wire:click="showAll">Show all {{ $more }}</button></p>@endif
        @else
            <p class="aram-msg__empty">Nothing in this time. An order counts from the day it is accepted, billed, bought or paid, in the month of its own date.</p>
        @endif
    </section>
</x-filament-panels::page>
