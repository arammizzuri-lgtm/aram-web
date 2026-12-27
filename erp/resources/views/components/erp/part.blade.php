{{-- A part of a page under the items. On a wide screen it is simply there; on a narrow one it is one line that opens. --}}
@props(['name', 'title', 'says'])
<details {{ $attributes->class(["aram-card erp-part erp-part--{$name}"]) }} :open="wide || parts.{{ $name }} === true">
    <summary @click.prevent="wide || (parts.{{ $name }} = ! parts.{{ $name }})" :tabindex="wide ? -1 : 0">
        <h2 class="aram-card__title">{{ $title }}</h2>
        <template x-if="! wide"><span x-text="{{ $says }}"></span></template>
    </summary>
    {{ $slot }}
</details>
