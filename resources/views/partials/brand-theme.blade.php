{{-- In the head of a 2026 page: the visitor's Dark choice read before the
     first paint (brand.js keeps it), then the brand's colours and parts. --}}
<script>try { if (localStorage.getItem('am_theme') === 'dark') document.documentElement.dataset.theme = 'dark'; } catch (e) {}</script>
<link rel="stylesheet" href="{{ asset('brand.css') }}?v={{ filemtime(public_path('brand.css')) }}">
