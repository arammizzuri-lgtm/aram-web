{{-- One order. Drawn by erpOrder (erp.js) from the sheet OrderSheet writes; every box with a data-box saves alone. --}}
@php
    use Filament\Support\Icons\Heroicon;

    $icon = fn (Heroicon $icon) => \Filament\Support\generate_icon_html($icon);
    // a box of an item (or, with "sheet", of the order itself)
    $box = fn (string $name, string $label, string $of = 'item') => new \Illuminate\Support\HtmlString(
        ($of === 'item' ? ":data-box=\"`\${item.id}.{$name}`\"" : "data-box=\"0.{$name}\"")
        ." aria-label=\"{$label}\" :value=\"text({$of}, '{$name}')\" :class=\"{ 'is-wrong': isWrong(".($of === 'item' ? 'item.id' : 0).", '{$name}') }\""
    );
    $number = 'type="text" inputmode="decimal" autocomplete="off"';
    $currencies = ['CNY' => '¥', 'USD' => '$', 'IQD' => 'IQD'];
    $steps = \App\Services\Deals\ItemSteps::NAMES;
@endphp
<x-filament-panels::page>
<div wire:ignore x-cloak class="erp-order" x-data="erpOrder(@js($sheet), @js($base), @js($steps))"
    @input="typed($event)" @focusin="on($event)" @focusout="left($event)" @keydown.enter="down($event)"
    @paste.window="pasted($event)" @dragover.window="dragged($event)" @dragleave.window="$event.relatedTarget || (drop = false)" @drop.window="dropped($event)"
    @erp-changed.window="refresh()" @erp-item-back.window="back($event.detail.id)" @erp-show.window="show($event.detail.items)">

    <header class="fi-header am-head">
        <a class="am-back" {{ \Filament\Support\generate_href_html($back) }}>
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M12 4 6 10l6 6"/></svg>Orders
        </a>
        <div class="am-head__row">
            <div class="am-head__text">
                <h1 class="fi-header-heading" dir="auto"><template x-if="sheet.clientUrl"><a :href="sheet.clientUrl" x-navigate title="All orders and payments of this client" x-text="sheet.client"></a></template><template x-if="! sheet.clientUrl"><span x-text="sheet.client"></span></template></h1>
                <button type="button" class="erp-facts" @click="pop('details')" title="Change the client, the date or the rates">
                    <span x-text="sheet.number"></span>
                    <span x-text="sheet.date"></span>
                    <span>$1<template x-for="rate in sheet.rates" :key="rate.name"><span> = <b x-text="rate.text ?? `type the ${rate.name} rate`" :class="{ 'is-missing': ! rate.text }"></b></span></template></span>
                    <u>Change</u>
                </button>
            </div>
            <div class="fi-header-actions-ctn erp-do">
                <p class="erp-saying" role="status" :class="{ 'is-stuck': line.stuck }">
                    <span x-text="status()"></span>
                    <template x-if="line.stuck === 'out'"><a href="{{ $signIn }}" target="_blank" rel="noopener">Sign in, then it saves by itself</a></template>
                </p>
                <button type="button" class="am-btn am-wide" @click="pop('received')">+ Payment</button>
                <x-filament::dropdown placement="bottom-end" teleport width="xs">
                    <x-slot name="trigger"><button type="button" class="am-btn am-wide">Send</button></x-slot>
                    <x-filament::dropdown.list>@include('erp.pages.order-send')</x-filament::dropdown.list>
                </x-filament::dropdown>
                <x-filament::dropdown placement="bottom-end" teleport width="xs" class="am-more">
                    <x-slot name="trigger"><x-filament::icon-button :icon="Heroicon::EllipsisHorizontal" color="gray" label="More for this order" /></x-slot>
                    <x-filament::dropdown.list class="erp-phone">
                        <x-filament::dropdown.list.item :icon="Heroicon::OutlinedBanknotes" @click="pop('received'); close()">Client paid me</x-filament::dropdown.list.item>
                        @include('erp.pages.order-send')
                    </x-filament::dropdown.list>
                    <x-filament::dropdown.list>
                        <x-filament::dropdown.list.item :icon="Heroicon::OutlinedPencilSquare" @click="pop('details'); close()">Client, date and rates</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item :icon="Heroicon::OutlinedExclamationTriangle" @click="pop('problem'); close()">Something is wrong</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item x-show="! sheet.state && ! sheet.done" :icon="Heroicon::OutlinedCheckCircle" @click="pop('finish'); close()">The order is finished</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item x-show="! sheet.state" :icon="Heroicon::OutlinedNoSymbol" @click="pop('cancel'); close()">Cancel the order</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item x-show="sheet.state" :icon="Heroicon::OutlinedArrowUturnLeft" @click="pop('reopen'); close()">Open it again</x-filament::dropdown.list.item>
                        <x-filament::dropdown.list.item x-show="! sheet.papers.length && ! sheet.payments.length" :icon="Heroicon::OutlinedTrash" color="danger" @click="pop('deleteOrder'); close()">Delete the order</x-filament::dropdown.list.item>
                    </x-filament::dropdown.list>
                </x-filament::dropdown>
            </div>
        </div>
    </header>

    <template x-if="sheet.state">
        <p class="erp-note"><b x-text="sheet.state === 'finished' ? 'This order is finished.' : 'This order is cancelled.'"></b>
            <button type="button" class="aram-card__link" @click="pop('reopen')">Open it again</button></p>
    </template>
    <template x-if="sheet.done">
        <p class="erp-note"><span><b>This order is finished.</b> Everything is handed over, billed and paid.</span></p>
    </template>
    <template x-for="paper in sheet.changed" :key="paper.id">
        <p class="erp-note erp-note--amber"><span>The order changed after invoice <b x-text="paper.number"></b>. <span x-show="paper.was === paper.now">The amount is the same.</span><span x-show="paper.was !== paper.now">The invoice says <b x-text="paper.was"></b>, now it would say <b x-text="paper.now"></b>.</span></span>
            <button type="button" class="am-btn am-btn--small" @click="pop('updateInvoice', { invoice: paper.id })">Update the invoice</button>
            <button type="button" class="am-btn am-btn--small" x-show="paper.keep" @click="pop('leaveAsBilled', { invoice: paper.id })">Leave it as billed</button></p>
    </template>

    {{-- what the client pays, less what it costs, is the profit; the line under it is cut where the cost ends --}}
    <section class="aram-card erp-sum">
        <button type="button" class="erp-sum__bar" @click="sums = ! sums" :aria-expanded="sums.toString()" aria-controls="erp-sums">
            <span class="erp-sum__one"><small>Client pays</small><b x-text="sheet.pays"></b><template x-if="sheet.paysDollars"><em x-text="sheet.paysDollars"></em></template></span>
            <i aria-hidden="true">−</i>
            <span class="erp-sum__one"><small>It costs me</small><b x-text="sheet.costs"></b></span>
            <i aria-hidden="true">=</i>
            <span class="erp-sum__one erp-sum__mine" :class="{ 'is-loss': sheet.loss }"><small>My profit</small><b x-text="sheet.profit"></b><em x-text="sheet.percent"></em></span>
            <span class="erp-sum__sure"><span class="am-left" :class="sheet.final ? 'am-left--good' : 'am-left--warning'" x-text="sheet.final ? 'Final' : 'Expected'"></span>{{ $icon(Heroicon::ChevronDown) }}</span>
            <span class="erp-cut" aria-hidden="true" x-show="! sheet.loss && sheet.percent" :style="{ '--cost': `${100 - Math.min(100, parseFloat(sheet.percent) || 0)}%` }"><i></i><i></i></span>
        </button>
        <div id="erp-sums" class="erp-sums" x-show="sums">
            <template x-for="side in [['Client pays', sheet.payLines], ['It costs me', sheet.costLines]]" :key="side[0]">
                <div><h3 x-text="side[0]"></h3>
                    <dl><template x-for="row in side[1]" :key="row[0]"><div><dt x-text="row[0]"></dt><dd x-text="row[1]"></dd></div></template></dl>
                    <p x-show="! side[1].length">Nothing yet</p></div>
            </template>
            <div><h3 x-text="sheet.final ? 'Final' : 'Expected, because'"></h3>
                <ul><template x-for="reason in sheet.open" :key="reason"><li x-text="reason"></li></template></ul>
                <p x-show="sheet.final">Everything is bought, delivered and paid for with its real cost.</p></div>
        </div>
    </section>

    @include('erp.pages.order-items')

    <div class="erp-parts">
        <div>
            <x-erp.part name="delivery" title="Delivery" says="sheet.deliveries.length ? (sheet.unbilled.length ? `${sheet.unbilled.length} not billed` : sheet.deliveries.at(-1).state) : 'none yet'">
                <template x-for="delivery in sheet.deliveries" :key="delivery.id">
                    <div class="erp-line">
                        <span class="erp-line__text"><a :href="delivery.url" x-navigate><b x-text="delivery.name" dir="auto"></b></a><small x-text="delivery.items" dir="auto"></small><small x-text="delivery.state"></small></span>
                        <span class="erp-line__sum"><small x-text="delivery.own ? 'their own cargo' : 'costs me'"></small><b x-show="delivery.cost" x-text="delivery.cost"></b><small x-show="! delivery.own" :class="{ 'is-open': delivery.costIs !== 'real cost' }" x-text="delivery.costIs"></small></span>
                        <span class="erp-line__sum"><small x-text="delivery.pays ? 'client pays' : ''"></small><b x-text="delivery.pays"></b><small x-show="! delivery.pays && ! delivery.own" class="is-open">no price yet</small></span>
                        <span class="erp-line__do"><button type="button" class="aram-card__link" @click="pop(delivery.own ? 'ownCargo' : 'deliveryMoney', { delivery: delivery.id })">Change its cost, price or items</button></span>
                    </div>
                </template>
                <p class="aram-msg__empty" x-show="! sheet.deliveries.length">Put bought items on a delivery to follow them and to add what the delivery costs.</p>
                <div class="erp-acts">
                    <button type="button" class="am-btn am-btn--small" @click="pop('putOn')" :disabled="! sheet.loose">Put items on a delivery</button>
                    <button type="button" class="am-btn am-btn--small" @click="pop('ownCargo')" :disabled="! sheet.loose">The client's own cargo</button>
                </div>
            </x-erp.part>

            <x-erp.part name="suppliers" title="Suppliers" says="! sheet.suppliers.length ? 'none yet' : sheet.suppliers.some((one) => one.owes) ? `${sheet.suppliers.filter((one) => one.owes).length} to pay` : 'all paid'">
                <template x-for="supplier in sheet.suppliers" :key="supplier.id">
                    <div class="erp-line">
                        <span class="erp-line__text"><b x-text="supplier.name" dir="auto"></b>
                            <small x-show="supplier.sending" x-text="`sending the money cost ${supplier.sending}`"></small>
                            <small x-show="supplier.discount" x-text="`discount ${supplier.discount}`"></small>
                            <template x-for="cost in supplier.inside" :key="cost.id"><small x-text="`${cost.name} ${cost.amount}`"></small></template></span>
                        <span class="erp-line__sum"><b x-text="supplier.total"></b><small :class="{ 'is-open': supplier.owes }" x-text="supplier.state"></small></span>
                        <span class="erp-line__do">
                            <button type="button" class="aram-card__link" @click="pop('paid', { purchase: supplier.id })">Pay</button>
                            <button type="button" class="aram-card__link" @click="pop('insideChina', { purchase: supplier.id })">Delivery inside China</button>
                            <button type="button" class="aram-card__link" @click="pop('supplierDiscount', { purchase: supplier.id })">Discount</button>
                        </span>
                    </div>
                </template>
                <p class="aram-msg__empty" x-show="! sheet.suppliers.length">Type a supplier at an item, and what you owe them stands here.</p>
                <p class="erp-part__foot" x-show="sheet.suppliers.length && sheet.noSupplier" x-text="`${sheet.noSupplier} ${sheet.noSupplier === 1 ? 'item has' : 'items have'} no supplier`"></p>
            </x-erp.part>

            <x-erp.part name="costs" title="Other costs" says="sheet.costsList.length || 'none'">
                <template x-for="cost in sheet.costsList" :key="cost.id">
                    <button type="button" class="erp-line" @click="pop('cost', { cost: cost.id })">
                        <span class="erp-line__text"><b x-text="cost.name" dir="auto"></b><small x-text="cost.date"></small></span><span class="erp-line__sum"><b x-text="cost.amount"></b></span>
                    </button>
                </template>
                <p class="aram-msg__empty" x-show="! sheet.costsList.length">Customs, delivery in Kurdistan, or anything else you paid for this order.</p>
                <div class="erp-acts"><button type="button" class="am-btn am-btn--small" @click="pop('cost')">Add a cost</button></div>
            </x-erp.part>
        </div>
        <div>
            <x-erp.part name="papers" title="Invoices and payments" says="sheet.papers.length ? `${sheet.left} left` : 'no invoice yet'">
                <template x-for="paper in sheet.papers" :key="paper.kind + paper.id">
                    <div class="erp-line" :class="{ 'is-off': ['withdrawn', 'they said no'].includes(paper.state) }">
                        <span class="erp-line__text"><a :href="paper.url" x-navigate><b x-text="paper.name"></b></a><small x-text="paper.number"></small></span>
                        <button type="button" class="am-btn am-btn--small" x-show="paper.kind === 'offer' && ['not sent yet', 'sent'].includes(paper.state)" @click="pop('accepted', { offer: paper.id })">They said yes</button>
                        <small class="erp-line__state" x-text="paper.state"></small>
                        <span class="erp-line__sum"><b x-text="paper.amount"></b></span>
                    </div>
                </template>
                <template x-for="charge in sheet.unbilled" :key="charge.id">
                    <div class="erp-line">
                        <span class="erp-line__text"><b x-text="charge.name" dir="auto"></b><small class="is-open">not billed yet</small></span>
                        <button type="button" class="am-btn am-btn--small" @click="pop('invoice', { charge: charge.id })">Make invoice</button>
                        <span class="erp-line__sum"><b x-text="charge.amount"></b></span>
                    </div>
                </template>
                <template x-for="payment in sheet.payments" :key="payment.id">
                    <button type="button" class="erp-line erp-line--slim" @click="pop('received', { payment: payment.id })">
                        <span class="erp-line__text"><span x-text="payment.back ? 'Paid back to the client' : 'Payment'"></span><small x-text="payment.date"></small></span><span class="erp-line__sum"><span x-text="(payment.back ? '−' : '') + payment.amount"></span></span>
                    </button>
                </template>
                <dl class="erp-left" x-show="sheet.papers.length || sheet.payments.length">
                    <div><dt>Paid so far</dt><dd x-text="sheet.paid"></dd></div>
                    <div><dt>Left to pay</dt><dd x-text="sheet.left"></dd></div>
                </dl>
                <p class="aram-msg__empty" x-show="! sheet.papers.length && ! sheet.payments.length">Make the invoice for the goods first. The delivery can have its own invoice later.</p>
                <div class="erp-acts">
                    <button type="button" class="am-btn am-btn--small" x-show="! sheet.papers.some((paper) => paper.kind === 'goods' && paper.state !== 'withdrawn')" :disabled="! sheet.items.length" @click="pop('invoice')">Make invoice</button>
                    <button type="button" class="am-btn am-btn--small" x-show="! sheet.papers.length" :disabled="! sheet.items.length" @click="pop('offer')">Price offer</button>
                    <button type="button" class="am-btn am-btn--small" @click="pop('received')">+ Payment</button>
                </div>
            </x-erp.part>

            <template x-if="sheet.problems.length">
                <x-erp.part name="problems" title="Problems" says="sheet.problems.length">
                    <template x-for="problem in sheet.problems" :key="problem.id">
                        <button type="button" class="erp-line" @click="pop('problem', { problem: problem.id })">
                            <span class="erp-line__text"><b x-text="problem.reason || 'No reason typed'" dir="auto"></b><small x-text="problem.to" dir="auto"></small></span><span class="erp-line__sum"><b x-text="problem.amount"></b></span>
                        </button>
                    </template>
                </x-erp.part>
            </template>

            <x-erp.part name="notes" title="Notes" says="['internal_notes', 'customer_notes'].filter((note) => text(sheet, note)).length || 'none'">
                <div class="erp-fields">
                    <label class="is-whole">Only for me<textarea class="am-field" rows="2" dir="auto" {{ $box('internal_notes', 'Note only for me', 'sheet') }}></textarea></label>
                    <label class="is-whole">On the client's paper<textarea class="am-field" rows="2" dir="auto" {{ $box('customer_notes', "Note on the client's paper", 'sheet') }}></textarea></label>
                </div>
            </x-erp.part>
        </div>
    </div>

    <input type="file" accept="image/*" class="fi-sr-only" tabindex="-1" aria-hidden="true" x-ref="file" :multiple="photo === null"
        @change="photo === null ? addPhotos([...$el.files]) : setPhoto(photo, $el.files[0]); $el.value = ''">
    <dialog class="erp-photo" x-ref="photo" @click.self="$el.close()">
        <template x-for="item in sheet.items.filter((item) => item.id === photo)" :key="item.id">
            <div><img :src="line.drafts[`${item.id}.photo`]?.text ?? item.full" :alt="item.label">
                <div class="erp-acts">
                    <button type="button" class="am-btn" @click="$refs.file.click()">Change photo</button>
                    <button type="button" class="am-btn" @click="$refs.photo.close(); takePhoto(item)">Take it away</button>
                    <button type="button" class="am-btn" @click="$refs.photo.close()">Close</button>
                </div></div>
        </template>
    </dialog>
    <div class="erp-drop" x-show="drop" aria-hidden="true"><p>Each photo becomes an item. Dropped on a photo square, it is the photo of that item.</p></div>
    <datalist id="erp-units">@foreach (['pcs', 'set', 'm', 'm²', 'm³', 'kg', 'box', 'roll', 'pair'] as $unit)<option>{{ $unit }}</option>@endforeach</datalist>
    <datalist id="erp-suppliers">@foreach ($suppliers as $supplier)<option>{{ $supplier }}</option>@endforeach</datalist>
</div>
</x-filament-panels::page>
