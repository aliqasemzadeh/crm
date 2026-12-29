@props([
    'base' => 0,
    'tax' => 0,
    'total' => null,
    'primary' => 'total',
    'decimals' => 0,
])

@php
    $base = (float) $base;
    $tax = (float) $tax;
    $total = $total === null ? $base + $tax : (float) $total;
    $primaryAmount = $primary === 'base' ? $base : $total;
@endphp

<div {{ $attributes->class('space-y-0.5') }}>
    <div class="tabular-nums">{{ number_format($primaryAmount, (int) $decimals) }}</div>
    @if ($tax > 0)
        <div class="space-y-0.5 text-xs font-normal text-zinc-500 dark:text-zinc-400">
            @if ($primary !== 'base')
                <div>{{ __('app.price_without_vat') }}: {{ number_format($base, (int) $decimals) }}</div>
            @endif
            <div>{{ __('app.vat_amount') }}: {{ number_format($tax, (int) $decimals) }}</div>
            @if ($primary === 'base')
                <div>{{ __('app.price_with_vat') }}: {{ number_format($total, (int) $decimals) }}</div>
            @endif
        </div>
    @endif
</div>
