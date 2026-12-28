{{-- A list where the length of a bar is the amount beside it. A line leads somewhere (url) or opens a pop-up (opens).
     `loss` is red and carries its minus; `other` is the second colour, whose name stands in the line. --}}
@props(['rows'])
@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<ul {{ $attributes->class('erp-chart') }}>
    @foreach ($rows as $row)
        @php($tag = match (true) { isset($row['url']) => 'a', isset($row['opens']) => 'button', default => 'div' })
        <li wire:key="bar-{{ $row['key'] }}-{{ $row['width'] }}">
            <{{ $tag }} class="erp-chart__row" @if ($tag === 'a') {{ generate_href_html($row['url']) }} @elseif ($tag === 'button') type="button" x-on:click="{{ Quick::opens(...$row['opens']) }}" @endif>
                <span class="erp-chart__name"><b dir="auto">{{ $row['name'] }}</b>@if (filled($row['says'] ?? null)) <small>{{ $row['says'] }}</small>@endif</span>
                <span @class(['erp-chart__sum', 'is-loss' => $row['loss'] ?? false])>{{ $row['amount'] }}</span>
                <span class="erp-chart__track" aria-hidden="true"><i @class(['is-loss' => $row['loss'] ?? false, 'is-other' => $row['other'] ?? false]) style="width: {{ $row['width'] }}%; --i: {{ min($loop->index, 9) }}"></i></span>
            </{{ $tag }}>
        </li>
    @endforeach
</ul>
