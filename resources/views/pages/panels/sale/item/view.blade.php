<?php

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\SLS\InvoiceItem;
use App\Services\Sale\ItemViewStatsService;
use App\Services\Sale\SaleTemporaryInvoice;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithPagination;
use Morilog\Jalali\Jalalian;

new #[Layout('layouts.panels.sale')] class extends Component
{
    use WithPagination;

    public Item $item;

    public int $temporaryQuantity = 1;

    public function mount(Item $item): void
    {
        $this->authorize('sales_item_view');

        $this->item = $item->load($this->itemRelations());
    }

    /**
     * @return array<int|string, mixed>
     */
    private function itemRelations(): array
    {
        return [
            'image' => fn ($query) => $query->select(['ItemImageID', 'ItemRef', 'Version']),
            'grouping',
            'creator',
        ];
    }

    public function sendToTemporaryInvoice(SaleTemporaryInvoice $draft): void
    {
        $this->authorize('sales_invoice_create');

        $quantity = max(1, (int) $this->temporaryQuantity);
        $draft->add((int) $this->item->ItemID, $quantity);
        $this->dispatch('panels.sale.temporary-invoice.updated');
        Flux::toast(__('app.added_to_temporary_invoice'));
    }

    #[On('panels.sale.item.view.site-price-updated')]
    public function refreshSitePrice(): void
    {
        $this->item->forgetCachedSiteProduct();
        unset($this->sitePrice, $this->siteProduct);
    }

    #[On('panels.sale.item.upload-image.saved')]
    public function refreshAfterImageUpload(): void
    {
        $this->item->load(['image' => fn ($query) => $query->select(['ItemImageID', 'ItemRef', 'Version'])]);
    }

    #[On('panels.sale.item-price.items.refresh')]
    public function refreshAfterSiteCodeUpdate(): void
    {
        $this->item->forgetCachedSiteProduct();
        $this->item->refresh()->load($this->itemRelations());
        unset($this->sitePrice, $this->siteProduct);
    }

    public function reload(): void
    {
        $this->authorize('sales_item_view');

        ItemViewStatsService::clearCache((int) $this->item->ItemID);
        $this->item->forgetCachedSiteProduct();
        $this->item->refresh()->load($this->itemRelations());
        unset(
            $this->stock,
            $this->lastPurchaseFee,
            $this->lastPurchasePrice,
            $this->lastSalePrice,
            $this->sitePrice,
            $this->siteProduct,
            $this->mainGrouping,
            $this->receipts,
            $this->invoices,
            $this->totalPurchasesQuantity,
            $this->totalPurchasesCount,
            $this->totalSalesQuantity,
            $this->totalSalesCount,
            $this->purchasesBySupplier,
            $this->salesByCustomer,
        );

        Flux::toast(__('app.item_view_reloaded'));
    }

    #[Computed(persist: true, seconds: 900)]
    public function stock(): float
    {
        return app(ItemViewStatsService::class)->stock(
            (int) $this->item->ItemID,
            (string) config('sepidar.FiscalYearRef')
        );
    }

    #[Computed(persist: true, seconds: 900)]
    public function lastPurchaseFee(): float
    {
        return (float) $this->item->getLastPurchaseFee();
    }

    #[Computed(persist: true, seconds: 900)]
    public function lastPurchasePrice(): float
    {
        return (float) $this->item->getLastPurchasePrice();
    }

    #[Computed(persist: true, seconds: 900)]
    public function lastSalePrice(): float
    {
        return (float) $this->item->getLastSalePrice();
    }

    #[Computed(persist: true, seconds: 900)]
    public function sitePrice(): ?int
    {
        return $this->item->siteMinPriceRial();
    }

    #[Computed]
    public function siteProduct(): ?object
    {
        return $this->item->cachedSiteProduct();
    }

    #[Computed(persist: true, seconds: 900)]
    public function mainGrouping(): ?string
    {
        return $this->item->mainGroupingTitle();
    }

    #[Computed]
    public function receipts()
    {
        return InventoryReceiptItem::query()
            ->with(['receipt.dl'])
            ->where('ItemRef', $this->item->ItemID)
            ->latest('InventoryReceiptItemID')
            ->paginate(10, pageName: 'receiptsPage');
    }

    #[Computed]
    public function invoices()
    {
        return InvoiceItem::query()
            ->with(['invoice'])
            ->where('ItemRef', $this->item->ItemID)
            ->latest('InvoiceItemId')
            ->paginate(10, pageName: 'invoicesPage');
    }

    #[Computed(persist: true, seconds: 900)]
    public function totalPurchasesQuantity(): float
    {
        return app(ItemViewStatsService::class)->totalPurchasesQuantity((int) $this->item->ItemID);
    }

    #[Computed(persist: true, seconds: 900)]
    public function totalPurchasesCount(): int
    {
        return app(ItemViewStatsService::class)->totalPurchasesCount((int) $this->item->ItemID);
    }

    #[Computed(persist: true, seconds: 900)]
    public function totalSalesQuantity(): float
    {
        return app(ItemViewStatsService::class)->totalSalesQuantity((int) $this->item->ItemID);
    }

    #[Computed(persist: true, seconds: 900)]
    public function totalSalesCount(): int
    {
        return app(ItemViewStatsService::class)->totalSalesCount((int) $this->item->ItemID);
    }

    #[Computed]
    public function purchasesBySupplier()
    {
        return app(ItemViewStatsService::class)->purchasesBySupplier((int) $this->item->ItemID);
    }

    #[Computed]
    public function salesByCustomer()
    {
        return app(ItemViewStatsService::class)->salesByCustomer((int) $this->item->ItemID);
    }
};
?>

