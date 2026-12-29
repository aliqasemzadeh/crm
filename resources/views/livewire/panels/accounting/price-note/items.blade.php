<div>
    <flux:table>
        <flux:table.columns sticky class="bg-white dark:bg-zinc-900">
            <flux:table.column colspan="8" class="bg-white dark:bg-zinc-900">
                    <flux:input
                        size="sm"
                        class="m-3"
                        placeholder="{{ __('app.search_placeholder') }}"
                        wire:model.live="search"
                    />
            </flux:table.column>
        </flux:table.columns>
        <flux:table.columns sticky>
            <flux:table.column>{{ __('app.image') }}</flux:table.column>
            <flux:table.column>{{ __('app.action') }}</flux:table.column>
            <flux:table.column>{{ __('app.name') }}</flux:table.column>
            <flux:table.column>{{ __('app.balance') }}</flux:table.column>
            <flux:table.column>{{ __('app.last_purchase_price') }} ({{ __('app.rial') }})</flux:table.column>
            <flux:table.column>{{ __('app.last_sale_price') }} ({{ __('app.rial') }})</flux:table.column>
            <flux:table.column>{{ __('app.fee') }}</flux:table.column>
        </flux:table.columns>
        <flux:table.rows>
            @foreach($this->items as $item)
                @if($lastStockSummary = \App\Models\Sepidar\INV\ItemStockSummary::where('ItemRef', $item->ItemID)->where('FiscalYearRef', config('sepidar.FiscalYearRef'))->first())

                        <flux:table.row class="odd:bg-zinc-50 even:bg-white dark:odd:bg-zinc-800/50 dark:even:bg-zinc-900 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                            <flux:table.cell>
                                <livewire:panels.accounting.price-note.item-image :itemId="$item->ItemID" :key="'item-image-'.$item->ItemID" />
                            </flux:table.cell>
                            <flux:table.cell>
                                @if($item->IranCode)
                                    <flux:tooltip content="{{ __('app.website') }}">
                                        <flux:button size="xs" target="_blank" href="https://setaregan.co/Product/{{ $item->IranCode }}" variant="primary" color="rose" icon="external-link" icon:variant="outline" />
                                    </flux:tooltip>
                                    <flux:tooltip content="{{ __('app.website_edit') }}">
                                        <flux:button size="xs" variant="primary" color="fuchsia" icon="globe" icon:variant="outline" wire:click="$dispatch('panels.accounting.price-note.edit-site.assign-data', { id: '{{ $item->ItemID }}' })" />
                                    </flux:tooltip>
                                @else
                                    <flux:tooltip content="{{ __('app.irancode_not_set') }}">
                                        <flux:button size="xs" variant="primary" color="fuchsia" icon="globe" icon:variant="outline" wire:click="$dispatch('panels.accounting.price-note.edit-site.assign-data', { id: '{{ $item->ItemID }}' })" />
                                    </flux:tooltip>
                                @endif
                                    @can('accounting_price_note_fetchers')
                                    <x-ui.action-fetchers wire:click="$dispatch('panels.accounting.price-note.fetchers.assign-data', { id: '{{ $item->ItemID }}' })" />
                                    @endcan
                                        <flux:tooltip content="{{ __('app.invoices') }}">
                                            <flux:button size="xs" variant="primary" color="sky" icon="file-text" icon:variant="outline" wire:click="$dispatch('panels.accounting.grouping.item.invoice.assign-data', { id: '{{ $item->ItemID }}' })" />
                                        </flux:tooltip>
                                <flux:tooltip content="{{ __('app.receipts') }}">
                                    <flux:button size="xs" variant="primary" color="green" icon="clipboard-list" icon:variant="outline" wire:click="$dispatch('panels.accounting.grouping.item.receipt.assign-data', { id: '{{ $item->ItemID }}' })" />
                                </flux:tooltip>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span>{{ $item->Title }}</span>
                                    <x-item.vat-badge :item="$item" />
                                </div>
                                @can('accounting_price_note_fetchers')
                                <livewire:panels.accounting.price-note.fetcher-card :itemId="$item->ItemID" :key="'item-fetchers-'.$item->ItemID" />
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('accounting_price_note_stock_summary')
                                {{ number_format($lastStockSummary->Quantity) }}
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('accounting_price_note_purchase_price')
                                <x-item.price-vat :amount="$item->getLastPurchaseFee()" :item="$item" />
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('accounting_price_note_sale_price')
                                {{ number_format($item->getLastSalePrice()) }}
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('accounting_price_note_item_fee')
                                <livewire:panels.accounting.price-note.item-fee :itemId="$item->ItemID" />
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                @endif
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
