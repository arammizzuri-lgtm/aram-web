{{-- "In one minute": an essay's figures told as short scenes that play one after another (journal-essay.css, landmark.js):
     a small drawing, a big figure, a sentence in plain words, and bars that grow to compare. Without JavaScript, or with
     reduced motion, every scene simply shows, one under the other. --}}
@php
    use App\Models\Landmark;
    $scenes = array_values(array_filter((array) ($d['scenes'] ?? []), fn ($s) => filled($s['value'] ?? null) || filled(Landmark::t($s, 'text'))));
    $heading = Landmark::t($d, 'heading');
    // line drawings on a 68×68 grid: walnut lines, gold for the point of each scene
    $icons = [
        'plant' => '<path class="s" d="M8 60V34l12-8v8l12-8v8h8V12h8v48z"/><rect class="g" x="9" y="44" width="38" height="15"/><path class="s" d="M4 60h60"/>',
        'growth' => '<path class="s" d="M6 60V34l10-7v7l10-7v7h7V14h7v46z"/><path class="gs" d="M52 22v20M42 32h20"/><path class="s" d="M2 60h64"/>',
        'house' => '<path class="s" d="M10 60V30l24-16 24 16v30z"/><rect class="g" x="26" y="36" width="16" height="12"/><path class="s" d="M26 36h16v12H26zM34 40v4M4 60h60"/>',
        'gas' => '<path class="s" d="M10 60V30l24-16 24 16v30z"/><path class="g" d="M34 54c-6 0-8-5-6-9 1 3 3 3 3 3-1-5 2-9 5-11-1 4 4 6 4 11 0 4-2 6-6 6z"/><path class="s" d="M4 60h60"/>',
        'wall' => '<rect class="s" x="24" y="10" width="18" height="50"/><path class="s" d="M24 20l18 10M24 34l18 10M24 48l18 10"/><path class="gs" d="M44 24h16M44 36h16M44 48h16M54 20l6 4-6 4M54 32l6 4-6 4M54 44l6 4-6 4"/>',
        'insulation' => '<rect class="s" x="18" y="10" width="18" height="50"/><rect class="g" x="38" y="10" width="10" height="50"/><path class="s" d="M38 10h10v50H38z"/><path class="s" d="M50 34h8" stroke-dasharray="2 3"/>',
        'bill' => '<path class="s" d="M16 8h28l8 8v44H16z"/><path class="s" d="M22 22h20M22 30h20M22 38h12"/><path class="gs" d="M58 26v26M50 44l8 8 8-8"/>',
        'grid' => '<path class="s" d="M20 62l14-52 14 52M24 46h20M27 34h14M14 20h40M30 20l4-10 4 10"/><path class="gs" d="M6 30c4-4 8-4 12 0M50 30c4-4 8-4 12 0"/>',
        'check' => '<path class="s" d="M10 60V30l24-16 24 16v30z"/><rect class="g" x="6" y="26" width="56" height="6"/><path class="gs" d="M24 44l7 7 13-14"/><path class="s" d="M4 60h60"/>',
    ];
@endphp
@if ($scenes)
    <section class="ja-ex" data-explainer aria-roledescription="{{ bi('slides', 'سلاید', 'شرائح') }}">
        @if (filled($heading))
            <h2 class="ja-ex__h"{{ text_dir($heading) }}>{{ $heading }}</h2>
        @endif
        <ol class="ja-ex__scenes">
            @foreach ($scenes as $k => $s)
                @php
                    $bars = array_values(array_filter((array) ($s['bars'] ?? []), fn ($b) => is_numeric($b['v'] ?? null)));
                    $max = $bars ? max(array_map(fn ($b) => (float) $b['v'], $bars)) : 0;
                    $unit = Landmark::t($s, 'unit'); $text = Landmark::t($s, 'text'); $note = Landmark::t($s, 'note');
                    $icon = $icons[$s['icon'] ?? ''] ?? null;
                @endphp
                <li class="ja-ex__scene{{ $k === 0 ? ' is-on' : '' }}{{ $icon ? ' has-icon' : '' }}" aria-label="{{ ($k + 1).' / '.count($scenes) }}">
                    @if ($icon)
                        <svg class="ja-ex__icon" viewBox="0 0 68 68" aria-hidden="true">{!! $icon !!}</svg>
                    @endif
                    <div>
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
                        @if (filled($note))
                            <p class="ja-ex__note"{{ text_dir($note) }}>{{ $note }}</p>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
        <div class="ja-ex__ctrl">
            <button type="button" class="ja-ex__btn ja-ex__prev" data-ex-step="-1" aria-label="{{ bi('Back', 'پێشوو', 'السابق') }}"><span aria-hidden="true">←</span></button>
            <button type="button" class="ja-ex__btn ja-ex__play" data-ex-toggle aria-label="{{ bi('Pause or play', 'ڕاگرتن یان لێدان', 'إيقاف أو تشغيل') }}"><span aria-hidden="true"></span></button>
            <div class="ja-ex__dots" role="tablist">
                @foreach ($scenes as $k => $s)
                    <button type="button" role="tab" data-ex-go="{{ $k }}" aria-label="{{ $k + 1 }}"{!! $k === 0 ? ' aria-selected="true"' : '' !!}><i></i></button>
                @endforeach
            </div>
            <span class="ja-ex__count" dir="ltr" data-ex-count>{{ Landmark::digits('1 / '.count($scenes)) }}</span>
            <button type="button" class="ja-ex__btn ja-ex__next" data-ex-step="1" aria-label="{{ bi('Next', 'دواتر', 'التالي') }}"><span aria-hidden="true">→</span></button>
        </div>
    </section>
@endif
