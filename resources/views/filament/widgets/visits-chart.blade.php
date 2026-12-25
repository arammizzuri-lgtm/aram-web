{{-- App\Filament\Widgets\VisitsChart: drawn here as SVG, so it is there with the page and follows light and dark. --}}
@php
    $last = max(1, $points->count() - 1);
    $x = fn (int $i) => round($i / $last * 100, 2);
    $y = fn (int $v) => round(100 - $v / $top * 100, 2);
    $line = $points->map(fn (array $p, int $i) => $x($i).' '.$y($p['visitors']))->join(' L ');
@endphp
<div role="region" class="aram-card" aria-label="Visitors"><div class="am-chart" wire:key="visits-{{ md5($points->toJson()) }}"
    x-data="{ at: null, table: false, points: @js($points), top: {{ $top }}, last: {{ $last }},
        left(i) { return i / this.last * 100 + '%' },
        move(e) { const b = this.$refs.plot.getBoundingClientRect(); this.at = Math.max(0, Math.min(this.points.length - 1, Math.round((e.clientX - b.left) / b.width * this.last))) },
        step(n) { this.at = Math.max(0, Math.min(this.points.length - 1, (this.at ?? this.points.length) + n)) } }">
    <div class="aram-card__head">
        <h3 class="aram-card__title">Visitors</h3>
        <button type="button" class="aram-card__link" x-on:click="table = ! table" x-text="table ? 'Show the chart' : 'Show as a table'">Show as a table</button>
    </div>
    @if ($points->sum('visitors') === 0)
        <p class="aram-msg__empty">No visits in this period.</p>
    @else
        <div class="am-chart__plot" x-show="! table" x-ref="plot" tabindex="0" role="img"
            aria-label="Visitors: {{ $points->first()['day'] }} to {{ $points->last()['day'] }}, the most {{ $points->max('visitors') }}. The table has every number."
            x-on:pointermove="move($event)" x-on:pointerdown="move($event)" x-on:pointerleave="at = null" x-on:blur="at = null"
            x-on:keydown.left.prevent="step(-1)" x-on:keydown.right.prevent="step(1)">
            @foreach ($ticks as $tick)
                <i class="am-chart__grid" style="bottom: {{ $tick / $top * 100 }}%"><span>{{ number_format($tick) }}</span></i>
            @endforeach
            <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <path class="am-chart__area" d="M 0 100 L {{ $line }} L {{ $x($points->count() - 1) }} 100 Z"/>
                <path class="am-chart__line" d="M {{ $line }}"/>
            </svg>
            @foreach ($named as $i)
                <span @class(['am-chart__name', 'is-first' => $i === 0, 'is-spare' => $loop->even]) style="inset-inline-start: {{ $x($i) }}%">{{ $points[$i]['day'] }}</span>
            @endforeach
            <template x-if="at !== null">
                <div class="am-chart__at" :style="{ left: left(at) }" :class="{ 'is-end': at > last / 2 }">
                    <i :style="{ bottom: points[at].visitors / top * 100 + '%' }"></i>
                    <p><b x-text="points[at].visitors.toLocaleString('en')"></b> <span x-text="points[at].day"></span></p>
                </div>
            </template>
        </div>
        <div class="am-chart__table" x-show="table" x-cloak>
            <table class="aram-stat-table">
                <thead><tr><th>{{ $by }}</th><th class="is-num">Visitors</th></tr></thead>
                <tbody>
                    @foreach ($points->reverse() as $p)
                        <tr><td>{{ $p['day'] }}</td><td class="is-num">{{ number_format($p['visitors']) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div></div>
