<button type="button" class="erp-thumb" :data-photo="item.id" @click="photoOf(item) ? lookAt(item) : choose(item.id)" :aria-label="photoOf(item) ? 'Look at the photo' : 'Add a photo'">
    <template x-if="photoOf(item)"><img :src="photoOf(item)" alt="" loading="lazy"></template>
    <template x-if="! photoOf(item)">{{ $icon(\Filament\Support\Icons\Heroicon::OutlinedCamera) }}</template>
</button>
