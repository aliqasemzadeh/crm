@props(['item' => null, 'itemId' => null])

@php
    $taxable = $item
        ? \App\Support\ItemVat::isPurchaseTaxable($item)
        : \App\Support\ItemVat::isPurchaseTaxableById($itemId !== null ? (int) $itemId : null);
@endphp

@if ($taxable)
    <flux:tooltip content="{{ __('app.item_vat_warning', ['percent' => rtrim(rtrim(number_format(\App\Support\ItemVat::percent(), 2), '0'), '.')]) }}">
        <flux:badge color="amber" size="sm" {{ $attributes }}>{{ __('app.item_vat_badge') }}</flux:badge>
    </flux:tooltip>
@endif
