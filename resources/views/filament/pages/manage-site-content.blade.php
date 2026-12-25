@php
    $results = $this->results();
    $waiting = count(\App\Support\SiteText::untranslated());
    $groups = static::groups();
    $cards = $this->cards();
    $languages = ['en' => 'English', 'ku' => 'Kurdish', 'ar' => 'Arabic'];
@endphp
<x-filament-panels::page>
    <div class="am-find">
        <label class="am-find__box">
            {{ \Filament\Support\generate_icon_html(\Filament\Support\Icons\Heroicon::MagnifyingGlass) }}
            <input type="search" class="am-field" wire:model.live.debounce.400ms="find" placeholder="Find a text by its words, in any language" aria-label="Find a text">
        </label>
        <button type="button" @class(['am-btn', 'is-on' => $this->missing, 'is-none' => ! $waiting]) wire:click="$toggle('missing')" aria-pressed="{{ $this->missing ? 'true' : 'false' }}">
            Missing translations @if ($waiting)<b class="am-count">{{ $waiting }}</b>@endif
        </button>
    </div>

    <div class="am-content">
        {{-- the parts of the website and their sections; on a phone, one list to choose from --}}
        <nav class="am-side" aria-label="Sections">
            @foreach ($groups as $group => $sections)
                <details name="sections" @if (isset($sections[$this->section])) open @endif>
                    <summary>{{ $group }}</summary>
                    @foreach ($sections as $slug => $name)
                        <a {{ \Filament\Support\generate_href_html(static::getUrl(['section' => $slug])) }} @if ($results === null && $this->section === $slug) aria-current="page" @endif>{{ $name }}</a>
                    @endforeach
                </details>
            @endforeach
        </nav>
        <select class="am-field am-side-choose" aria-label="Section"
            x-on:change="Livewire.navigate($event.target.value); $event.target.selectedIndex = [...$event.target.options].findIndex((o) => o.defaultSelected)">
            @foreach ($groups as $group => $sections)
                <optgroup label="{{ $group }}">
                    @foreach ($sections as $slug => $name)
                        <option value="{{ static::getUrl(['section' => $slug]) }}" @selected($this->section === $slug)>{{ $name }}</option>
                    @endforeach
                </optgroup>
            @endforeach
        </select>

        <div class="am-content__main" wire:loading.class="is-waiting" wire:target="find, missing">
            @if ($results !== null)
                <div class="aram-card">
                    <div class="aram-card__head">
                        <h2 class="aram-card__title">
                            @if ($this->missing)
                                Texts missing their Kurdish or Arabic
                            @else
                                {{ count($results) === static::MOST ? 'The first '.static::MOST.' texts' : Str::plural('text', count($results), true) }} with “{{ trim($this->find) }}”
                            @endif
                        </h2>
                        <button type="button" class="aram-card__link" wire:click="$set('find', ''); $set('missing', false)">Back to {{ $this->currentSection() }}</button>
                    </div>
                    @forelse ($results as $r)
                        <a href="{{ $r['url'] }}" class="am-hit">
                            <span class="am-hit__name"><b>{{ $r['label'] }}</b> in {{ $r['section'] }}</span>
                            @foreach ($r['values'] as $lang => $value)
                                <span @if ($lang !== 'en') dir="rtl" lang="{{ $lang === 'ku' ? 'ckb' : 'ar' }}" @endif>
                                    @if (in_array($lang, $r['missing'], true))
                                        <em dir="ltr">No {{ $languages[$lang] }} yet</em>
                                    @else
                                        {{ Str::limit(strip_tags($value), 110) }}
                                    @endif
                                </span>
                            @endforeach
                        </a>
                    @empty
                        <p class="aram-msg__empty">{{ $this->missing ? 'Every text has its Kurdish and Arabic.' : 'No text has these words.' }}</p>
                    @endforelse
                </div>
            @else
                <form wire:submit="save" class="aram-form">
                    <div class="am-content__head">
                        <h2>{{ $this->currentSection() }}</h2>
                        @if (count($cards) > 3)
                            <p>@foreach ($cards as $card => $texts)<a href="#c-{{ Str::slug($card) }}">{{ $card }}</a>@endforeach</p>
                        @endif
                    </div>

                    @if ($this->form->getComponents())
                        {{ $this->form }}
                    @endif

                    @foreach ($cards as $card => $texts)
                        <section class="aram-card am-texts" id="c-{{ Str::slug($card) }}">
                            <div class="am-texts__head">
                                <h3 class="aram-card__title">{{ count($cards) > 1 || $this->form->getComponents() ? $card : 'Texts' }}</h3>
                                <p aria-hidden="true">@foreach ($languages as $language)<span>{{ $language }}</span>@endforeach</p>
                            </div>
                            @foreach ($texts as $key => $text)
                                <div class="am-text" id="t-{{ $key }}">
                                    <p>{{ $text['name'] }}</p>
                                    @foreach ($languages as $lang => $language)
                                        {{-- as tall as its text; rows is for browsers that cannot do that by themselves --}}
                                        <textarea class="am-field" data-l="{{ $lang }}" wire:model="data.{{ $key }}_{{ $lang }}" aria-label="{{ $text['name'] }}, {{ $language }}"
                                            rows="{{ max($text['long'] ? 2 : 1, (int) ceil(mb_strlen($this->data["{$key}_{$lang}"] ?? '') / 36)) }}"
                                            @if ($lang !== 'en') dir="rtl" lang="{{ $lang === 'ku' ? 'ckb' : 'ar' }}" @endif
                                            @unless ($text['long']) maxlength="3000" x-on:keydown.enter.prevent @endunless></textarea>
                                    @endforeach
                                </div>
                            @endforeach
                        </section>
                    @endforeach

                    <div class="aram-form-actions">
                        @if ($cards)
                            @include('filament.shell.languages', ['counts' => false])
                        @endif
                        <x-filament::button type="submit">Save changes</x-filament::button>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-filament-panels::page>
