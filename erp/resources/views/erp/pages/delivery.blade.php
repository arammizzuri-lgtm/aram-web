@use('App\Erp\Quick')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_href_html')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
<div class="erp-order">
    <div class="erp-tools">
        <div class="am-seg" role="group" aria-label="Where it is">
            @foreach ($steps as $step => $name)
                <button type="button" aria-pressed="{{ $status === $step ? 'true' : 'false' }}" @if ($status !== $step) x-on:click="{{ $press[$step] }}" @endif>@if ($step === 'awaiting')<span class="am-phone">In China</span><span class="am-wide">{{ $name }}</span>@else{{ $name }}@endif</button>
            @endforeach
        </div>
        <p class="erp-saying" role="status"><span wire:loading.delay>Saving…</span></p>
    </div>

    @if ($late)<p class="erp-note erp-note--amber">It should have arrived {{ $late }} {{ $late === 1 ? 'day' : 'days' }} ago.</p>@endif
    @if ($battery)<p class="erp-note erp-note--amber" dir="auto">{{ $battery }}</p>@endif

    @if ($orders)
        <section class="aram-card" aria-labelledby="erp-cost">
            <header class="aram-card__head"><h2 class="aram-card__title" id="erp-cost">{{ $own ? 'Your fee' : 'What it costs' }}</h2></header>
            @unless ($own)
                <div class="erp-foot">
                    <x-erp.box box="bill" label="The whole bill" :value="$bill['amount']" :wrong="$wrong">
                        <select class="am-field" aria-label="Currency of the bill" x-bind:value="@js($bill['currency'])" wire:change="save('currency', $event.target.value)">
                            @foreach (['USD' => '$', 'CNY' => '¥', 'IQD' => 'IQD'] as $currency => $sign)<option value="{{ $currency }}" @selected($bill['currency'] === $currency)>{{ $sign }}</option>@endforeach
                        </select>
                    </x-erp.box>
                    <div class="am-seg" role="group" aria-label="The bill is">
                        <button type="button" aria-pressed="{{ $bill['real'] ? 'false' : 'true' }}" wire:click="save('real', 'guess')">A guess</button>
                        <button type="button" aria-pressed="{{ $bill['real'] ? 'true' : 'false' }}" wire:click="save('real', 'real')">The real cost</button>
                    </div>
                    @if ($divides)
                        <div class="erp-divide" role="group" aria-label="Divide the bill between the clients">
                            @foreach ($divides as $by => $name)<button type="button" class="am-btn am-btn--small" wire:click="save('divide', '{{ $by }}')">Divide by {{ $name }}</button>@endforeach
                        </div>
                    @endif
                    @isset($wrong['divide'])<p class="erp-wrong" role="alert">{{ $wrong['divide'] }}</p>@endisset
                    @isset($wrong['real'])<p class="erp-wrong" role="alert">{{ $wrong['real'] }}</p>@endisset
                </div>
            @endunless

            <ul>
                @foreach ($orders as $order)
                    <li wire:key="share-{{ $order['id'] }}" @class(['erp-share', 'is-alone' => $own || ! $shared])>
                        <a class="erp-share__who" {{ generate_href_html($order['url']) }}><b dir="auto">{{ $order['client'] }}</b><small>{{ $order['number'] }}</small>@if ($order['items'])<small dir="auto">{{ $order['items'] }}</small>@endif</a>
                        @if ($shared && ! $own)<x-erp.box box="cost" label="It costs me" :of="$order['id']" :value="$order['cost']" :sign="['USD' => '$', 'CNY' => '¥'][$bill['currency']] ?? 'IQD'" :wrong="$wrong" />@endif
                        <div>
                            <x-erp.box box="price" :label="$own ? 'Your fee for handling' : 'The client pays'" :of="$order['id']" :value="$order['price']" :sign="$order['sign']" :wrong="$wrong" />
                            @if ($order['how'])<small class="erp-share__how">{{ $order['how'] }}</small>@endif
                        </div>
                        @unless ($own)
                            <div class="erp-share__size">
                                @foreach (['cartons' => 'Cartons', 'kg' => 'kg', 'cbm' => 'CBM'] as $of => $name)<x-erp.box :box="$of" :label="$name" :of="$order['id']" :value="$order[$of]" :wrong="$wrong" />@endforeach
                            </div>
                        @endunless
                        <div class="erp-share__do">
                            @if ($order['billed'])<small>On invoice {{ $order['billed'] }}</small>@endif
                            @if ($order['canBill'])<button type="button" class="am-btn am-btn--small" x-on:click="{{ Quick::opens('invoice', ['deal' => $order['id'], 'charge' => $order['charge']]) }}">Make invoice</button>@endif
                            @unless ($own)<button type="button" class="aram-card__link" x-on:click="{{ Quick::opens('deliveryMoney', ['deal' => $order['id'], 'delivery' => $id]) }}">Count it by %, kg or CBM</button>@endunless
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($left || $over || $pays || $size)
                <dl class="erp-left erp-left--sums">
                    @if ($size)<div><dt>Together</dt><dd>{{ $size }}</dd></div>@endif
                    @if ($left)<div class="is-open"><dt>Still to divide</dt><dd>{{ $left }}</dd></div>@endif
                    @if ($over)<div class="is-open"><dt>The parts are</dt><dd>{{ $over }} more than the bill</dd></div>@endif
                    @if ($pays)<div><dt>{{ $shared ? 'Clients pay' : 'The client pays' }}</dt><dd>{{ $pays }}</dd></div>@endif
                    @if ($earns)<div><dt>I earn on it</dt><dd>{{ $earns }}</dd></div>@endif
                </dl>
            @endif
        </section>

        <section class="aram-card" aria-labelledby="erp-goods">
            <header class="aram-card__head"><h2 class="aram-card__title" id="erp-goods">Goods</h2></header>
            @foreach ($orders as $order)
                <div class="erp-goods" wire:key="goods-{{ $order['id'] }}">
                    <div class="erp-goods__head">
                        <h3><span dir="auto">{{ $order['client'] }}</span> <small>{{ $order['number'] }}</small></h3>
                        @if (count($order['notInChina']) > 1)<button type="button" class="am-btn am-btn--small" x-on:click="{{ Quick::opens('step', ['lines' => $order['notInChina'], 'to' => 'in_china']) }}">All are in China</button>@endif
                        @if ($order['lines'] && ! $own && $status !== 'delivered')<button type="button" class="aram-card__link" x-on:click="{{ Quick::opens('deliveryMoney', ['deal' => $order['id'], 'delivery' => $id]) }}">Change its items</button>@endif
                        @if ($shared && $order['waiting'])<button type="button" class="am-btn am-btn--small" x-on:click="{{ Quick::opens('step', ['lines' => $order['waiting'], 'to' => 'handed_over']) }}">Handed over</button>@endif
                    </div>
                    @if ($order['lines'])
                        <ul>
                            @foreach ($order['lines'] as $line)
                                <li class="erp-good" wire:key="good-{{ $line['id'] }}">
                                    <span class="erp-thumb">@if ($line['photo'])<img src="{{ $line['photo'] }}" alt="" loading="lazy">@else{{ generate_icon_html(Heroicon::OutlinedPhoto) }}@endif</span>
                                    <span class="erp-line__text"><b dir="auto">{{ $line['name'] }}</b><small dir="auto">{{ $line['says'] }}</small></span>
                                    @if ($line['state'])<small @class(['is-open' => $line['late']])>{{ $line['state'] }}</small>@endif
                                    @if ($line['tick'])<label class="erp-tick"><input type="checkbox" class="fi-checkbox-input" @checked($line['there']) x-bind:checked="@js($line['there'])" wire:change="inChina({{ $line['id'] }}, $event.target.checked)">In China</label>@endif
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p class="erp-note"><span>Which of its items are on it?</span> <button type="button" class="am-btn am-btn--small" x-on:click="{{ Quick::opens('deliveryMoney', ['deal' => $order['id'], 'delivery' => $id]) }}">Tick them</button></p>
                    @endif
                </div>
            @endforeach
        </section>
    @else
        <section class="aram-card"><p class="aram-msg__empty">Nothing is on it yet. Press Add goods and tick what goes on it, from any order.</p></section>
    @endif
</div>
</x-filament-panels::page>
