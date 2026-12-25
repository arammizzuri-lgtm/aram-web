{{-- App\Filament\Widgets\LatestActivity --}}
<section class="aram-card" aria-label="Latest activity">
    <div class="aram-card__head">
        <h2 class="aram-card__title">Latest activity</h2>
    </div>
    @forelse ($items as $item)
        <a class="am-row" {{ \Filament\Support\generate_href_html($item['url']) }}>
            <span class="am-row__icon am-row__icon--quiet">{{ \Filament\Support\generate_icon_html($item['icon']) }}</span>
            <span class="am-row__text"><b>{{ $item['text'] }}</b><span dir="auto">{{ $item['about'] }}</span></span>
            <time class="am-row__when" datetime="{{ $item['at']->toIso8601String() }}" title="{{ $item['at']->copy()->timezone(\App\Models\Task::TZ)->format('j M Y, H:i') }}">{{ $item['at']->gt(now()->subDay()) ? $item['at']->diffForHumans(short: true) : $item['at']->format($item['at']->isCurrentYear() ? 'j M' : 'j M Y') }}</time>
        </a>
    @empty
        <p class="aram-msg__empty">Nothing yet. Enquiries, visits, reviews and what clients do in their rooms show here as they happen.</p>
    @endforelse
</section>
