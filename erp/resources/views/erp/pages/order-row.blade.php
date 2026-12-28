{{-- One order in a list: photos, whose it is or its number, where the goods are, what is left to pay and the profit. With $pdfs: a button for each invoice, beside it. --}}
@use('Filament\Support\Icons\Heroicon')
<li wire:key="order-{{ $row['id'] }}"><a class="erp-row" {{ \Filament\Support\generate_href_html($row['url']) }}>
    <span class="erp-row__photos" data-photos="{{ count($row['photos']) }}">
        @forelse ($row['photos'] as $photo)<img src="{{ $photo }}" alt="" loading="lazy">@empty{{ \Filament\Support\generate_icon_html(Heroicon::OutlinedShoppingBag) }}@endforelse
    </span>
    <span class="erp-row__name"><b dir="auto">{{ $name }}</b><small>@foreach ($says as $said)<span>{{ $said }}</span>@endforeach</small></span>
    <span class="erp-row__goods">
        @if ($row['state'])
            <span class="erp-step__name" data-step="handed_over">{{ $row['state'] }}</span>
        @else
            @forelse ($row['goods'] as [$step, $words])<span class="erp-step__name" data-step="{{ $step }}">{{ $words }}</span>@empty<small>No items yet</small>@endforelse
            @if ($row['batches'])<small dir="auto">{{ implode(', ', $row['batches']) }}</small>@endif
        @endif
    </span>
    <span @class(['erp-row__left', 'is-owed' => $row['owes']])><span class="am-phone">Left to pay</span> {{ $row['left'] }}</span>
    <span class="erp-row__profit"><b @class(['is-loss' => $row['loss']])>{{ $row['profit'] }}</b>@unless ($row['final'])<small>expected</small>@endunless</span>
</a>
    @if (($pdfs ?? false) && $row['pdfs'])
        <span class="erp-row__pdfs">@foreach ($row['pdfs'] as $pdf)<a class="am-btn am-btn--small" href="{{ $pdf['url'] }}" target="_blank" title="{{ $pdf['number'] }}" aria-label="{{ $pdf['name'] }} {{ $pdf['number'] }}, opens in a new tab">{{ $pdf['name'] }}</a>@endforeach</span>
    @endif
</li>
