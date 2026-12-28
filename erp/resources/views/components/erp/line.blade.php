{{-- A line over time (Charts::line). The point under the mouse, the finger or the arrow keys says its day and its number. --}}
@props(['line', 'name', 'tall' => false])
@php($points = $line['points'])
<div {{ $attributes->class(['erp-curve', 'erp-curve--tall' => $tall]) }} wire:key="line-{{ md5(json_encode($points)) }}" x-data="erpCurve(@js($points))">
    <span class="erp-curve__ends"><small>{{ $line['top'] }}</small><small>{{ $line['bottom'] }}</small></span>
    <div class="erp-curve__plot" tabindex="0" role="img" aria-label="{{ $name }}: {{ $points[0]['says'] }} on {{ $points[0]['day'] }}, {{ $line['last'] }} on {{ end($points)['day'] }}"
        x-on:pointermove="look($event)" x-on:pointerdown="look($event)" x-on:pointerleave="at = null" x-on:blur="at = null" x-on:keydown.left.prevent="step(-1)" x-on:keydown.right.prevent="step(1)">
        <svg viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
            @if ($line['zero'])<path class="is-zero" d="M0 {{ 100 - $line['zero'] }}H100"/>@endif
            <polyline pathLength="1" points="{{ implode(' ', array_map(fn ($point) => $point['x'].','.round(100 - $point['y'], 2), $points)) }}"/>
        </svg>
        <template x-if="at !== null"><span class="erp-curve__at" x-bind:style="`left: ${points[at].x}%`"><i x-bind:style="`bottom: ${points[at].y}%`"></i><span x-bind:class="{ 'is-left': points[at].x > 60 }"><b x-text="points[at].says"></b> <small x-text="points[at].day"></small></span></span></template>
    </div>
    <span class="erp-curve__days"><small>{{ $points[0]['day'] }}</small><small>{{ end($points)['day'] }}</small></span>
</div>
