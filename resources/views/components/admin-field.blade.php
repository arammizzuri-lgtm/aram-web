{{-- Filament's own field. A label that ends in its language, "Name (Kurdish)", gets the language set
     apart, and the field says which it is, so a form can show one at a time (shell/languages). --}}
@props([
    'field' => null,
    'inlineLabelVerticalAlignment' => \Filament\Support\Enums\VerticalAlignment::Start,
    'labelPrefix' => null,
    'labelSuffix' => null,
    'labelTag' => 'label',
])
@php
    $label = $field?->getLabel();
    if (is_string($label) && preg_match('/^(.+) \((English|Kurdish|Arabic)\)$/', $label, $in)) {
        $label = new \Illuminate\Support\HtmlString(e($in[1]).' <span class="am-lang">'.$in[2].'</span>');
        // one with something wrong in it shows whatever the switch says
        if (! $errors->has($field->getStatePath())) {
            $attributes = $attributes->merge(['data-l' => ['English' => 'en', 'Kurdish' => 'ku', 'Arabic' => 'ar'][$in[2]]]);
        }
    }
@endphp
<x-filament-forms::field-wrapper
    :attributes="$attributes"
    :field="$field"
    :label="$label"
    :inline-label-vertical-alignment="$inlineLabelVerticalAlignment"
    :label-prefix="$labelPrefix"
    :label-suffix="$labelSuffix"
    :label-tag="$labelTag"
>{{ $slot }}</x-filament-forms::field-wrapper>
