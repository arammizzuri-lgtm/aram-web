{{-- Beside the search, on every page: start something new, and the website itself. --}}
<x-filament::dropdown placement="bottom-end" teleport class="am-new">
    <x-slot name="trigger">
        <button type="button" class="am-new__btn" aria-label="New">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg><span>New</span>
        </button>
    </x-slot>
    <x-filament::dropdown.list>
        @foreach (\App\Filament\AdminMenu::create() as $new)
            <x-filament::dropdown.list.item tag="a" :href="$new['url']" :icon="$new['icon']">{{ $new['label'] }}</x-filament::dropdown.list.item>
        @endforeach
    </x-filament::dropdown.list>
</x-filament::dropdown>
<a class="am-site" href="{{ url('/') }}" target="_blank" rel="noopener" aria-label="Open the website">
    <span>Website</span><svg viewBox="0 0 20 20" aria-hidden="true"><path d="M7 5h8v8M15 5 5 15"/></svg>
</a>
