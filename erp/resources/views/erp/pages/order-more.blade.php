{{-- The rest of an item, and what can be done with it. The link and the days are only for the owner. --}}
<div class="erp-fields">
    <label>Supplier<input class="am-field" type="text" list="erp-suppliers" dir="auto" autocomplete="off" {{ $box('supplier', 'Supplier') }}></label>
    <label>Days until it is ready<input class="am-field" {!! $number !!} {{ $box('ready_days', 'Days until it is ready') }}></label>
    <label>Size or colour<input class="am-field" type="text" dir="auto" autocomplete="off" {{ $box('specification', 'Size or colour') }}></label>
    <label>Kurdish name<input class="am-field" type="text" dir="auto" lang="ckb" autocomplete="off" {{ $box('description_ku', 'Kurdish name') }}></label>
    <label class="is-wide">Link<span class="erp-pair"><input class="am-field" type="url" inputmode="url" dir="ltr" autocomplete="off" {{ $box('source_url', 'Link') }}><template x-if="/^https?:\/\//i.test(item.boxes.source_url)"><a class="am-btn" :href="item.boxes.source_url" target="_blank" rel="noopener noreferrer">Open</a></template></span></label>
    <label class="is-tick"><input type="checkbox" class="fi-checkbox-input" :data-box="`${item.id}.contains_battery`" :checked="text(item, 'contains_battery')">It has a battery, so it can't fly as normal cargo</label>
</div>
<div class="erp-acts">
    <button type="button" class="am-btn am-btn--small" x-show="! wide || ! photoOf(item)" @click="photoOf(item) ? lookAt(item) : choose(item.id)" x-text="photoOf(item) ? 'Photo' : 'Add a photo'"></button>
    <button type="button" class="am-btn am-btn--small" @click="pop('split', { line: item.id })">Split</button>
    <button type="button" class="am-btn am-btn--small" x-show="item.part" @click="pop('join', { line: item.id })">Join the parts</button>
    <button type="button" class="am-btn am-btn--small" @click="pop('problem', { line: item.id })">Something is wrong</button>
    <button type="button" class="am-btn am-btn--small erp-remove" @click="remove(item)">Remove</button>
</div>
