{{-- The items: a table to type in where there is room, cards that open where there is not. --}}
<section class="aram-card erp-items" aria-labelledby="erp-items">
    <div class="aram-card__head">
        <h2 class="aram-card__title" id="erp-items">Items <span class="erp-count" x-show="sheet.items.length" x-text="sheet.items.length"></span></h2>
        <p class="aram-card__note am-mouse">Drop photos on the page, or paste one from WhatsApp</p>
    </div>

    <template x-if="wide">
        <table class="erp-table">
            <colgroup><col class="c-photo"><col><col class="c-quantity"><col class="c-cost"><col class="c-percent"><col class="c-price"><col class="c-total"><col class="c-step"><col class="c-more"></colgroup>
            <thead><tr>
                <th><span class="fi-sr-only">Photo</span></th><th>Item</th><th>Quantity</th><th>Cost each</th><th>+ %</th><th>Price each, <span x-text="sheet.currency"></span></th><th class="is-num">Total and profit</th><th>Step</th><th></th>
            </tr></thead>
            <template x-for="item in sheet.items" :key="item.id">
                <tbody :class="{ 'is-open': open === item.id }">
                    <tr>
                        <td>@include('erp.pages.order-photo')</td>
                        <td>
                            <input class="erp-box erp-box--name" type="text" dir="auto" autocomplete="off" placeholder="Name" :title="item.label" {{ $box('description', 'Name') }}>
                            <button type="button" class="erp-under" @click="open = open === item.id ? null : item.id" x-text="item.under" tabindex="-1" dir="auto"></button>
                        </td>
                        <td><span class="erp-pair"><input class="erp-box" {!! $number !!} {{ $box('quantity', 'Quantity') }}><input class="erp-box erp-box--unit" type="text" list="erp-units" {{ $box('unit', 'Unit') }}></span></td>
                        <td><span class="erp-pair"><select class="erp-box erp-box--money" {{ $box('cost_currency', 'Currency of the cost') }}>@foreach ($currencies as $code => $sign)<option value="{{ $code }}">{{ $sign }}</option>@endforeach</select><input class="erp-box" {!! $number !!} {{ $box('unit_cost', 'Cost each') }}></span></td>
                        <td><input class="erp-box" {!! $number !!} :placeholder="item.percent" {{ $box('markup_percent', 'Percent on the cost') }}></td>
                        <td><input class="erp-box" {!! $number !!} {{ $box('unit_price', 'Price each') }}></td>
                        <td class="is-num"><b x-text="item.total"></b><small :class="{ 'is-loss': item.loss }" x-text="`profit ${item.profit}`"></small></td>
                        <td>@include('erp.pages.order-step')</td>
                        <td><button type="button" class="erp-icon erp-turn" @click="open = open === item.id ? null : item.id" :aria-expanded="(open === item.id).toString()" aria-label="Supplier, days, link and more">{{ $icon(\Filament\Support\Icons\Heroicon::ChevronDown) }}</button></td>
                    </tr>
                    <template x-if="wrong(item.id)"><tr><td></td><td colspan="8" class="erp-wrong" role="alert" x-text="wrong(item.id)"></td></tr></template>
                    <template x-if="open === item.id"><tr class="erp-more"><td></td><td colspan="8">@include('erp.pages.order-more')</td></tr></template>
                </tbody>
            </template>
            <tbody>
                <template x-for="row in line.adding" :key="row.token">
                    <tr class="erp-ghost">
                        <td><span class="erp-thumb"><img x-show="row.photo" :src="row.photo" alt=""></span></td>
                        <td colspan="8"><b x-text="row.name" dir="auto"></b> @include('erp.pages.order-ghost')</td>
                    </tr>
                </template>
                <tr class="erp-add" @keydown.enter.prevent="$event.target.closest('button') ? $event.target.click() : addTyped(found[at])">
                    <td><button type="button" class="erp-thumb" @click="choose(null)" aria-label="Add photos">{{ $icon(\Filament\Support\Icons\Heroicon::OutlinedCamera) }}</button></td>
                    <td class="erp-find">@include('erp.pages.order-find', ['class' => 'erp-box erp-box--name'])</td>
                    <td><input class="erp-box" {!! $number !!} aria-label="Quantity of the new item" placeholder="1" x-model="fresh.quantity"></td>
                    <td><span class="erp-pair"><select class="erp-box erp-box--money" aria-label="Currency of the cost" x-model="fresh.cost_currency">@foreach ($currencies as $code => $sign)<option value="{{ $code }}">{{ $sign }}</option>@endforeach</select><input class="erp-box" {!! $number !!} aria-label="Cost each of the new item" x-model="fresh.unit_cost"></span></td>
                    <td><input class="erp-box" {!! $number !!} aria-label="Percent on the cost of the new item" :placeholder="sheet.items.at(-1)?.boxes.markup_percent" x-model="fresh.markup_percent"></td>
                    <td><input class="erp-box" {!! $number !!} aria-label="Price each of the new item" x-model="fresh.unit_price"></td>
                    <td colspan="3"><button type="button" class="am-btn am-btn--small" @click="addTyped()">Add item</button></td>
                </tr>
            </tbody>
        </table>
    </template>

    <template x-if="! wide">
        <div>
            <ul class="erp-cards">
                <template x-for="item in sheet.items" :key="item.id">
                    <li :class="{ 'is-open': open === item.id }">
                        <button type="button" class="erp-card" @click="open = open === item.id ? null : item.id" :aria-expanded="(open === item.id).toString()">
                            <span class="erp-thumb" :data-photo="item.id"><img x-show="photoOf(item)" :src="photoOf(item)" alt="" loading="lazy"></span>
                            <span class="erp-card__text"><b x-text="item.label" dir="auto"></b><small x-text="item.says"></small><template x-if="item.delivery"><small x-text="item.delivery" dir="auto"></small></template></span>
                            <span class="erp-card__end"><span class="erp-step__name" :data-step="item.step" x-text="item.stepName"></span><b x-text="item.total"></b></span>
                        </button>
                        <template x-if="wrong(item.id)"><p class="erp-wrong" role="alert" x-text="wrong(item.id)"></p></template>
                        <template x-if="open === item.id"><div class="erp-card__open">
                            <div class="erp-fields">
                                <label class="is-whole">Name<input class="am-field" type="text" dir="auto" autocomplete="off" {{ $box('description', 'Name') }}></label>
                                <label>Quantity<span class="erp-pair"><input class="am-field" {!! $number !!} {{ $box('quantity', 'Quantity') }}><input class="am-field erp-box--unit" type="text" list="erp-units" {{ $box('unit', 'Unit') }}></span></label>
                                <label>Cost each<span class="erp-pair"><select class="am-field erp-box--money" {{ $box('cost_currency', 'Currency of the cost') }}>@foreach ($currencies as $code => $sign)<option value="{{ $code }}">{{ $sign }}</option>@endforeach</select><input class="am-field" {!! $number !!} {{ $box('unit_cost', 'Cost each') }}></span></label>
                                <label>+ % on the cost<input class="am-field" {!! $number !!} :placeholder="item.percent" {{ $box('markup_percent', 'Percent on the cost') }}></label>
                                <label><span>Price each, <span x-text="sheet.currency"></span></span><input class="am-field" {!! $number !!} {{ $box('unit_price', 'Price each') }}></label>
                            </div>
                            <p class="erp-card__sum">Client pays <b x-text="item.total"></b><span :class="{ 'is-loss': item.loss }" x-text="`profit ${item.profit}`"></span></p>
                            @include('erp.pages.order-step')
                            @include('erp.pages.order-more')
                        </div></template>
                    </li>
                </template>
                <template x-for="row in line.adding" :key="row.token">
                    <li class="erp-ghost"><span class="erp-thumb"><img x-show="row.photo" :src="row.photo" alt=""></span><span class="erp-card__text"><b x-text="row.name" dir="auto"></b> @include('erp.pages.order-ghost')</span></li>
                </template>
            </ul>
            <div class="erp-card__open erp-add" x-show="typing" @keydown.enter.prevent="$event.target.closest('button') ? $event.target.click() : addTyped(found[at])">
                <div class="erp-fields">
                    <div class="is-whole erp-find"><span class="erp-label">Name</span>@include('erp.pages.order-find', ['class' => 'am-field'])</div>
                    <label>Quantity<input class="am-field" {!! $number !!} placeholder="1" x-model="fresh.quantity"></label>
                    <label>Cost each<span class="erp-pair"><select class="am-field erp-box--money" aria-label="Currency of the cost" x-model="fresh.cost_currency">@foreach ($currencies as $code => $sign)<option value="{{ $code }}">{{ $sign }}</option>@endforeach</select><input class="am-field" {!! $number !!} aria-label="Cost each" x-model="fresh.unit_cost"></span></label>
                    <label>+ % on the cost<input class="am-field" {!! $number !!} :placeholder="sheet.items.at(-1)?.boxes.markup_percent" x-model="fresh.markup_percent"></label>
                    <label><span>Price each, <span x-text="sheet.currency"></span></span><input class="am-field" {!! $number !!} x-model="fresh.unit_price"></label>
                </div>
                <div class="erp-acts"><button type="button" class="am-btn" @click="addTyped()">Add item</button><button type="button" class="am-btn" @click="typing = false">Close</button></div>
            </div>
            <div class="erp-acts" x-show="! typing">
                <button type="button" class="am-btn" @click="choose(null)">{{ $icon(\Filament\Support\Icons\Heroicon::OutlinedCamera) }}Photo</button>
                <button type="button" class="am-btn" @click="type()">+ Item</button>
            </div>
        </div>
    </template>

    <p class="aram-msg__empty erp-items__empty" x-show="! sheet.items.length && ! line.adding.length">Add photos or type names. If you sold an item before, its photo, supplier, cost and price come along.</p>

    <div class="erp-foot" x-show="sheet.items.length">
        <label>Commission<input class="am-field" type="text" autocomplete="off" placeholder="7.5% or 65" {{ $box('commission', 'Commission, a percent or an amount', 'sheet') }}></label>
        <label x-show="text(sheet, 'commission')">On the invoice<select class="am-field" data-box="0.commission_hidden" :value="text(sheet, 'commission_hidden') && text(sheet, 'commission_hidden') !== '0' ? '1' : '0'"><option value="0">on its own line</option><option value="1">hidden in the prices</option></select></label>
        <label>Discount<input class="am-field" type="text" autocomplete="off" placeholder="10% or 100" {{ $box('discount', 'Discount, a percent or an amount', 'sheet') }}></label>
        <p class="erp-wrong" role="alert" x-show="wrong(0)" x-text="wrong(0)"></p>
    </div>
</section>
