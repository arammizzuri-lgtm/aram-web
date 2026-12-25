{{-- App\Filament\Widgets\StudioStatsOverview --}}
<div role="region" class="aram-card am-figures" aria-label="Figures">
    @foreach ($figures as $f)
        <{{ $f['url'] ? 'a' : 'div' }} class="am-figure" @if ($f['url']) {{ \Filament\Support\generate_href_html($f['url']) }} @endif>
            <span class="am-figure__label">{{ $f['label'] }}</span>
            <span class="am-figure__value">{{ number_format($f['value']) }}@if ($f['change'])<small @class(['is-up' => $f['change'][0] === '+'])>{{ $f['change'] }}</small>@endif</span>
            <span class="am-figure__note">{{ $f['note'] }}</span>
        </{{ $f['url'] ? 'a' : 'div' }}>
    @endforeach
    @if ($compared)<p class="am-figures__foot">{{ $compared }}</p>@endif
</div>
