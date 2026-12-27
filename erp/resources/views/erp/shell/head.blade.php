{{-- In the <head> of every page: the website admin's own stylesheet from the same domain, then what only the ERP has. --}}
@php($admin = dirname(public_path()).'/admin.css')
<link rel="stylesheet" href="/admin.css?v={{ filemtime($admin) }}" data-navigate-track>
<link rel="stylesheet" href="{{ asset('erp.css') }}?v={{ filemtime(public_path('erp.css')) }}" data-navigate-track>
{{-- lists and calendars stand in the first pop-up at once: the cursor finds its first box --}}
@foreach (['select', 'date-time-picker'] as $part)
<link rel="modulepreload" href="{{ \Filament\Support\Facades\FilamentAsset::getAlpineComponentSrc($part, 'filament/forms') }}">
@endforeach
<meta name="robots" content="noindex">
<meta name="theme-color" content="#F4F1EB">
<script src="{{ asset('erp.js') }}?v={{ filemtime(public_path('erp.js')) }}" data-navigate-track></script>
