{{-- What a good costs in one size, saved when the box is left. x-bind:value: as in x-erp.box. Enter goes to the same size of the next good. --}}
@props(['id', 'label', 'of', 'value', 'sign', 'saves', 'wrong' => [], 'placeholder' => null])
<label class="erp-cost__box">
    @if ($label !== '')<span dir="auto">{{ $label }}</span>@endif
    <span class="erp-typed__box" style="--sign: {{ mb_strlen($sign) }}ch"><i aria-hidden="true">{{ $sign }}</i>
        <input type="text" inputmode="decimal" enterkeyhint="next" autocomplete="off" @class(['am-field', 'is-wrong' => isset($wrong[$id])]) aria-label="{{ trim("Cost of {$of} {$label}") }}" data-size="{{ $label }}"
            value="{{ $value }}" x-bind:value="@js($value)" @if ($placeholder) placeholder="{{ $placeholder }}" @endif
            wire:change="{{ $saves }}, $event.target.value)" x-on:keydown.enter.prevent="next($el)" @isset($wrong[$id]) aria-invalid="true" @endisset></span>
    @isset($wrong[$id])<small class="erp-wrong" role="alert">{{ $wrong[$id] }}</small>@endisset
</label>
