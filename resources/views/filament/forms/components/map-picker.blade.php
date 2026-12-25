@php
    use Illuminate\Support\Str;

    // Sibling lat/lng live in the same container as this field
    // (e.g. "data.map_picker" -> "data.lat" / "data.lng").
    $prefix   = Str::contains($getStatePath(), '.') ? Str::beforeLast($getStatePath(), '.') : '';
    $dot      = $prefix === '' ? '' : $prefix . '.';
    $config   = [
        'latPath' => $dot . 'lat',
        'lngPath' => $dot . 'lng',
        'center'  => $field->getCenter(),
        'zoom'    => $field->getZoom(),
        'tiles'   => $field->getTiles(),
    ];
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        class="amp-wrap"
        wire:ignore
        x-data="mapPicker(@js($config))"
    >
        <div class="amp-search">
            <input
                type="text"
                class="am-field"
                placeholder="Find a place, for example Erbil Citadel"
                aria-label="Find a place"
                x-on:keydown.enter.prevent="search($event.target.value)"
                x-ref="q"
            >
            <button type="button" class="am-btn" x-on:click="search($refs.q.value)" x-bind:disabled="searching">
                <span x-show="!searching">Search</span>
                <span x-show="searching">…</span>
            </button>
        </div>

        <div class="amp-map" x-ref="map"><p x-show="offline" x-cloak>The map could not be loaded. Check the internet connection and open the page again.</p></div>

        <div class="amp-foot">
            <span class="amp-coords" x-show="lat !== null && lng !== null">
                Pin: <b x-text="lat"></b>, <b x-text="lng"></b>
            </span>
            <span class="amp-coords" x-show="lat === null || lng === null">
                Click the map to put the pin; drag it to move it.
            </span>
            <button type="button" class="am-btn am-btn--small" x-show="lat !== null" x-on:click="clear()">
                Remove pin
            </button>
        </div>
    </div>
</x-dynamic-component>
