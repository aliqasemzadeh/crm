@props([
    'amount' => 0,
    'item' => null,
    'itemId' => null,
    'receiptItem' => null,
    'primary' => 'total',
    'decimals' => 0,
])

@php
    $vatContext = $receiptItem ?? $item ?? ($itemId !== null ? (int) $itemId : null);
    $breakdown = \App\Support\ItemVat::breakdown($amount, $vatContext);
@endphp

<x-item.price-breakdown
    :base="$breakdown['base']"
    :tax="$breakdown['tax']"
    :total="$breakdown['total']"
    :primary="$primary"
    :decimals="$decimals"
    {{ $attributes }}
/>
