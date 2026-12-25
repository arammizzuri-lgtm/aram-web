{{-- The client's portrait, drawn in this browser from their saved photo
     and kept as strokes (portrait-drawer-admin.js). Keyed to the photo, so
     a new photo brings a fresh field, which draws the new one. --}}
@php
    $pdRecord = $getRecord();
    $pdPhoto = route('filament.studio-aks-panel.testimonial-photo', $pdRecord, false).'?v='.md5((string) $pdRecord->portrait);
    $pdDrawing = $pdRecord->needsDrawing() ? '' : \Illuminate\Support\Facades\Storage::disk('public')->url($pdRecord->portrait_sketch);
    $pdVersioned = fn (string $file) => asset($file).'?v='.filemtime(public_path($file));
    $pdModule = $pdVersioned('portrait-drawer-admin.js');
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="pd" wire:ignore wire:key="pd-{{ md5((string) $pdRecord->portrait) }}"
         data-photo="{{ $pdPhoto }}" data-drawing="{{ $pdDrawing }}" data-detail="{{ $pdRecord->sketch_detail ?: 'balanced' }}"
         data-drawer="{{ $pdVersioned('portrait-drawer.js') }}" data-pencil="{{ $pdVersioned('pencil.js') }}"
         x-data x-init="import(@js($pdModule)).then(m => m.mount($el))">
        <div class="pd__paper"></div>
        <p class="pd__status" aria-live="polite"></p>
        <div class="pd__controls">
            <select class="pd__detail am-field" aria-label="How many lines">
                <option value="soft">Fewer lines</option>
                <option value="balanced">Balanced</option>
                <option value="strong">More lines</option>
            </select>
            <label><input type="checkbox" class="pd__shade" checked> Shading</label>
            <label><input type="checkbox" class="pd__guides" checked> Guide lines</label>
            <button type="button" class="pd__again am-btn am-btn--small">Draw again</button>
        </div>
    </div>
</x-dynamic-component>
