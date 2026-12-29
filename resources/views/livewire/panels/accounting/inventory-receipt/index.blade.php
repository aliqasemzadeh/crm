<x-slot name="title">
    {{ __('app.inventory_receipts') }}
</x-slot>

<div>
    <div class="relative mb-6 w-full">
        <div class="flex items-center justify-between">
            <div>
                <flux:heading size="xl" level="1">{{ __('app.inventory_receipts') }}</flux:heading>
                <flux:subheading size="lg" class="mb-6">{{ __('app.inventory_receipts_description') }}</flux:subheading>
            </div>
        </div>

        <flux:separator variant="subtle" />
    </div>

    <div class="space-y-6 mb-10">
        @php
            $monthly = $this->receiptStats['monthly'];
            $maxAmount = max($monthly);
        @endphp
        <div class="grid grid-cols-1 md:grid-cols-3 lg:grid-cols-4 gap-4">
            @foreach($monthly as $monthNumber => $amount)
                @php
                    $colorClass = '';
                    if ($amount > 0 && $amount == $maxAmount) {
                        $colorClass = 'border-green-500 bg-green-50/50 dark:bg-green-900/20';
                    }
                @endphp
                <flux:card class="flex flex-col items-center justify-center p-6 border-t-4 {{ $colorClass }}">
                    <flux:heading size="lg" class="mb-2">
                        {{ __('app.jalali_months.' . $monthNumber) }}
                    </flux:heading>
                    <flux:text size="xl" class="font-bold text-zinc-800 dark:text-zinc-100">
                        {{ number_format($amount) }} <span class="text-sm font-normal text-zinc-500">{{ __('app.rial') ?? 'ریال' }}</span>
                    </flux:text>
                </flux:card>
            @endforeach
        </div>

        <flux:card class="bg-zinc-50 dark:bg-zinc-900 border-t-4 border-zinc-500">
            <div class="flex justify-between items-center">
                <flux:heading size="lg">{{ __('app.total_annual_inventory_receipts') }}</flux:heading>
                <flux:text size="2xl" class="font-black text-zinc-900 dark:text-white">
                    {{ number_format($this->receiptStats['total']) }} <span class="text-lg font-bold">{{ __('app.rial') ?? 'ریال' }}</span>
                </flux:text>
            </div>
        </flux:card>
    </div>

    <livewire:panels.accounting.inventory-receipt.view />

    <flux:table :paginate="$this->receipts">
        <flux:table.columns>
            <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
            <flux:table.column>{{ __('app.number') }}</flux:table.column>
            <flux:table.column>{{ __('app.name') }}</flux:table.column>
            <flux:table.column>{{ __('app.price') }} ({{ __('app.rial') }})</flux:table.column>
            @can('accounting_profit_index')
                <flux:table.column>{{ __('app.price') }} (تتر)</flux:table.column>
                <flux:table.column>{{ __('app.usdt_rate') }}</flux:table.column>
            @endcan
            <flux:table.column sortable :sorted="$sortBy === 'Date'" :direction="$sortDirection" wire:click="sort('Date')">{{ __('app.date') }}</flux:table.column>
        </flux:table.columns>

        @foreach ($this->receipts as $receipt)
            <flux:table.row :key="$receipt->InventoryReceiptID">
                <flux:table.cell class="w-1 whitespace-nowrap">
                    <div class="flex items-center gap-2">
                        @can('accounting_profit_index')
                            @unless ($receipt->documentUsdtPrice)
                                <flux:tooltip content="{{ __('app.update_usdt_price') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="emerald"
                                        icon="refresh-cw"
                                        icon:variant="outline"
                                        wire:click="syncUsdtPrice({{ $receipt->InventoryReceiptID }})"
                                        wire:loading.attr="disabled"
                                        wire:target="syncUsdtPrice({{ $receipt->InventoryReceiptID }})"
                                    />
                                </flux:tooltip>
                            @endunless
                        @endcan
                        <flux:tooltip content="{{ __('app.view') }}">
                            <flux:button
                                size="xs"
                                variant="primary"
                                color="sky"
                                icon="eye"
                                icon:variant="outline"
                                wire:click="$dispatch('panels.accounting.inventory-receipt.view.assign-data', { id: '{{ $receipt->InventoryReceiptID }}' })"
                            />
                        </flux:tooltip>
                    </div>
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    {{ $receipt->Number }}
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    {{ $receipt->dl->Title ?? $receipt->DelivererDLRef }}
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">
                    <x-item.price-breakdown
                        :base="$receipt->sepidarTotalPrice()"
                        :tax="$receipt->crmTotalTax()"
                        :total="$receipt->crmTotalPrice()"
                    />
                </flux:table.cell>
                @can('accounting_profit_index')
                    <flux:table.cell class="whitespace-nowrap">
                        @if ($receipt->documentUsdtPrice)
                            {{ number_format((float) $receipt->documentUsdtPrice->price_usdt, 2) }}
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">
                        @if ($receipt->documentUsdtPrice)
                            {{ number_format($receipt->documentUsdtPrice->rate_irr) }}
                        @endif
                    </flux:table.cell>
                @endcan
                <flux:table.cell class="whitespace-nowrap">
                    {{ $receipt->Date ? \Morilog\Jalali\Jalalian::fromDateTime($receipt->Date)->format('%Y-%m-%d') : '-' }}
                </flux:table.cell>
            </flux:table.row>
        @endforeach
    </flux:table>
</div>
