@php
    $profit = 0;
    $profitUsdt = 0;
    $totalSellUsdt = 0;
@endphp
<div>
<flux:modal name="panels.accounting.invoice.view.modal" class="md:w-2/3 xl:w-3/4" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.invoice_items') }}</flux:heading>
            <flux:text class="mt-2">{{ __('app.invoice_items_description') }}</flux:text>
        </div>

        @if(isset($invoice))
            @php
                $partyName = trim((string) ($invoice->CustomerRealName ?? ''));
                if ($partyName === '') {
                    $partyName = $invoice->customer
                        ? trim(implode(' ', array_filter([
                            trim((string) ($invoice->customer->Name ?? '')),
                            trim((string) ($invoice->customer->LastName ?? '')),
                        ], static fn (string $part): bool => $part !== '')))
                        : '-';
                }
                if ($partyName === '') {
                    $partyName = '-';
                }
            @endphp
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4 bg-zinc-50 dark:bg-zinc-800 p-4 rounded-lg border border-zinc-200 dark:border-zinc-700">
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.number') }}</flux:text>
                    <flux:heading size="sm">{{ $invoice->Number }}</flux:heading>
                </div>
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.date') }}</flux:text>
                    <flux:heading size="sm">
                        {{ $invoice->Date ? \Morilog\Jalali\Jalalian::fromDateTime($invoice->Date)->format('Y/m/d') : '-' }}
                    </flux:heading>
                </div>
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.customer') }}</flux:text>
                    <flux:heading size="sm">{{ $partyName }}</flux:heading>
                </div>
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.category') }}</flux:text>
                    <flux:heading size="sm">
                        {{ (int) $invoice->SaleTypeRef === 1 ? __('app.official') : __('app.unofficial') }}
                    </flux:heading>
                </div>
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.creator') }}</flux:text>
                    <flux:heading size="sm">{{ $invoice->creator?->Name ?? '-' }}</flux:heading>
                </div>
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.last_modifier') }}</flux:text>
                    <flux:heading size="sm">{{ $invoice->modifier?->Name ?? '-' }}</flux:heading>
                </div>
                <div class="flex flex-col">
                    <flux:text size="sm">{{ __('app.last_modification_date') }}</flux:text>
                    <flux:heading size="sm">
                        {{ $invoice->LastModificationDate ? \Morilog\Jalali\Jalalian::fromDateTime($invoice->LastModificationDate)->format('Y/m/d H:i') : '-' }}
                    </flux:heading>
                </div>
            </div>
        @endif

        <div class="flex justify-end">
            <flux:button size="sm" variant="primary" color="sky"
                         x-on:click.prevent="if (confirm('{{ __('app.send_invoice_to_customer_confirm') }}')) { $wire.sendToCustomer() }">
                {{ __('app.send_invoice_to_customer') }}
            </flux:button>
        </div>

        <div class="overflow-x-auto">
            <flux:table>
                <flux:table.columns class="bg-white dark:bg-zinc-900">
                    <flux:table.column>{{ __('app.name') }}</flux:table.column>
                    <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                    <flux:table.column>{{ __('app.fee') }} ({{ __('app.rial') }})</flux:table.column>
                    <flux:table.column>{{ __('app.discount') }} ({{ __('app.rial') }})</flux:table.column>
                    <flux:table.column>{{ __('app.tax') }} ({{ __('app.rial') }})</flux:table.column>
                    <flux:table.column>{{ __('app.line_total') }} ({{ __('app.rial') }})</flux:table.column>
                    <flux:table.column>{{ __('app.last_buy_fee') }} ({{ __('app.rial') }})</flux:table.column>
                    <flux:table.column>{{ __('app.last_buy_price') }} ({{ __('app.rial') }})</flux:table.column>
                    @can('accounting_profit_index')
                        <flux:table.column>{{ __('app.buy_price_usdt') }}</flux:table.column>
                        <flux:table.column>{{ __('app.sell_price_usdt') }}</flux:table.column>
                        <flux:table.column>{{ __('app.profit') }} ({{ __('app.rial') }})</flux:table.column>
                        <flux:table.column>{{ __('app.profit_usdt') }}</flux:table.column>
                    @endcan
                </flux:table.columns>
                @if(isset($invoice))
                    <flux:table.rows>
                        @foreach($invoice->items as $item)
                            @php
                                $profitRow = $profitsByItemId[(int) $item->InvoiceItemID] ?? null;
                                $stat = $statsByItemRef[(int) $item->ItemRef] ?? null;

                                $buyFeeIrr = $profitRow['buy_fee_irr'] ?? null;
                                $buyPriceIrr = $profitRow['buy_price_irr'] ?? null;
                                $sellPriceIrr = $profitRow['sell_price_irr'] ?? (float) $item->NetPrice;
                                $itemProfit = $profitRow['profit_irr'] ?? null;
                                $buyPriceUsdt = $profitRow['buy_price_usdt'] ?? null;
                                $sellPriceUsdt = $profitRow['sell_price_usdt'] ?? null;
                                $itemProfitUsdt = $profitRow['profit_usdt'] ?? null;

                                if ($buyPriceUsdt === null && $stat && ($stat['purchase_last_usdt'] ?? null) !== null) {
                                    $buyPriceUsdt = (float) $stat['purchase_last_usdt'] * (float) $item->Quantity;
                                }

                                if ($itemProfit === null && $buyPriceIrr !== null) {
                                    $itemProfit = $sellPriceIrr - $buyPriceIrr;
                                }

                                if ($itemProfitUsdt === null && $buyPriceUsdt !== null && $sellPriceUsdt !== null) {
                                    $itemProfitUsdt = $sellPriceUsdt - $buyPriceUsdt;
                                }

                                $profit += (float) ($itemProfit ?? 0);
                                $profitUsdt += (float) ($itemProfitUsdt ?? 0);
                                $totalSellUsdt += (float) ($sellPriceUsdt ?? 0);
                            @endphp
                            <flux:table.row>
                                <flux:table.cell>
                                    <div class="inline-flex items-center gap-1">
                                        <flux:tooltip content="{{ __('app.invoices') }}">
                                            <flux:button
                                                size="xs"
                                                variant="primary"
                                                color="sky"
                                                icon="file-text"
                                                icon:variant="outline"
                                                wire:click="$dispatch('panels.accounting.grouping.item.invoice.assign-data', { id: '{{ $item->ItemRef }}' })"
                                            />
                                        </flux:tooltip>
                                        <flux:tooltip content="{{ __('app.receipts') }}">
                                            <flux:button
                                                size="xs"
                                                variant="primary"
                                                color="green"
                                                icon="clipboard-list"
                                                icon:variant="outline"
                                                wire:click="$dispatch('panels.accounting.grouping.item.receipt.assign-data', { id: '{{ $item->ItemRef }}' })"
                                            />
                                        </flux:tooltip>
                                    </div>
                                    <span class="inline-flex flex-wrap items-center gap-2">
                                        <span>{{ $item->item->Title }}</span>
                                        <x-item.vat-badge :item="$item->item" />
                                    </span>
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ number_format($item->Quantity) }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ number_format($item->Fee) }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ number_format($item->Discount) }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ number_format($item->Tax) }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ number_format($item->NetPrice) }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ $buyFeeIrr !== null ? number_format($buyFeeIrr) : '-' }}
                                </flux:table.cell>

                                <flux:table.cell>
                                    {{ $buyPriceIrr !== null ? number_format($buyPriceIrr) : '-' }}
                                </flux:table.cell>

                                @can('accounting_profit_index')
                                    <flux:table.cell>
                                        {{ $buyPriceUsdt !== null ? number_format($buyPriceUsdt, 2) : '-' }}
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        {{ $sellPriceUsdt !== null ? number_format($sellPriceUsdt, 2) : '-' }}
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        {{ $itemProfit !== null ? number_format($itemProfit) : '-' }}
                                    </flux:table.cell>
                                    <flux:table.cell>
                                        {{ $itemProfitUsdt !== null ? number_format($itemProfitUsdt, 2) : '-' }}
                                    </flux:table.cell>
                                @endcan
                            </flux:table.row>
                        @endforeach
                    </flux:table.rows>
                @endif
            </flux:table>
        </div>

        @if(isset($invoice))
            <div class="ms-auto w-full max-w-sm space-y-2 rounded-lg border border-zinc-200 bg-zinc-50 p-4 dark:border-zinc-700 dark:bg-zinc-800/50">
                <div class="flex items-center justify-between text-sm">
                    <span class="text-zinc-500">{{ __('app.price') }} ({{ __('app.rial') }})</span>
                    <span class="font-medium tabular-nums">{{ number_format($invoice->Price) }}</span>
                </div>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-zinc-500">{{ __('app.discount') }} ({{ __('app.rial') }})</span>
                    <span class="font-medium tabular-nums">{{ number_format($invoice->Discount) }}</span>
                </div>
                <div class="flex items-center justify-between text-sm">
                    <span class="text-zinc-500">{{ __('app.tax') }} ({{ __('app.rial') }})</span>
                    <span class="font-medium tabular-nums">{{ number_format($invoice->Tax) }}</span>
                </div>
                <flux:separator variant="subtle" />
                <div class="flex items-center justify-between">
                    <flux:heading size="sm">{{ __('app.net_amount') }} ({{ __('app.rial') }})</flux:heading>
                    <flux:heading size="lg" class="tabular-nums">{{ number_format($invoice->NetPrice) }}</flux:heading>
                </div>
            </div>
        @endif

        @can('accounting_profit_index')
            <div class="flex flex-col gap-2">
                <flux:heading size="lg">{{ __('app.total_profit_usdt') }}: {{ number_format($profitUsdt, 2) }} {{ __('app.usdt') }}</flux:heading>
                <flux:heading size="lg">{{ __('app.total_sell_usdt') }}: {{ number_format($totalSellUsdt, 2) }} {{ __('app.usdt') }}</flux:heading>
                <flux:heading size="lg">{{ __('app.total_profit') }}: {{ number_format($profit ?? 0) }} {{ __('app.rial') }}</flux:heading>
            </div>
        @endcan
    </div>
</flux:modal>

<livewire:panels.accounting.grouping.item.invoice />
<livewire:panels.accounting.grouping.item.receipt />
<livewire:panels.accounting.inventory-receipt.view />
</div>
