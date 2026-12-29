<flux:modal name="panels.accounting.inventory-receipt.view.modal" class="md:w-1/2" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.inventory_receipt_items') }}</flux:heading>
            <flux:text class="mt-2">{{ __('app.inventory_receipt_items_description') }}</flux:text>
        </div>

        @if(isset($receipt))
            <div class="grid grid-cols-2 gap-4 bg-zinc-50 dark:bg-zinc-800 p-4 rounded-lg border border-zinc-200 dark:border-zinc-700">
                <div class="flex flex-col">
                    <span class="text-xs text-zinc-500">{{ __('app.number') }}</span>
                    <span class="font-medium">{{ $receipt->Number }}</span>
                </div>
                <div class="flex flex-col text-left">
                    <span class="text-xs text-zinc-500">{{ __('app.date') }}</span>
                    <span class="font-medium text-left" dir="ltr">{{ \Morilog\Jalali\Jalalian::fromDateTime($receipt->Date)->format('Y/m/d') }}</span>
                </div>
                <div class="flex flex-col col-span-2">
                    <span class="text-xs text-zinc-500">{{ __('app.customer') }}</span>
                    <span class="font-medium">{{ $receipt->dl->Title ?? $receipt->DelivererDLRef ?? '-' }}</span>
                </div>
                <div class="flex flex-col">
                    <span class="text-xs text-zinc-500">{{ __('app.price_without_vat') }}</span>
                    <span class="font-medium tabular-nums">{{ number_format($receipt->sepidarTotalPrice()) }} {{ __('app.rial') }}</span>
                </div>
                <div class="flex flex-col text-left">
                    <span class="text-xs text-zinc-500">{{ __('app.vat_amount') }}</span>
                    <span class="font-medium tabular-nums">{{ number_format($receipt->crmTotalTax()) }} {{ __('app.rial') }}</span>
                </div>
                <div class="flex flex-col col-span-2">
                    <span class="text-xs text-zinc-500">{{ __('app.price_with_vat') }}</span>
                    <span class="font-medium tabular-nums">{{ number_format($receipt->crmTotalPrice()) }} {{ __('app.rial') }}</span>
                </div>
            </div>
        @endif

        <flux:table>
            <flux:table.columns class="bg-white dark:bg-zinc-900">
                <flux:table.column>{{ __('app.name') }}</flux:table.column>
                <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                <flux:table.column>{{ __('app.fee') }} ({{ __('app.rial') }})</flux:table.column>
                @can('accounting_profit_index')
                    <flux:table.column>{{ __('app.fee') }} ({{ __('app.usdt') }})</flux:table.column>
                @endcan
                <flux:table.column>{{ __('app.price') }} ({{ __('app.rial') }})</flux:table.column>
                @can('accounting_profit_index')
                    <flux:table.column>{{ __('app.price') }} ({{ __('app.usdt') }})</flux:table.column>
                @endcan
            </flux:table.columns>
            @if(isset($receipt))
                <flux:table.rows>
                    @foreach($receipt->items as $item)
                        @php
                            $usdtRow = $lineUsdtByItemId[(int) $item->InventoryReceiptItemID] ?? null;
                            // ItemUsdtPrice.price_usdt is unit Fee in USDT (Fee_rial / rate_irr).
                            $feeUsdt = $usdtRow['price_usdt'] ?? null;
                            $rateIrr = (float) ($usdtRow['rate_irr'] ?? 0);

                            $crmFee = $item->crmFee();
                            $crmPrice = $item->crmPrice();

                            if ($feeUsdt === null) {
                                $rateIrr = (float) (\App\Models\CurrencyRate::getRate($receipt->Date) ?? 0);
                                $feeUsdt = $rateIrr > 0 ? ($crmFee / $rateIrr) : null;
                            }

                            $priceUsdt = $feeUsdt !== null
                                ? $feeUsdt * (float) $item->Quantity
                                : ($rateIrr > 0 ? ($crmPrice / $rateIrr) : null);
                        @endphp
                        <flux:table.row>
                            <flux:table.cell>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span>{{ $item->item->Title }}</span>
                                    <x-item.vat-badge :item="$item->item" />
                                </div>
                            </flux:table.cell>

                            <flux:table.cell>
                                {{ number_format($item->Quantity) }}
                            </flux:table.cell>

                            <flux:table.cell>
                                <x-item.price-breakdown
                                    :base="$item->Fee"
                                    :tax="$item->crmFeeTax()"
                                    :total="$crmFee"
                                />
                            </flux:table.cell>

                            @can('accounting_profit_index')
                                <flux:table.cell>
                                    {{ $feeUsdt !== null ? number_format($feeUsdt, 2) : '-' }}
                                </flux:table.cell>
                            @endcan

                            <flux:table.cell>
                                <x-item.price-breakdown
                                    :base="$item->Price"
                                    :tax="$item->crmPriceTax()"
                                    :total="$crmPrice"
                                />
                            </flux:table.cell>

                            @can('accounting_profit_index')
                                <flux:table.cell>
                                    {{ $priceUsdt !== null ? number_format($priceUsdt, 2) : '-' }}
                                </flux:table.cell>
                            @endcan
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            @endif
        </flux:table>
    </div>
</flux:modal>
