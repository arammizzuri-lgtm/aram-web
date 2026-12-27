@use('App\Erp\Quick')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
<div class="erp-order" x-data="erpGoods(@js(rtrim(url('/'), '/').'/'.filament()->getPanel('new')->getPath()))">
    @if ($many)
        <div class="erp-tools">
            <div class="am-seg" role="group" aria-label="Which goods">
                <button type="button" wire:click="$set('open', false)" aria-pressed="{{ $open ? 'false' : 'true' }}">All <b>{{ $many }}</b></button>
                <button type="button" wire:click="$set('open', true)" aria-pressed="{{ $open ? 'true' : 'false' }}">Need a price <b>{{ $need }}</b></button>
            </div>
            <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find goods in this list</span>
                <input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="Name, group or size" autocomplete="off" dir="auto">
            </label>
        </div>
    @endif

    @forelse ($groups as $group)
        <section class="aram-card" aria-labelledby="erp-{{ $group['key'] }}" wire:key="{{ $group['key'] }}">
            <header class="aram-card__head">
                <h2 class="aram-card__title" id="erp-{{ $group['key'] }}"><span dir="auto">{{ $group['name'] }}</span> <span class="erp-count">{{ $group['many'] }}</span></h2>
                @if ($group['called'])<button type="button" class="aram-card__link" x-on:click="{{ Quick::opens('group', ['supplier' => $supplierId, 'group' => $group['key']]) }}" aria-label="Change the group {{ $group['name'] }}">Change</button>@endif
            </header>
            <ul class="erp-costs">
                @if ($group['all'])
                    <li class="erp-cost erp-cost--all" wire:key="all">
                        <span class="erp-line__text"><b>All {{ $group['many'] }}</b><small>One cost for every one of them</small></span>
                        <div class="erp-cost__boxes">
                            @foreach ($group['all'] as $box)
                                <x-erp.cost :id="$group['key'].' '.$box['label']" :label="$box['label']" :of="'all '.$group['many']" :value="$box['value']" :sign="$box['sign']" :wrong="$wrong"
                                    :saves="'saveAll('.Js::from($group['key']).', '.Js::from($box['label'])" :placeholder="$box['differs'] ? 'mixed' : null" />
                            @endforeach
                        </div>
                    </li>
                @endif
                @foreach ($group['rows'] as $row)
                    <li class="erp-cost" wire:key="{{ $row['key'] }}">
                        @if ($row['id'])
                            <button type="button" class="erp-thumb" x-on:click="choose({{ $row['id'] }})" :aria-busy="(busy === {{ $row['id'] }}).toString()" aria-label="{{ $row['photo'] ? 'Another photo' : 'Add a photo' }}: {{ $row['name'] }}">@if ($row['photo'])<img src="{{ $row['photo'] }}" alt="" loading="lazy">@else{{ generate_icon_html(Heroicon::OutlinedPhoto) }}@endif</button>
                        @endif
                        <button type="button" class="erp-line__text" title="Change it" x-on:click="{{ Quick::opens('goods', ['supplier' => $supplierId, 'good' => $row['key']]) }}"><b dir="auto">{{ $row['name'] }}</b>@if ($row['says'] !== '')<small dir="auto">{{ $row['says'] }}</small>@endif</button>
                        <div class="erp-cost__boxes">
                            @foreach ($row['prices'] as $box)
                                <x-erp.cost :id="$box['key']" :label="$box['label']" :of="$row['name']" :value="$box['value']" :sign="$box['sign']" :wrong="$wrong" :saves="'save('.Js::from($box['key'])" />
                            @endforeach
                        </div>
                    </li>
                @endforeach
            </ul>
            @if ($group['more'])<p class="aram-card__foot"><button type="button" class="am-btn" wire:click="whole('{{ $group['key'] }}')">Show all {{ $group['many'] }}</button></p>@endif
        </section>
    @empty
        <section class="aram-card"><div class="aram-msg__empty">
            @if (trim($q) !== '')
                <p>Nothing found for “{{ trim($q) }}”.</p>
            @elseif ($open)
                <p>Everything has a price.</p>
            @else
                <p>Nothing in this list yet. Press Add goods and type what they sell, or From Excel if they sent you a file. Do they sell the same things as another supplier? Then press Copy from another supplier, and only type the costs.</p>
            @endif
        </div></section>
    @endforelse
    <input type="file" accept="image/*" hidden x-ref="photo" x-on:change="set($event.target.files[0]); $event.target.value = ''">
</div>
</x-filament-panels::page>