<x-slot name="title">
    {{ $item->Title }} - {{ config('app.name') }}
</x-slot>

<div class="space-y-5 sm:space-y-8">
    {{-- Header --}}
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex min-w-0 gap-3 sm:gap-4">
            <div class="shrink-0">
                @if ($item->image)
                    <img
                        src="{{ route('item.image', $item->ItemID) }}"
                        alt="{{ $item->Title }}"
                        class="size-16 rounded-xl object-cover shadow-md sm:size-24"
                    >
                @else
                    <div class="flex size-16 items-center justify-center rounded-xl bg-zinc-100 dark:bg-zinc-800 sm:size-24">
                        <flux:icon name="package" class="size-8 text-zinc-400" />
                    </div>
                @endif
            </div>

            <div class="min-w-0 space-y-2">
                <flux:heading size="xl" class="break-words text-lg sm:text-xl">{{ $item->Title }}</flux:heading>
                <div class="flex flex-wrap items-center gap-2 text-sm text-zinc-500">
                    <span>{{ __('app.code') }}: <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $item->Code }}</span></span>
                    @if ($item->IranCode)
                        <span class="text-zinc-300 dark:text-zinc-600">|</span>
                        <span>{{ __('app.irancode') }}: <span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $item->IranCode }}</span></span>
                    @endif
                    @if ($item->isSiteExcluded())
                        <flux:badge color="amber" size="sm">{{ __('app.sales_items_site_exclusions') }}</flux:badge>
                    @endif
                </div>
                <div class="flex flex-wrap gap-2">
                    @if ($this->mainGrouping)
                        <flux:badge color="indigo">{{ __('app.main_grouping') }}: {{ $this->mainGrouping }}</flux:badge>
                    @endif
                    @if ($item->grouping?->Title)
                        <flux:badge color="zinc">{{ __('app.grouping') }}: {{ $item->grouping->Title }}</flux:badge>
                    @endif
                </div>
            </div>
        </div>

        <div class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:flex-wrap sm:items-center sm:justify-end">
            @can('sales_invoice_create')
                <div class="flex items-center gap-2">
                    <div class="w-16 shrink-0 sm:w-20">
                        <flux:input
                            type="number"
                            min="1"
                            wire:model="temporaryQuantity"
                            aria-label="{{ __('app.quantity') }}"
                        />
                    </div>
                    <flux:button
                        size="sm"
                        variant="primary"
                        color="teal"
                        icon="file-text"
                        wire:click="sendToTemporaryInvoice"
                        class="shrink-0 whitespace-nowrap"
                    >
                        {{ __('app.send_to_temporary_invoice') }}
                    </flux:button>
                </div>
            @endcan
            <div class="flex items-center gap-2">
                <flux:dropdown>
                    <flux:tooltip content="{{ __('app.item_actions') }}">
                        <flux:button
                            size="sm"
                            variant="primary"
                            color="zinc"
                            icon="ellipsis-vertical"
                            icon:variant="outline"
                        />
                    </flux:tooltip>
                    <flux:menu>
                        <flux:menu.item
                            icon="refresh-cw"
                            wire:click="reload"
                            wire:loading.attr="disabled"
                        >
                            {{ __('app.reload') }}
                        </flux:menu.item>
                        @can('sales_item_view')
                            <flux:menu.item
                                icon="chart-column"
                                href="{{ route('panels.sale.item.stats', $item->ItemID) }}"
                                wire:navigate
                            >
                                {{ __('app.item_sales_stats') }}
                            </flux:menu.item>
                        @endcan
                        @can('sales_item_image')
                            <flux:menu.item
                                icon="image"
                                wire:click="$dispatch('panels.sale.item.upload-image.assign-data', { id: '{{ $item->ItemID }}' })"
                            >
                                {{ __('app.warehouse_item_upload_image') }}
                            </flux:menu.item>
                        @endcan
                        @can('sales_item_site_edit')
                            <flux:menu.item
                                icon="globe"
                                wire:click="$dispatch('panels.sale.item-price.edit-site.assign-data', { id: '{{ $item->ItemID }}' })"
                            >
                                {{ __('app.website_edit') }}
                            </flux:menu.item>
                        @endcan
                        @if ($item->siteUrl())
                            <flux:menu.item
                                icon="external-link"
                                href="{{ $item->siteUrl() }}"
                                target="_blank"
                            >
                                {{ __('app.website') }}
                            </flux:menu.item>
                        @endif
                    </flux:menu>
                </flux:dropdown>
                <flux:tooltip content="{{ __('app.back') }}">
                    <flux:button
                        size="sm"
                        variant="ghost"
                        icon="arrow-right"
                        icon:variant="outline"
                        href="{{ route('panels.sale.item.index') }}"
                        wire:navigate
                    />
                </flux:tooltip>
            </div>
        </div>
    </div>

    <livewire:panels.sale.item.upload-image />
    <livewire:panels.sale.item-price.edit-site />

    <x-item.vat-callout :item="$item" class="mb-4" />

    {{-- Price and Summary cards --}}
    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-3 xl:grid-cols-6" wire:loading.class="opacity-60" wire:target="reload">
        <flux:card class="flex flex-col gap-1 bg-teal-50 p-3 sm:p-4 dark:bg-teal-950/20">
            <flux:text class="font-bold text-teal-700 dark:text-teal-400">{{ __('general.stock') }}</flux:text>
            <flux:heading size="lg" class="tabular-nums">{{ number_format($this->stock) }}</flux:heading>
        </flux:card>
        <flux:card class="flex flex-col gap-1 bg-emerald-50 p-3 sm:p-4 dark:bg-emerald-950/20">
            <flux:text class="font-bold text-emerald-700 dark:text-emerald-400">{{ __('general.total_purchases_quantity') }}</flux:text>
            <flux:heading size="lg" class="tabular-nums">{{ number_format($this->totalPurchasesQuantity) }}</flux:heading>
            <flux:text size="sm" class="text-emerald-600 dark:text-emerald-400">{{ number_format($this->totalPurchasesCount) }} {{ __('general.receipts_count_label') }}</flux:text>
        </flux:card>
        <flux:card class="flex flex-col gap-1 bg-blue-50 p-3 sm:p-4 dark:bg-blue-950/20">
            <flux:text class="font-bold text-blue-700 dark:text-blue-400">{{ __('general.total_sales_quantity') }}</flux:text>
            <flux:heading size="lg" class="tabular-nums">{{ number_format($this->totalSalesQuantity) }}</flux:heading>
            <flux:text size="sm" class="text-blue-600 dark:text-blue-400">{{ number_format($this->totalSalesCount) }} {{ __('general.invoices_count_label') }}</flux:text>
        </flux:card>
        <flux:card class="flex flex-col gap-1 bg-sky-50 p-3 sm:p-4 dark:bg-sky-950/20">
            <flux:text class="font-bold text-sky-700 dark:text-sky-400">{{ __('app.last_sale_price') }}</flux:text>
            <flux:heading size="lg" class="break-words tabular-nums">{{ number_format($this->lastSalePrice) }} <span class="text-sm font-normal">{{ __('app.rial') }}</span></flux:heading>
        </flux:card>
        <flux:card class="flex flex-col gap-1 bg-amber-50 p-3 sm:p-4 dark:bg-amber-950/20">
            <flux:text class="font-bold text-amber-700 dark:text-amber-400">{{ __('app.last_purchase_price') }}</flux:text>
            <flux:heading size="lg" class="break-words">
                <x-item.price-vat :amount="$this->lastPurchaseFee" :item="$item" />
                <span class="text-sm font-normal">{{ __('app.rial') }}</span>
            </flux:heading>
        </flux:card>
        <flux:card class="flex flex-col gap-1 bg-rose-50 p-3 sm:p-4 dark:bg-rose-950/20">
            <flux:text class="font-bold text-rose-700 dark:text-rose-400">{{ __('app.site_price') }}</flux:text>
            <flux:heading size="lg" class="break-words">
                @if ($this->sitePrice !== null)
                    <x-item.price-vat :amount="$this->sitePrice" :item="$item" primary="base" />
                    <span class="text-sm font-normal">{{ __('app.rial') }}</span>
                @else
                    —
                @endif
            </flux:heading>
        </flux:card>
    </div>

    {{-- Details + site --}}
    @island(name: 'site-details', defer: true, always: true)
        @placeholder
            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                <div class="h-64 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
                <div class="h-64 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
            </div>
        @endplaceholder
    <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
        <flux:card class="space-y-4 p-3 sm:p-4">
            <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.item_details') }}</flux:heading>
            <dl class="grid grid-cols-1 gap-3 text-sm sm:grid-cols-2">
                <div>
                    <dt class="text-zinc-500">{{ __('app.title') }}</dt>
                    <dd class="font-medium">{{ $item->Title }}</dd>
                </div>
                @if ($item->Title_En)
                    <div>
                        <dt class="text-zinc-500">{{ __('app.title_en') }}</dt>
                        <dd class="font-medium">{{ $item->Title_En }}</dd>
                    </div>
                @endif
                <div>
                    <dt class="text-zinc-500">{{ __('app.code') }}</dt>
                    <dd class="font-medium">{{ $item->Code }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('app.irancode') }}</dt>
                    <dd class="font-medium">{{ $item->IranCode ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('app.main_grouping') }}</dt>
                    <dd class="font-medium">{{ $this->mainGrouping ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('app.grouping') }}</dt>
                    <dd class="font-medium">{{ $item->grouping?->Title ?: '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('app.weight') }}</dt>
                    <dd class="font-medium">{{ $this->siteProduct?->Weight !== null ? number_format($this->siteProduct->Weight, 2) : '—' }}</dd>
                </div>
                <div>
                    <dt class="text-zinc-500">{{ __('app.creator') }}</dt>
                    <dd class="font-medium">{{ $item->creator->Name ?? $item->creator->UserName ?? '—' }}</dd>
                </div>
                @if ($item->CreationDate)
                    <div>
                        <dt class="text-zinc-500">{{ __('app.created_at') }}</dt>
                        <dd class="font-medium">{{ Jalalian::fromDateTime($item->CreationDate)->format('%Y/%m/%d') }}</dd>
                    </div>
                @endif
                @if ($this->siteProduct?->PageLink)
                    <div class="sm:col-span-2">
                        <dt class="text-zinc-500">{{ __('app.site_page_link') }}</dt>
                        <dd class="font-medium break-all">{{ $this->siteProduct->PageLink }}</dd>
                    </div>
                @endif
            </dl>
        </flux:card>

        <flux:card class="space-y-4 p-3 sm:p-4">
            <div class="flex items-center justify-between gap-2">
                <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.website') }}</flux:heading>
                @if ($item->siteUrl())
                    <flux:tooltip content="{{ __('app.site_link') }}">
                        <flux:button size="sm" variant="primary" color="rose" icon="external-link" icon:variant="outline" href="{{ $item->siteUrl() }}" target="_blank" rel="noopener noreferrer" />
                    </flux:tooltip>
                @endif
            </div>

            @if ($item->isSiteExcluded())
                <flux:callout variant="warning" icon="ban">
                    {{ __('app.item_should_not_go_to_site') }}
                </flux:callout>
            @elseif (! $item->IranCode)
                <flux:callout variant="warning" icon="triangle-alert">
                    {{ __('app.irancode_not_set') }}
                </flux:callout>
            @elseif (! $this->siteProduct)
                <flux:callout variant="secondary" icon="info">
                    {{ __('app.item_site_product_missing') }}
                </flux:callout>
            @else
                <dl class="grid grid-cols-2 gap-3">
                    <div class="rounded-xl bg-zinc-50 p-3 dark:bg-white/5">
                        <dt class="text-xs text-zinc-500">{{ __('app.site_price') }}</dt>
                        <dd class="mt-1 font-medium">
                            @if ($this->sitePrice !== null)
                                <x-item.price-vat :amount="$this->sitePrice" :item="$item" primary="base" />
                                <span class="text-xs font-normal text-zinc-500">{{ __('app.rial') }}</span>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                    <div class="rounded-xl bg-zinc-50 p-3 text-end dark:bg-white/5">
                        <dt class="text-xs text-zinc-500">{{ __('app.weight') }}</dt>
                        <dd class="mt-1 font-medium tabular-nums">{{ $this->siteProduct->Weight !== null ? number_format($this->siteProduct->Weight, 2) : '—' }}</dd>
                    </div>
                </dl>

                @canany(['sales_item_site_edit', 'sales_item_fee'])
                    <livewire:panels.sale.item-price.item-fee :itemId="$item->ItemID" :key="'item-fee-'.$item->ItemID" />
                @else
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column>{{ __('app.color') }}</flux:table.column>
                                <flux:table.column>{{ __('app.warranty') }}</flux:table.column>
                                <flux:table.column>{{ __('app.site_price') }}</flux:table.column>
                                <flux:table.column>{{ __('app.site_stock') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @forelse ($item->productPrices()->with(['color', 'guarantee'])->get() as $price)
                                    <flux:table.row :key="$price->Id">
                                        <flux:table.cell>
                                            <div class="flex items-center gap-2">
                                                @if ($price->color?->Code)
                                                    <span class="size-3 rounded-full border border-zinc-200" style="background-color: {{ $price->color->Code }}"></span>
                                                @endif
                                                {{ $price->color?->Title ?? '—' }}
                                            </div>
                                        </flux:table.cell>
                                        <flux:table.cell>{{ $price->guarantee?->Title ?? '—' }}</flux:table.cell>
                                        <flux:table.cell class="whitespace-nowrap">
                                            <x-item.price-vat :amount="(int) $price->Price * 10" :item="$item" primary="base" />
                                        </flux:table.cell>
                                        <flux:table.cell>{{ number_format((int) $price->Quantity) }}</flux:table.cell>
                                    </flux:table.row>
                                @empty
                                    <flux:table.row>
                                        <flux:table.cell colspan="4" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                                    </flux:table.row>
                                @endforelse
                            </flux:table.rows>
                        </flux:table>
                    </div>
                @endcan
            @endif
        </flux:card>
    </div>
    @endisland

    {{-- Price fetchers --}}
    @can('sales_item_fetchers')
        <flux:card class="space-y-4 p-3 sm:p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <flux:heading size="lg" class="text-base sm:text-lg">{{ __('app.fetchers') }}</flux:heading>
                <x-ui.action-fetchers wire:click="$dispatch('panels.sale.item-price.fetchers.assign-data', { id: {{ $item->ItemID }} })" />
            </div>
            <livewire:panels.sale.item-price.fetcher-card :itemId="$item->ItemID" :key="'item-fetchers-'.$item->ItemID" />
        </flux:card>
        <livewire:panels.sale.item-price.fetchers />
    @endcan

    {{-- Inventory receipts --}}
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 pb-3 dark:border-zinc-700">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg" class="sm:text-xl">{{ __('general.purchases_section') }}</flux:heading>
                <flux:badge color="emerald" size="sm">{{ __('general.total') }}: {{ number_format($this->totalPurchasesQuantity) }} {{ __('general.units') }}</flux:badge>
                <flux:badge color="zinc" size="sm">{{ number_format($this->totalPurchasesCount) }} {{ __('general.receipts_count_label') }}</flux:badge>
            </div>
        </div>

        @island(name: 'purchases', defer: true, always: true)
            @placeholder
                <div class="h-40 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
            @endplaceholder
        <div class="space-y-4">
            {{-- Grouped Purchases by Supplier --}}
            @if ($this->purchasesBySupplier->isNotEmpty())
                <flux:card class="space-y-3 p-3 sm:p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading size="md" class="text-zinc-700 dark:text-zinc-300">{{ __('general.purchases_by_supplier') }}</flux:heading>
                        <flux:badge color="emerald" size="sm">{{ $this->purchasesBySupplier->count() }} {{ __('general.supplier_name') }}</flux:badge>
                    </div>
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column class="w-12">{{ __('general.row') }}</flux:table.column>
                                <flux:table.column>{{ __('general.supplier_name') }}</flux:table.column>
                                <flux:table.column>{{ __('general.receipts_count') }}</flux:table.column>
                                <flux:table.column align="end">{{ __('general.total_quantity') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach ($this->purchasesBySupplier as $supplier)
                                    <flux:table.row :key="'supplier-'.$loop->index">
                                        <flux:table.cell class="w-12 text-zinc-500">{{ $loop->iteration }}</flux:table.cell>
                                        <flux:table.cell class="font-medium">{{ $supplier->party_name ?: __('general.unknown') }}</flux:table.cell>
                                        <flux:table.cell>{{ number_format($supplier->receipt_count) }} {{ __('general.receipts_count_label') }}</flux:table.cell>
                                        <flux:table.cell align="end">
                                            <flux:badge color="emerald" size="sm">{{ number_format($supplier->total_quantity) }} {{ __('general.units') }}</flux:badge>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>
                </flux:card>
            @endif

            {{-- Detailed Receipts Table --}}
            <flux:card class="space-y-3 p-3 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="md" class="text-zinc-700 dark:text-zinc-300">{{ __('general.inventory_receipts_list') }}</flux:heading>
                    <flux:badge color="zinc" size="sm">{{ number_format($this->totalPurchasesCount) }} {{ __('general.receipts_count_label') }}</flux:badge>
                </div>
                <div class="overflow-x-auto">
                    <flux:table :paginate="$this->receipts">
                        <flux:table.columns>
                            <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
                            <flux:table.column>{{ __('app.customer') }}</flux:table.column>
                            <flux:table.column>{{ __('app.fee') }} ({{ __('app.rial') }})</flux:table.column>
                            <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                            <flux:table.column>{{ __('app.price') }} ({{ __('app.rial') }})</flux:table.column>
                            <flux:table.column>{{ __('app.date') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($this->receipts as $buy)
                                <flux:table.row :key="$buy->InventoryReceiptItemID">
                                    <flux:table.cell class="w-1 whitespace-nowrap">
                                        @if ($buy->receipt)
                                            <flux:tooltip content="{{ __('app.view') }}">
                                                <flux:button
                                                    size="xs"
                                                    variant="primary"
                                                    color="sky"
                                                    icon="eye"
                                                    icon:variant="outline"
                                                    wire:click="$dispatch('panels.accounting.inventory-receipt.view.assign-data', { id: '{{ $buy->receipt->InventoryReceiptID }}' })"
                                                />
                                            </flux:tooltip>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $buy->receipt->dl->Title ?? $buy->receipt->DelivererDLRef ?? '—' }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        <x-item.price-vat :amount="$buy->Fee" :receipt-item="$buy" />
                                    </flux:table.cell>
                                    <flux:table.cell>{{ number_format($buy->Quantity) }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        <x-item.price-vat :amount="$buy->Price" :receipt-item="$buy" />
                                    </flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ $buy->receipt?->Date ? Jalalian::fromDateTime($buy->receipt->Date)->format('%Y/%m/%d') : '—' }}
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="6" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
            </flux:card>
        </div>
        @endisland
    </div>

    {{-- Invoices --}}
    <div class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-zinc-200 pb-3 dark:border-zinc-700">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg" class="sm:text-xl">{{ __('general.sales_section') }}</flux:heading>
                <flux:badge color="blue" size="sm">{{ __('general.total') }}: {{ number_format($this->totalSalesQuantity) }} {{ __('general.units') }}</flux:badge>
                <flux:badge color="zinc" size="sm">{{ number_format($this->totalSalesCount) }} {{ __('general.invoices_count_label') }}</flux:badge>
            </div>
        </div>

        @island(name: 'sales', defer: true, always: true)
            @placeholder
                <div class="h-40 animate-pulse rounded-xl bg-zinc-100 dark:bg-zinc-800"></div>
            @endplaceholder
        <div class="space-y-4">
            {{-- Grouped Sales by Customer --}}
            @if ($this->salesByCustomer->isNotEmpty())
                <flux:card class="space-y-3 p-3 sm:p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading size="md" class="text-zinc-700 dark:text-zinc-300">{{ __('general.sales_by_customer') }}</flux:heading>
                        <flux:badge color="blue" size="sm">{{ $this->salesByCustomer->count() }} {{ __('general.customer') }}</flux:badge>
                    </div>
                    <div class="overflow-x-auto">
                        <flux:table>
                            <flux:table.columns>
                                <flux:table.column class="w-12">{{ __('general.row') }}</flux:table.column>
                                <flux:table.column>{{ __('general.customer_name') }}</flux:table.column>
                                <flux:table.column>{{ __('general.invoices_count') }}</flux:table.column>
                                <flux:table.column align="end">{{ __('general.total_quantity') }}</flux:table.column>
                            </flux:table.columns>
                            <flux:table.rows>
                                @foreach ($this->salesByCustomer as $customer)
                                    <flux:table.row :key="'customer-'.$loop->index">
                                        <flux:table.cell class="w-12 text-zinc-500">{{ $loop->iteration }}</flux:table.cell>
                                        <flux:table.cell class="font-medium">{{ $customer->customer_name ?: __('general.unknown') }}</flux:table.cell>
                                        <flux:table.cell>{{ number_format($customer->invoice_count) }} {{ __('general.invoices_count_label') }}</flux:table.cell>
                                        <flux:table.cell align="end">
                                            <flux:badge color="blue" size="sm">{{ number_format($customer->total_quantity) }} {{ __('general.units') }}</flux:badge>
                                        </flux:table.cell>
                                    </flux:table.row>
                                @endforeach
                            </flux:table.rows>
                        </flux:table>
                    </div>
                </flux:card>
            @endif

            {{-- Detailed Invoices Table --}}
            <flux:card class="space-y-3 p-3 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <flux:heading size="md" class="text-zinc-700 dark:text-zinc-300">{{ __('general.sales_invoices_list') }}</flux:heading>
                    <flux:badge color="zinc" size="sm">{{ number_format($this->totalSalesCount) }} {{ __('general.invoices_count_label') }}</flux:badge>
                </div>
                <div class="overflow-x-auto">
                    <flux:table :paginate="$this->invoices">
                        <flux:table.columns>
                            <flux:table.column class="w-1 whitespace-nowrap">{{ __('app.options') }}</flux:table.column>
                            <flux:table.column>{{ __('app.customer') }}</flux:table.column>
                            <flux:table.column>{{ __('app.fee') }} ({{ __('app.rial') }})</flux:table.column>
                            <flux:table.column>{{ __('app.quantity') }}</flux:table.column>
                            <flux:table.column>{{ __('app.price') }} ({{ __('app.rial') }})</flux:table.column>
                            <flux:table.column>{{ __('app.date') }}</flux:table.column>
                        </flux:table.columns>
                        <flux:table.rows>
                            @forelse ($this->invoices as $sale)
                                <flux:table.row :key="$sale->InvoiceItemId">
                                    <flux:table.cell class="w-1 whitespace-nowrap">
                                        @if ($sale->invoice)
                                            <flux:tooltip content="{{ __('app.view') }}">
                                                <flux:button
                                                    size="xs"
                                                    variant="primary"
                                                    color="sky"
                                                    icon="eye"
                                                    icon:variant="outline"
                                                    wire:click="$dispatch('panels.accounting.invoice.view.assign-data', { InvoiceId: '{{ $sale->invoice->InvoiceId }}' })"
                                                />
                                            </flux:tooltip>
                                        @endif
                                    </flux:table.cell>
                                    <flux:table.cell>{{ $sale->invoice->CustomerRealName ?? '—' }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">{{ number_format($sale->Fee) }}</flux:table.cell>
                                    <flux:table.cell>{{ number_format($sale->Quantity) }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">{{ number_format($sale->Price) }}</flux:table.cell>
                                    <flux:table.cell class="whitespace-nowrap">
                                        {{ $sale->invoice?->CreationDate ? Jalalian::fromDateTime($sale->invoice->CreationDate)->format('%Y/%m/%d') : '—' }}
                                    </flux:table.cell>
                                </flux:table.row>
                            @empty
                                <flux:table.row>
                                    <flux:table.cell colspan="6" class="text-center text-zinc-500">{{ __('app.no_results') }}</flux:table.cell>
                                </flux:table.row>
                            @endforelse
                        </flux:table.rows>
                    </flux:table>
                </div>
            </flux:card>
        </div>
        @endisland
    </div>

    <livewire:panels.accounting.invoice.view />
    <livewire:panels.accounting.inventory-receipt.view />
</div>
