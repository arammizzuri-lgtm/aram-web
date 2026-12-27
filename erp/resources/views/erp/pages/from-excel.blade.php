@use('App\Erp\Pages\FromExcel')
@use('App\Services\Suppliers\SheetGoods')
@use('Filament\Support\Icons\Heroicon')
@use('function Filament\Support\generate_icon_html')
<x-filament-panels::page>
<div class="erp-stack" x-data="erpExcel(@js(rtrim(url('/'), '/').'/'.filament()->getPanel('new')->getPath()), {{ $supplierId }}, {{ $limit ?? 0 }})">
    @if ($waiting !== null)
        <section class="aram-card"><div class="aram-msg__empty" role="status">
            <p>The goods are in the list. Now their photos: {{ $waiting }} {{ $waiting === 1 ? 'photo' : 'photos' }} to go.</p>
            <p wire:key="photos-{{ $waiting }}" x-init="$wire.photos()">Keep this page open.</p>
        </div></section>
    @elseif ($name === null)
        <section class="aram-card erp-choose" aria-label="Choose a file" x-on:dragover.prevent="over = true" x-on:dragleave="over = false" x-on:drop.prevent="over = false; send($event.dataTransfer.files[0])" :class="over && 'is-over'">
            <p><b>An Excel file (.xlsx) or .csv, up to {{ $size }}</b></p>
            <p>You see what comes in before anything is saved.</p>
            <button type="button" class="am-btn am-btn--gold" x-on:click="$refs.file.click()" :disabled="busy" x-text="busy ? 'Reading the file…' : 'Choose a file'">Choose a file</button>
            <input type="file" accept=".xlsx,.xlsm,.ods,.csv,.txt,.xls" hidden x-ref="file" x-on:change="send($event.target.files[0]); $event.target.value = ''">
        </section>
        @if ($before)
            <section class="aram-card" aria-labelledby="erp-before">
                <header class="aram-card__head"><h2 class="aram-card__title" id="erp-before">Brought in before</h2></header>
                <x-erp.lines :rows="$before" />
            </section>
        @endif
    @else
        <section class="aram-card" aria-labelledby="erp-file">
            <header class="aram-card__head">
                <h2 class="aram-card__title" id="erp-file" dir="auto">{{ $name }}</h2>
                <button type="button" class="aram-card__link" wire:click="another">Another file</button>
            </header>
            <div class="erp-fields erp-fields--in">
                @if (count($sheets) > 1)
                    <label>Sheet<select class="am-field" wire:model.live.number="sheet">@foreach ($sheets as $at => $one)<option value="{{ $at }}">{{ $one }}</option>@endforeach</select></label>
                @endif
                <label class="is-wide">Titles of the columns<select class="am-field" wire:model.live="head">
                    <option value="">There are none</option>
                    @foreach ($heads as $at => $row)<option value="{{ $at }}">{{ $row }}</option>@endforeach
                </select></label>
                <label>Money of the costs<select class="am-field" wire:model.live="currency">@foreach (FromExcel::CURRENCIES as $code => $sign)<option value="{{ $code }}">{{ $sign }}</option>@endforeach</select></label>
                @if ($alones)
                    <label>A row with only a name<select class="am-field" wire:model.live="alone">
                        <option value="group">is the group below it</option><option value="good">is a good without a cost</option><option value="">is left out</option>
                    </select></label>
                @endif
                @unless ($grouped)
                    <label>Group for those without one<input class="am-field" type="text" list="erp-groups" maxlength="255" wire:model.live.debounce.500ms="group" placeholder="None" autocomplete="off" dir="auto"></label>
                    <datalist id="erp-groups">@foreach ($groups as $one)<option value="{{ $one }}"></option>@endforeach</datalist>
                @endunless
            </div>
            <ul class="erp-lines">
                @foreach ($kinds as $column)
                    <li wire:key="column-{{ $sheet }}-{{ $column['at'] }}"><label @class(['erp-line', 'erp-column', 'is-off' => ($columns[$column['at']] ?? '') === ''])>
                        <span class="erp-line__text"><b dir="auto">{{ $column['title'] ?: 'Column '.$column['letter'] }}</b><small dir="auto">{{ $column['cells'] }}</small></span>
                        <select class="am-field" wire:model.live="columns.{{ $column['at'] }}" aria-label="What column {{ $column['letter'] }} is: {{ $column['title'] }}">@foreach (SheetGoods::KINDS as $kind => $words)<option value="{{ $kind }}">{{ $words }}</option>@endforeach</select>
                    </label></li>
                @endforeach
            </ul>
            <p class="erp-hint">This is how the file was read. Change what is not right. More than one cost column: each is a size.
                @if ($photos){{ $photos }} {{ $photos === 1 ? 'photo' : 'photos' }} in the file: they go to goods that have none yet.@endif
                @if ($more)<b>Only the first 5,000 rows were read. Bring these in, then make a file of the rest.</b>@endif</p>
        </section>

        <section class="aram-card" aria-labelledby="erp-comes">
            <header class="aram-card__head"><h2 class="aram-card__title" id="erp-comes">What comes in</h2></header>
            <div class="erp-tools erp-tools--in">
                <div class="am-seg" role="group" aria-label="Which goods">
                    @foreach (FromExcel::STATES as $state => $words)
                        @if ($counts[$state] || $state === $on)<button type="button" wire:click="$set('show', '{{ $state }}')" aria-pressed="{{ $state === $on ? 'true' : 'false' }}">{{ $words }} <b>{{ $counts[$state] }}</b></button>@endif
                    @endforeach
                </div>
                <label class="am-find__box">{{ generate_icon_html(Heroicon::MagnifyingGlass) }}<span class="fi-sr-only">Find goods in the file</span><input class="am-field" type="search" wire:model.live.debounce.300ms="q" placeholder="Find" autocomplete="off" dir="auto"></label>
            </div>
            <ul class="erp-lines" wire:loading.class="is-waiting">
                @forelse ($rows as $row)
                    <li wire:key="row-{{ $on }}-{{ $row['key'] }}"><div class="erp-line">
                        <span class="erp-line__text"><b dir="auto">{{ $row['name'] }}</b>@if ($row['why'])<small class="is-late" dir="auto">{{ $row['why'] }}</small>@endif @if ($row['says'] !== '')<small dir="auto">{{ $row['says'] }}</small>@endif</span>
                        <span class="erp-line__sum erp-line__costs">@foreach ($row['costs'] as $cost)<span>{{ $cost }}</span>@endforeach</span>
                        <button type="button" class="am-btn am-btn--small" wire:click="leave({{ $row['key'] }})" aria-label="{{ $on === 'out' ? 'Take it in' : 'Leave out' }}: {{ $row['name'] }}">{{ $on === 'out' ? 'Take it in' : 'Leave out' }}</button>
                    </div></li>
                @empty
                    <li class="aram-msg__empty">{{ trim($q) !== '' ? 'Nothing found.' : 'No goods here. Is each column what it says above?' }}</li>
                @endforelse
            </ul>
            @if ($on === 'look' && $rows)<p class="erp-hint">These are not brought in. Change a column above, or type them in the list by hand.</p>@endif
            @if ($left)<p class="aram-card__foot"><button type="button" class="am-btn" wire:click="more">Show more</button></p>@endif
        </section>

        <div class="aram-form-actions">
            <span>{{ $come ? 'You can take it back later.' : 'Nothing new in this file.' }}</span>
            <button type="button" class="am-btn am-btn--gold" wire:click="bring" wire:loading.attr="disabled" @disabled($come === 0 && $photos === 0)>{{ $come ? 'Bring in '.number_format($come).($come === 1 ? ' good' : ' goods') : 'Bring in the photos' }}</button>
        </div>
    @endif
</div>
</x-filament-panels::page>
