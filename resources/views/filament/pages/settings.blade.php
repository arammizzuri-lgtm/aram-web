{{-- A page of settings: its form, and Save always in view. --}}
<x-filament-panels::page>
    <form wire:submit="save" class="aram-form">
        {{ $this->form }}
        <div class="aram-form-actions">
            <x-filament::button type="submit">Save changes</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
