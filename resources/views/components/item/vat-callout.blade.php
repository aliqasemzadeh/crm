@props(['item' => null, 'itemId' => null])

@php
    $taxable = $item
        ? \App\Support\ItemVat::isPurchaseTaxable($item)
        : \App\Support\ItemVat::isPurchaseTaxableById($itemId !== null ? (int) $itemId : null);
@endphp

@if ($taxable)
    <flux:callout variant="warning" icon="triangle-alert" {{ $attributes }}>
        <flux:callout.heading>{{ __('app.item_vat_badge') }}</flux:callout.heading>
        <flux:callout.text>
            {{ __('app.item_vat_warning', ['percent' => rtrim(rtrim(number_format(\App\Support\ItemVat::percent(), 2), '0'), '.')]) }}
        </flux:callout.text>
    </flux:callout>
@endif
