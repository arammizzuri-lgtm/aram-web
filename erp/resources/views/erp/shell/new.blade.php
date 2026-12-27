{{-- "+ New", the one gold button: at the foot of the sidebar on a laptop, in the middle of the bar on a phone. --}}
@props(['words' => 'New'])
<x-filament::dropdown placement="top" teleport class="erp-new">
    <x-slot name="trigger">
        <button type="button" class="erp-new__btn" aria-label="New">
            <svg viewBox="0 0 20 20" aria-hidden="true"><path d="M10 4v12M4 10h12"/></svg><span>New</span>
        </button>
    </x-slot>
    <x-filament::dropdown.list>
        @foreach (\App\Erp\Menu::create() as $name => [$label, $icon])
            <x-filament::dropdown.list.item :icon="$icon" x-on:click="$dispatch('quick', { name: '{{ $name }}' }); close()">{{ $label }}</x-filament::dropdown.list.item>
        @endforeach
    </x-filament::dropdown.list>
</x-filament::dropdown>
