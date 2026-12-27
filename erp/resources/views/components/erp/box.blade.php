{{--
    A number typed in place, saved when the box is left (save() of the page). x-bind:value gives the box a number
    that changed on the server, and only then, so what is being typed in another box is never touched.
--}}
@props(['box', 'label', 'value', 'of' => null, 'sign' => null, 'wrong' => []])
@php($key = $of === null ? $box : "{$box}-{$of}")
<div class="erp-typed">
    <label>{{ $label }}
        <span class="erp-typed__box" style="--sign: {{ mb_strlen((string) $sign) }}ch">@if ($sign)<i aria-hidden="true">{{ $sign }}</i>@endif
            <input type="text" inputmode="decimal" autocomplete="off" @class(['am-field', 'is-wrong' => isset($wrong[$key])]) value="{{ $value }}" x-bind:value="@js($value)"
                wire:change="save('{{ $box }}', $event.target.value{{ $of === null ? '' : ", {$of}" }})" @isset($wrong[$key]) aria-invalid="true" aria-describedby="{{ $key }}-wrong" @endisset>
            {{ $slot }}
        </span>
    </label>
    @isset($wrong[$key])<p class="erp-wrong" role="alert" id="{{ $key }}-wrong">{{ $wrong[$key] }}</p>@endisset
</div>
