{{-- App\Filament\Widgets\ContentHealth --}}
<section class="aram-card" aria-label="To finish on the website">
    <div class="aram-card__head">
        <h2 class="aram-card__title">To finish on the website</h2>
    </div>
    @forelse ($items as $item)
        <a class="am-row am-row--slim" {{ \Filament\Support\generate_href_html($item['url']) }}>
            <span class="am-row__text">{{ $item['label'] }}</span>
            <span class="am-row__num">{{ number_format($item['count']) }}</span>
        </a>
    @empty
        <p class="aram-msg__empty">Nothing is missing: photographs, places on the map, translations and links are all in order.</p>
    @endforelse
</section>
