{{-- The name of a new item. What was sold before under it, and what the price lists have, opens under the box. --}}
<input class="{{ $class }}" type="text" dir="auto" autocomplete="off" aria-label="Name of the new item" placeholder="New item" x-model="fresh.description" @input="look()"
    role="combobox" aria-autocomplete="list" aria-controls="erp-found" :aria-expanded="(found.length > 0).toString()" :aria-activedescendant="found[at] ? `erp-found-${at}` : null"
    @keydown.arrow-down.prevent="at = Math.min(at + 1, found.length - 1)" @keydown.arrow-up.prevent="at = Math.max(at - 1, -1)" @keydown.escape="found = []">
<div class="erp-found" id="erp-found" role="listbox" x-show="found.length" @click.outside="found = []">
    <template x-for="(row, n) in found" :key="row.again ?? row.key">
        <button type="button" role="option" tabindex="-1" :id="`erp-found-${n}`" :aria-selected="(n === at).toString()" @mousedown.prevent @click="addTyped(row)">
            <span class="erp-thumb"><img x-show="row.photo" :src="row.photo" alt="" loading="lazy"></span>
            <span class="erp-found__text"><b x-text="row.name" dir="auto"></b><small x-text="row.key ? 'from your price lists' : (row.supplier ?? 'no supplier')" dir="auto"></small></span>
            <span class="erp-found__sum"><small x-show="row.cost" x-text="`cost ${row.cost}`"></small><small x-show="row.price" x-text="`price ${row.price}`"></small></span>
        </button>
    </template>
</div>
