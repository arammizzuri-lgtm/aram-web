{{-- App\Filament\Widgets\TasksDue --}}
<section class="aram-card" aria-label="Tasks">
    <div class="aram-card__head">
        <h2 class="aram-card__title">Tasks</h2>
        <a class="aram-card__link" {{ \Filament\Support\generate_href_html($url) }}>Open the board</a>
    </div>
    @if ($counts['open'] === 0)
        <p class="aram-msg__empty">No open tasks. <a class="aram-card__link" {{ \Filament\Support\generate_href_html(\App\Filament\Pages\Tasks::getUrl(['action' => 'newTask'])) }}>Add one</a></p>
    @else
        <dl class="am-nums">
            <div @class(['is-late' => $counts['late']])><dt>Late</dt><dd>{{ $counts['late'] }}</dd></div>
            <div><dt>Today</dt><dd>{{ $counts['today'] }}</dd></div>
            <div><dt>Next 7 days</dt><dd>{{ $counts['week'] }}</dd></div>
            <div><dt>All open</dt><dd>{{ $counts['open'] }}</dd></div>
        </dl>
        @foreach ($next as $t)
            <a class="am-row am-row--slim" {{ \Filament\Support\generate_href_html(\App\Filament\Pages\Tasks::openUrl($t)) }}>
                <span class="am-row__text"><b dir="auto">@if ($t->pinned)<svg class="am-pin" viewBox="0 0 24 24" role="img" aria-label="Pinned"><path d="M12 17v5M9 10.8a2 2 0 0 1-1.1 1.8l-1.8.9A2 2 0 0 0 5 15.2v.8a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1v-.8a2 2 0 0 0-1.1-1.8l-1.8-.9a2 2 0 0 1-1.1-1.8V7a1 1 0 0 1 1-1 2 2 0 0 0 0-4H8a2 2 0 0 0 0 4 1 1 0 0 1 1 1z"/></svg>@endif{{ $t->title }}</b>@if ($place = $t->place())<span dir="auto">{{ $place }}</span>@endif</span>
                <span class="am-left am-left--{{ $t->urgency() }}">{{ $t->timeLeft() }}</span>
            </a>
        @endforeach
    @endif
</section>
