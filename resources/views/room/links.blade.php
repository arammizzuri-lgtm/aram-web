{{-- Open and download $file; $open: false where something else opens it. --}}
@if ($open ?? true)<a class="rm-link" href="{{ $file }}" target="_blank" rel="noopener noreferrer">{{ bival('room_open') }}</a>@endif
<a class="rm-link" href="{{ $file }}?download=1">{{ bival('room_download') }}</a>
