<div>
    <flux:table>
        <flux:table.columns sticky class="bg-white dark:bg-zinc-900">
            <flux:table.column class="w-1 whitespace-nowrap"></flux:table.column>
            <flux:table.column colspan="4" class="bg-white dark:bg-zinc-900">
                <div class="flex flex-col gap-1 pe-2 items-end">
                    <flux:input
                        size="sm"
                        placeholder="{{ __('app.search_placeholder') }}"
                        wire:model.live="search"
                    />
                </div>
            </flux:table.column>
        </flux:table.columns>
        <flux:table.columns>
            <flux:table.column>{{ __('app.action') }}</flux:table.column>
            <flux:table.column>{{ __('app.name') }}</flux:table.column>
            <flux:table.column>{{ __('app.balance') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach($this->items as $item)
                <flux:table.row>
                    <flux:table.cell>
                        <flux:tooltip content="{{ __('app.invoices') }}">
                            <flux:button size="xs" variant="primary" color="sky" icon="file-text" icon:variant="outline" wire:click="$dispatch('panels.accounting.grouping.item.invoice.assign-data', { id: '{{ $item->ItemID }}' })" />
                        </flux:tooltip>
                        <flux:tooltip content="{{ __('app.receipts') }}">
                            <flux:button size="xs" variant="primary" color="green" icon="clipboard-list" icon:variant="outline" wire:click="$dispatch('panels.accounting.grouping.item.receipt.assign-data', { id: '{{ $item->ItemID }}' })" />
                        </flux:tooltip>
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $item->Title }}
                    </flux:table.cell>
                    <flux:table.cell>
                        @if($lastStockSummary = \App\Models\Sepidar\INV\ItemStockSummary::where('ItemRef', $item->ItemID)->where('FiscalYearRef', config('sepidar.FiscalYearRef'))->first())
                            {{ number_format($lastStockSummary->Quantity) }}
                        @else
                            0
                        @endif
                    </flux:table.cell>

                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
