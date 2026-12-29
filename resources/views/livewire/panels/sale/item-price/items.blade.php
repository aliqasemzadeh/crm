<div>
    @if ($showGroupTools)
        <flux:card class="mb-4">
            <flux:input
                wire:model.live.debounce.300ms="search"
                placeholder="{{ __('app.item_price_search_placeholder') }}"
                icon="magnifying-glass"
            />
        </flux:card>
    @endif

    <flux:table>
        @unless ($showGroupTools)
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
        @endunless
        <flux:table.columns sticky>
            @can('sales_item_cluster_create')
                <flux:table.column class="w-10"></flux:table.column>
            @endcan
            <flux:table.column>{{ __('app.image') }}</flux:table.column>
            <flux:table.column>{{ __('app.action') }}</flux:table.column>
            @if ($showGroupTools)
                <flux:table.column sortable :sorted="$sortBy === 'Title'" :direction="$sortDirection" wire:click="sort('Title')">{{ __('app.name') }}</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'stock_quantity'" :direction="$sortDirection" wire:click="sort('stock_quantity')">{{ __('app.balance') }}</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'last_purchase_price'" :direction="$sortDirection" wire:click="sort('last_purchase_price')">{{ __('app.last_purchase_price') }} ({{ __('app.rial') }})</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'last_sale_price'" :direction="$sortDirection" wire:click="sort('last_sale_price')">{{ __('app.last_sale_price') }} ({{ __('app.rial') }})</flux:table.column>
                <flux:table.column sortable :sorted="$sortBy === 'fee'" :direction="$sortDirection" wire:click="sort('fee')">{{ __('app.fee') }}</flux:table.column>
            @else
                <flux:table.column>{{ __('app.name') }}</flux:table.column>
                <flux:table.column>{{ __('app.balance') }}</flux:table.column>
                <flux:table.column>{{ __('app.last_purchase_price') }} ({{ __('app.rial') }})</flux:table.column>
                <flux:table.column>{{ __('app.last_sale_price') }} ({{ __('app.rial') }})</flux:table.column>
                <flux:table.column>{{ __('app.fee') }}</flux:table.column>
            @endif
        </flux:table.columns>
        <flux:table.rows>
            @foreach($this->items as $item)
                @continue(! $item instanceof \App\Models\Sepidar\INV\Item)
                @php
                    $stockQuantity = $showGroupTools
                        ? (float) ($item->stock_quantity ?? 0)
                        : optional(\App\Models\Sepidar\INV\ItemStockSummary::where('ItemRef', $item->ItemID)->where('FiscalYearRef', config('sepidar.FiscalYearRef'))->first())->Quantity;
                    $canShowRow = $showGroupTools || $stockQuantity !== null;
                @endphp
                @if($canShowRow)
                        <flux:table.row class="odd:bg-zinc-50 even:bg-white dark:odd:bg-zinc-800/50 dark:even:bg-zinc-900 hover:bg-zinc-100 dark:hover:bg-zinc-800">
                            @can('sales_item_cluster_create')
                                <flux:table.cell>
                                    <flux:checkbox
                                        size="sm"
                                        :checked="in_array((int) $item->ItemID, $selectedItemIds, true)"
                                        wire:change="toggleItem({{ (int) $item->ItemID }})"
                                    />
                                </flux:table.cell>
                            @endcan
                            <flux:table.cell>
                                <livewire:panels.sale.item-price.item-image :itemId="$item->ItemID" :key="'item-image-'.$item->ItemID" />
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap gap-1">
                                    @can('sales_item_image')
                                        <flux:tooltip content="{{ __('app.warehouse_item_upload_image') }}">
                                            <flux:button size="xs" variant="primary" color="violet" icon="image" icon:variant="outline" wire:click="$dispatch('panels.sale.item.upload-image.assign-data', { id: '{{ $item->ItemID }}' })" />
                                        </flux:tooltip>
                                    @endcan
                                    @if($item->IranCode)
                                        <flux:button size="xs" target="_blank" type="link" href="https://setaregan.co/Product/{{ $item->IranCode }}" variant="filled" color="rose">{{ __('app.website') }}</flux:button>
                                        @can('sales_item_site_edit')
                                            <flux:button size="xs" variant="primary" wire:click="$dispatch('panels.sale.item-price.edit-site.assign-data', { id: '{{ $item->ItemID }}' })">{{ __('app.website_edit') }}</flux:button>
                                        @endcan
                                    @else
                                        @can('sales_item_site_edit')
                                            <flux:button size="xs" variant="danger" wire:click="$dispatch('panels.sale.item-price.edit-site.assign-data', { id: '{{ $item->ItemID }}' })">{{ __('app.irancode_not_set') }}</flux:button>
                                        @endcan
                                    @endif
                                    @can('sales_item_fetchers')
                                        <flux:button size="xs" variant="primary" color="yellow" wire:click="$dispatch('panels.sale.item-price.fetchers.assign-data', { id: '{{ $item->ItemID }}' })">{{ __('app.get_price') }}</flux:button>
                                    @endcan
                                    <flux:tooltip content="{{ __('app.item_details') }}">
                                        <flux:button size="xs" variant="primary" color="teal" icon="eye" icon:variant="outline" href="{{ route('panels.sale.item.view', $item->ItemID) }}" wire:navigate />
                                    </flux:tooltip>
                                </div>
                            </flux:table.cell>
                            <flux:table.cell>
                                <div class="flex flex-wrap items-center gap-2">
                                    <span>{{ $item->Title }}</span>
                                    <x-item.vat-badge :item="$item" />
                                </div>
                                @can('sales_item_fetchers')
                                <livewire:panels.sale.item-price.fetcher-card :itemId="$item->ItemID" :key="'item-fetchers-'.$item->ItemID" />
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('sales_item_stock_summary')
                                {{ number_format((float) $stockQuantity) }}
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('sales_item_purchase_price')
                                <x-item.price-vat :amount="$item->getLastPurchaseFee()" :item="$item" />
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('sales_item_sale_price')
                                {{ number_format($item->getLastSalePrice()) }}
                                @endcan
                            </flux:table.cell>
                            <flux:table.cell>
                                @can('sales_item_fee')
                                <livewire:panels.sale.item-price.item-fee :itemId="$item->ItemID" />
                                @endcan
                            </flux:table.cell>
                        </flux:table.row>
                @endif
            @endforeach
        </flux:table.rows>
    </flux:table>
</div>
