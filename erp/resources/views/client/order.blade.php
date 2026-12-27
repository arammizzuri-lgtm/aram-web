{{-- One order: where each item is, and its papers. --}}
<section>
    <h2>{{ $word('order') }} <bdi class="whole">{{ $order['number'] }}</bdi>@if ($order['cancelled'])<small>{{ $word('cancelled') }}</small>@endif</h2>
    <div class="card">
        @if (count($order['items']) > 8)
            <p class="counts">{{ collect($order['items'])->countBy('step')->map(fn (int $count, string $step) => "{$step} {$count}")->implode($language === 'ckb' ? '، ' : ', ') }}</p>
        @endif
        @foreach (array_filter([array_slice($order['items'], 0, 8), array_slice($order['items'], 8)]) as $some)
            @if (! $loop->first)<details class="fold"><summary>{{ $word('more', ['{count}' => count($some)]) }}</summary>@endif
            <ul @class(['items', 'items--photos' => array_filter(array_column($order['items'], 'photo'))])>
                @foreach ($some as $item)
                    <li>
                        @if ($item['photo'])<img src="{{ $item['photo'] }}" alt="" width="60" height="60" loading="lazy">@endif
                        <p class="items__name"><bdi>{{ $item['name'] }}</bdi>@if ($item['again'])<small>{{ $word('sent_again') }}</small>@endif</p>
                        <p class="items__quantity">{{ $item['quantity'] }}</p>
                        <p @class(['items__step', 'is-done' => $item['at'] === $item['of']])>
                            {{-- a dimension line with a mark for each step, drawn as far as the item is --}}
                            <svg viewBox="0 0 {{ 18 * $item['of'] + 8 }} 12" width="{{ 18 * $item['of'] + 8 }}" height="12" aria-hidden="true">
                                @foreach (range(1, $item['of']) as $mark)<path @class(['is-on' => $mark <= $item['at']]) d="M{{ 18 * $mark - 14 }} 6h18m-3 4 6-8"/>@endforeach
                            </svg>
                            {{ $item['step'] }}
                        </p>
                    </li>
                @endforeach
            </ul>
            @if (! $loop->first)</details>@endif
        @endforeach
        @if ($order['papers'])
            <ul class="papers">
                @foreach ($order['papers'] as $paper)
                    <li><a href="{{ $paper['url'] }}"><span>{{ $named($paper['name']) }}</span><b>{{ $paper['total'] }}</b><small>{{ $paper['date'] }}</small><small>{{ $paper['says'] }}</small></a></li>
                @endforeach
            </ul>
        @endif
    </div>
</section>
