{{-- In the save bar of a form with texts in three languages: which of them the form
     shows, and how many texts Kurdish and Arabic still lack (not with counts: false). --}}
<div class="am-langs" role="group" aria-label="Language shown" x-data="amLanguages({{ ($counts ?? true) ? '' : 'false' }})" x-on:focusout.window.debounce.400ms="count()">
    @foreach (['en' => ['English', 'EN'], 'ku' => ['Kurdish', 'KU'], 'ar' => ['Arabic', 'AR'], 'all' => ['All', 'All']] as $lang => [$name, $short])
        <button type="button" x-on:click="write = '{{ $lang }}'" x-bind:aria-pressed="write === '{{ $lang }}'"
            @if (in_array($lang, ['ku', 'ar'])) x-bind:title="missing.{{ $lang }} ? missing.{{ $lang }} + ' without {{ $name }} yet' : ''" @endif>
            <span class="am-langs__long">{{ $name }}</span><span class="am-langs__short" aria-hidden="true">{{ $short }}</span>
            @if (in_array($lang, ['ku', 'ar']))<b x-cloak x-show="missing.{{ $lang }}" x-text="missing.{{ $lang }}"></b>@endif
        </button>
    @endforeach
</div>
