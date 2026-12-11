{{-- "In one minute": an essay's figures told as short scenes that play one after another (journal-essay.css, landmark.js):
     a big figure, a sentence in plain words, and bars that grow to compare. Without JavaScript, or with reduced motion,
     every scene simply shows, one under the other. --}}
@php
    use App\Models\Landmark;
    $scenes = array_values(array_filter((array) ($d['scenes'] ?? []), fn ($s) => filled($s['value'] ?? null) || filled(Landmark::t($s, 'text'))));
    $heading = Landmark::t($d, 'heading');
@endphp
@if ($scenes)
    <section class="ja-ex" data-explainer aria-roledescription="{{ bi('slides', 'سلاید', 'شرائح') }}">
        <div class="ja-ex__top">
            @if (filled($heading))
                <h2 class="ja-ex__h"{{ text_dir($heading) }}>{{ $heading }}</h2>
            @endif
            <button type="button" class="ja-ex__play" data-ex-toggle aria-label="{{ bi('Pause or play', 'ڕاگرتن یان لێدان', 'إيقاف أو تشغيل') }}"><span aria-hidden="true"></span></button>
        </div>
        <ol class="ja-ex__scenes">
            @foreach ($scenes as $k => $s)
                @php
                    $bars = array_values(array_filter((array) ($s['bars'] ?? []), fn ($b) => is_numeric($b['v'] ?? null)));
                    $max = $bars ? max(array_map(fn ($b) => (float) $b['v'], $bars)) : 0;
                    $unit = Landmark::t($s, 'unit'); $text = Landmark::t($s, 'text');
                @endphp
                <li class="ja-ex__scene{{ $k === 0 ? ' is-on' : '' }}" aria-label="{{ ($k + 1).' / '.count($scenes) }}">
                    @if (filled($s['value'] ?? null))
                        <p class="ja-ex__big"><span dir="ltr">{{ Landmark::digits($s['value']) }}</span>@if (filled($unit)) <small{{ text_dir($unit) }}>{{ $unit }}</small>@endif</p>
                    @endif
                    @if (filled($text))
                        <p class="ja-ex__text"{{ text_dir($text) }}>{{ $text }}</p>
                    @endif
                    @if ($bars)
                        <dl class="ja-ex__bars">
                            @foreach ($bars as $b)
                                @php $label = Landmark::t($b, 'label'); @endphp
                                <div class="ja-ex__bar" style="--w: {{ $max > 0 ? round(max(1.5, (float) $b['v'] / $max * 100), 1) : 0 }}%">
                                    <dt{{ text_dir($label) }}>{{ $label }}</dt>
                                    <dd><i></i><span dir="ltr">{{ Landmark::digits($b['show'] ?? $b['v']) }}</span></dd>
                                </div>
                            @endforeach
                        </dl>
                    @endif
                </li>
            @endforeach
        </ol>
        <div class="ja-ex__dots" role="tablist">
            @foreach ($scenes as $k => $s)
                <button type="button" role="tab" data-ex-go="{{ $k }}" aria-label="{{ $k + 1 }}"{!! $k === 0 ? ' aria-selected="true"' : '' !!}><i></i></button>
            @endforeach
        </div>
    </section>
@endif
