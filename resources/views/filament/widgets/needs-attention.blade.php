{{-- App\Filament\Widgets\NeedsAttention --}}
<section class="aram-card" aria-label="Waiting for you">
    <div class="aram-card__head">
        <h2 class="aram-card__title">Waiting for you</h2>
    </div>
    @forelse ($items as $item)
        <a class="am-row" {{ \Filament\Support\generate_href_html($item['url']) }}>
            <span class="am-row__icon">{{ \Filament\Support\generate_icon_html($item['icon']) }}</span>
            <span class="am-row__text"><b>{{ $item['label'] }}</b><span>{{ $item['who'] }}</span></span>
            <span class="am-row__count">{{ $item['count'] }}</span>
        </a>
    @empty
        <div class="am-clear">
            <span class="am-row__icon">{{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::OutlinedCheck) }}</span>
            <p><b>All caught up</b>New enquiries, visits, room answers, applications and reviews show here.</p>
        </div>
    @endforelse
</section>
