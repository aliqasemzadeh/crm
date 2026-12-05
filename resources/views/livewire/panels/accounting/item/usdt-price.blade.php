@php
    $formatUsdt = static fn ($value) => $value !== null ? number_format((float) $value, 2) : '—';
    $formatDate = static function ($date) {
        if (! $date) {
            return '—';
        }

        return \Morilog\Jalali\Jalalian::fromDateTime($date)->format('Y/m/d');
    };
@endphp

<flux:modal name="panels.accounting.item.usdt-price.modal" class="md:w-2/3 xl:w-1/2" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.item_usdt_info') }}</flux:heading>
            <flux:text class="mt-2">
                {{ $item?->Title ?? '' }}
                @if ($item?->Code)
                    <span class="text-zinc-500">({{ $item->Code }})</span>
                @endif
            </flux:text>
        </div>

        @if ($item)
            <div class="flex justify-end">
                <flux:button
                    size="sm"
                    variant="primary"
                    color="emerald"
                    icon="refresh-cw"
                    icon:variant="outline"
                    wire:click="rebuildStats"
                    wire:loading.attr="disabled"
                    class="w-full"
                >
                    {{ __('app.rebuild_item_usdt_stats') }}
                </flux:button>
            </div>

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('app.purchase_usdt_stats') }}</flux:heading>
                <div class="grid grid-cols-2 gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                    <div>
                        <flux:text size="sm">{{ __('app.avg') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->purchase_avg_usdt) }} {{ __('app.usdt') }}</flux:heading>
                    </div>
                    <div>
                        <flux:text size="sm">{{ __('app.min') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->purchase_min_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->purchase_min_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text size="sm">{{ __('app.max') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->purchase_max_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->purchase_max_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text size="sm">{{ __('app.first') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->purchase_first_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->purchase_first_date) }}</flux:text>
                    </div>
                    <div class="col-span-2">
                        <flux:text size="sm">{{ __('app.last') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->purchase_last_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->purchase_last_date) }}</flux:text>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('app.sale_usdt_stats') }}</flux:heading>
                <div class="grid grid-cols-2 gap-3 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                    <div>
                        <flux:text size="sm">{{ __('app.avg') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->sale_avg_usdt) }} {{ __('app.usdt') }}</flux:heading>
                    </div>
                    <div>
                        <flux:text size="sm">{{ __('app.min') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->sale_min_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->sale_min_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text size="sm">{{ __('app.max') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->sale_max_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->sale_max_date) }}</flux:text>
                    </div>
                    <div>
                        <flux:text size="sm">{{ __('app.first') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->sale_first_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->sale_first_date) }}</flux:text>
                    </div>
                    <div class="col-span-2">
                        <flux:text size="sm">{{ __('app.last') }}</flux:text>
                        <flux:heading size="sm">{{ $formatUsdt($stat?->sale_last_usdt) }} {{ __('app.usdt') }}</flux:heading>
                        <flux:text size="sm" class="text-zinc-500">{{ $formatDate($stat?->sale_last_date) }}</flux:text>
                    </div>
                </div>
            </div>

            <div class="space-y-4">
                <flux:heading size="sm">{{ __('app.recent_item_usdt_prices') }}</flux:heading>
                @if ($this->recentPrices->isEmpty())
                    <flux:text>{{ __('app.item_usdt_prices_empty') }}</flux:text>
                @else
                    <flux:table>
                        <flux:table.columns class="bg-white dark:bg-zinc-900">
                            <flux:table.column>{{ __('app.type') }}</flux:table.column>
                            <flux:table.column>{{ __('app.fee') }} ({{ __('app.rial') }})</flux:table.column>
                            <flux:table.column>{{ __('app.fee') }} ({{ __('app.usdt') }})</flux:table.column>
                            <flux:table.column>{{ __('app.usdt_rate') }}</flux:table.column>
                            <flux:table.column>{{ __('app.date') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @foreach ($this->recentPrices as $price)
                                <flux:table.row :key="$price->id">
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ $price->item_type === \App\Models\Sepidar\Local\ItemUsdtPrice::TYPE_INVOICE_ITEM
                                            ? __('app.sale')
                                            : __('app.purchase') }}
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ $price->fee_irr !== null ? number_format((float) $price->fee_irr) : '—' }}
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ number_format((float) $price->price_usdt, 2) }}
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ number_format((int) $price->rate_irr) }}
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ $formatDate($price->rate_date) }}
                                    </flux:table.cell>
                                </flux:table.row>
                            @endforeach
                        </flux:table.rows>
                    </flux:table>
                @endif
            </div>
        @endif
    </div>
</flux:modal>
