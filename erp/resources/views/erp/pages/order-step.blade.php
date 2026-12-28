{{-- Where the item is. The arrow moves it one step on; the name opens the list, for any step and for going back. --}}
<div class="erp-step" @click.outside="if (menu === item.id) menu = null" @keydown.escape="menu = null">
    <button type="button" class="erp-step__name" :data-step="item.step" @click="menu = menu === item.id ? null : item.id" :aria-expanded="(menu === item.id).toString()" x-text="item.stepName"></button>
    <template x-if="item.delivery"><a class="erp-step__batch" :href="sheet.deliveries.find((one) => one.id === item.deliveryId)?.url" x-navigate x-text="item.delivery" dir="auto"></a></template>
    <template x-if="item.next"><button type="button" class="erp-step__next" @click="step(item, item.next)" :title="(item.steps ?? steps)[item.next]" :aria-label="`Move on to: ${(item.steps ?? steps)[item.next]}`"><span x-text="(item.steps ?? steps)[item.next]"></span>{{ $icon(\Filament\Support\Icons\Heroicon::ChevronRight) }}</button></template>
    <template x-if="menu === item.id"><div class="erp-menu" role="menu">
        <template x-for="(name, key) in item.steps ?? steps" :key="key"><button type="button" role="menuitemradio" :aria-checked="(item.step === key).toString()" @click="item.step === key ? menu = null : step(item, key)" x-text="name"></button></template>
    </div></template>
</div>
