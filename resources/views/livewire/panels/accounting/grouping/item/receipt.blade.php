<flux:modal name="panels.accounting.grouping.item.receipt.modal" class="md:w-1/3" flyout position="right">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ __('app.receipts') }}</flux:heading>
            <flux:text class="mt-2">{{ __('app.receipts_description') }}</flux:text>
        </div>
        <flux:table>
            <flux:table.columns class="bg-white dark:bg-zinc-900">
                <flux:table.column></flux:table.column>
                <flux:table.column>{{ __('app.customer') }}</flux:table.column>
                <flux:table.column>{{ __('app.fee') }} ({{ __('app.rial') }})</flux:table.column>
                <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                <flux:table.column>{{ __('app.price') }} ({{ __('app.rial') }})</flux:table.column>
                <flux:table.column>{{ __('app.date') }}</flux:table.column>
            </flux:table.columns>
            <flux:table.rows>
                @foreach($this->buys as $buy)
                    <flux:table.row>
                        <flux:table.cell>
                            <flux:button size="xs" variant="primary" color="sky" wire:click="$dispatch('panels.accounting.inventory-receipt.view.assign-data', { id: '{{ $buy->receipt?->InventoryReceiptID ?? 0 }}' })">{{ __('app.view') }}</flux:button>
                        </flux:table.cell>
                        <flux:table.cell>
                            {{ $buy->receipt->dl->Title ?? $buy->receipt->DelivererDLRef ?? "" }}
                        </flux:table.cell>
                        <flux:table.cell>
                            <x-item.price-breakdown
                                :base="$buy->Fee"
                                :tax="$buy->crmFeeTax()"
                                :total="$buy->crmFee()"
                            />
                        </flux:table.cell>
                        <flux:table.cell>
                            {{ number_format($buy->Quantity) }}
                        </flux:table.cell>

                        <flux:table.cell>
                            <x-item.price-breakdown
                                :base="$buy->Price"
                                :tax="$buy->crmPriceTax()"
                                :total="$buy->crmPrice()"
                            />
                        </flux:table.cell>

                        <flux:table.cell>
                            @if($buy->receipt)
                                {{ \Morilog\Jalali\Jalalian::fromDateTime($buy->receipt->Date) }}
                            @else
                                -
                            @endif
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </div>
</flux:modal>
