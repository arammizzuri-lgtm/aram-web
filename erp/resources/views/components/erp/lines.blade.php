{{-- A list of lines: what it is, an amount, and where a press leads. The whole line is a link (url) or opens a pop-up (opens);
     with a button of its own the name is the link. --}}
@props(['rows'])
@use('App\Erp\Quick')
@use('function Filament\Support\generate_href_html')
<ul {{ $attributes->class('erp-lines') }}>
    @foreach ($rows as $row)
        @php($opens = isset($row['opens']) ? Quick::opens(...$row['opens']) : null)
        @php($tag = match (true) { isset($row['button']) => 'div', isset($row['url']) => 'a', $opens !== null => 'button', default => 'div' })
        <li wire:key="line-{{ $row['key'] }}">
            <{{ $tag }} class="erp-line" @if ($tag === 'a') {{ generate_href_html($row['url']) }} @elseif ($tag === 'button') type="button" x-on:click="{{ $opens }}" @endif>
                @isset($row['date'])<small class="erp-line__day">{{ $row['date'] }}</small>@endisset
                <span class="erp-line__text">
                    @if ($tag === 'div' && isset($row['url']))<a {{ generate_href_html($row['url']) }}><b dir="auto">{{ $row['name'] }}</b></a>@else<b dir="auto">{{ $row['name'] }}</b>@endif
                    @if (filled($row['says']))<small dir="auto">@foreach (explode(', ', $row['says']) as $part)<span @class(['is-whole' => mb_strlen($part) < 24])>{{-- a sign stays with its number --}}{!! preg_replace('/[−+][$¥][\d.,]+/u', '<span class="is-whole">$0</span>', e($part)) !!}{{ $loop->last ? '' : ',' }}</span> @endforeach</small>@endif
                </span>
                <span class="erp-line__sum"><b @class(['is-in' => $row['in'] ?? false, 'is-late' => $row['late'] ?? false])>{{ $row['amount'] }}</b>@isset($row['state'])<small>{{ $row['state'] }}</small>@endisset</span>
                @isset($row['button'])<button type="button" class="am-btn am-btn--small" x-on:click="{{ $opens }}" aria-label="{{ $row['button'] }}: {{ $row['name'] }}">{{ $row['button'] }}</button>@endisset
            </{{ $tag }}>
        </li>
    @endforeach
</ul>
