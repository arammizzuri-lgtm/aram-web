{{-- A chart drawn like an architect's sheet (section cuts, hatching, dimension lines, a scale bar) by journal-charts.js
     in the page's language; the block only says which chart ($d['v']) goes here. --}}
@once
    <link rel="stylesheet" href="{{ asset('journal-charts.css') }}?v={{ filemtime(public_path('journal-charts.css')) }}">
    <script src="{{ asset('journal-charts.js') }}?v={{ filemtime(public_path('journal-charts.js')) }}" defer></script>
@endonce
<section class="ja-text ich">
    <figure class="ich__fig" data-chart="{{ $d['v'] ?? '' }}"></figure>
</section>
