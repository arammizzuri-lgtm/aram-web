{{-- The picture of a drawing, a change or meeting notes; a PDF is drawn as a
     sheet, and among the drawings shows its own first page (room-pins.js).
     $file: its address; $image; $title; $pins: opens in the viewer. --}}
<a class="rm-item__pic" href="{{ $file }}" target="_blank" rel="noopener noreferrer" aria-label="{{ bival('room_open') }}: {{ $title }}" @if ($pins ?? false) data-pins-open @unless ($image) data-pdf @endunless @endif>
    @if ($image)
        <img src="{{ $file }}" alt="" loading="lazy" decoding="async">
    @else
        <svg class="rm-m" aria-hidden="true"><use href="#m-sheet"/></svg>
    @endif
</a>
