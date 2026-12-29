<?php

use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\INV\ItemStockSummary;
use App\Services\Sale\SaleTemporaryInvoice;
use App\Support\ItemVat;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component
{
    public string $search = '';

    public bool $open = false;

    public function updatedSearch(): void
    {
        $this->open = strlen(trim($this->search)) >= 2;
    }

    public function clear(): void
    {
        $this->search = '';
        $this->open = false;
        unset($this->results);
    }

    public function close(): void
    {
        $this->open = false;
    }

    public function sendToTemporaryInvoice(int $itemId, SaleTemporaryInvoice $draft): void
    {
        $this->authorize('sales_invoice_create');

        if (! Item::query()->whereKey($itemId)->exists()) {
            Flux::toast(__('app.failed_to_add_to_temporary_invoice'), variant: 'danger');

            return;
        }

        $draft->add($itemId);
        $this->dispatch('panels.sale.temporary-invoice.updated');
        Flux::toast(__('app.added_to_temporary_invoice'));
    }

    #[Computed]
    public function results()
    {
        $term = trim($this->search);

        if (strlen($term) < 2) {
            return collect();
        }

        $fiscalYearRef = (string) config('sepidar.FiscalYearRef');

        $stockSql = '(SELECT COALESCE(SUM(CAST(s.[Quantity] AS DECIMAL(18,4))), 0) FROM [INV].[ItemStockSummary] s WHERE s.[ItemRef] = [INV].[Item].[ItemID] AND s.[FiscalYearRef] = ?)';

        $items = Item::query()
            ->with(['image', 'grouping.parent', 'product'])
            ->where(function ($query) use ($term) {
                $query->where('Title', 'like', '%'.$term.'%')
                    ->orWhere('Title_En', 'like', '%'.$term.'%')
                    ->orWhere('Code', 'like', '%'.$term.'%')
                    ->orWhere('IranCode', 'like', '%'.$term.'%');
            })
            ->orderByRaw("CASE WHEN {$stockSql} > 0 THEN 0 ELSE 1 END", [$fiscalYearRef])
            ->orderByRaw('CASE WHEN EXISTS (SELECT 1 FROM [INV].[ItemImage] WHERE [INV].[ItemImage].[ItemRef] = [INV].[Item].[ItemID]) THEN 0 ELSE 1 END')
            ->orderByRaw("CASE WHEN [IranCode] IS NOT NULL AND LTRIM(RTRIM([IranCode])) <> '' THEN 0 ELSE 1 END")
            ->orderBy('Title')
            ->limit(10)
            ->get();

        $stocks = ItemStockSummary::query()
            ->whereIn('ItemRef', $items->pluck('ItemID'))
            ->where('FiscalYearRef', $fiscalYearRef)
            ->selectRaw('ItemRef, SUM(CAST(Quantity AS DECIMAL(18,4))) as total_quantity')
            ->groupBy('ItemRef')
            ->pluck('total_quantity', 'ItemRef');

        ItemVat::prefetchLastReceiptLines($items->pluck('ItemID')->map(fn ($id): int => (int) $id)->all());

        return $items->map(function (Item $item) use ($stocks) {
            return [
                'id' => $item->ItemID,
                'title' => $item->Title,
                'code' => $item->Code,
                'iran_code' => $item->IranCode,
                'main_grouping' => $item->mainGroupingTitle(),
                'grouping' => $item->grouping?->Title,
                'stock' => (float) ($stocks[$item->ItemID] ?? 0),
                'last_purchase_fee' => (float) $item->getLastPurchaseFee(),
                'last_purchase_price' => (float) $item->getLastPurchasePrice(),
                'last_sale_price' => (float) $item->getLastSalePrice(),
                'site_price' => $item->siteMinPriceRial(),
                'has_vat' => $item->hasPurchaseVat(),
                'site_url' => $item->siteUrl(),
                'thumbnail' => $item->image?->Thumbnail,
                'url' => route('panels.sale.item.view', $item->ItemID),
            ];
        });
    }
};
?>
<div
    class="relative w-full max-w-2xl"
    x-data="{ open: @entangle('open').live }"
    @keydown.escape.window="open = false; $wire.close()"
    @click.outside="open = false; $wire.close()"
>
    <flux:input
        wire:model.live.debounce.300ms="search"
        icon="search"
        :placeholder="__('app.item_search_placeholder')"
        class="w-full"
        autocomplete="off"
        x-on:focus="if ($wire.search.trim().length >= 2) open = true"
    />

    <div
        wire:loading.flex
        wire:target="search"
        class="absolute inset-x-0 top-full z-50 mt-1 hidden items-center justify-center rounded-lg border border-zinc-200 bg-white p-3 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
    >
        <flux:icon name="loader-circle" class="size-5 animate-spin text-zinc-400" />
    </div>

    <div
        x-show="open"
        x-cloak
        x-transition
        wire:loading.remove
        wire:target="search"
        class="absolute inset-x-0 top-full z-50 mt-1 max-h-[70vh] overflow-y-auto rounded-lg border border-zinc-200 bg-white shadow-xl dark:border-zinc-700 dark:bg-zinc-900"
    >
        @if (strlen(trim($search)) >= 2 && $this->results->isEmpty())
            <div class="p-4 text-center text-sm text-zinc-500">
                {{ __('app.no_item_found') }}
            </div>
        @endif

        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($this->results as $result)
                <li>
                    <div class="flex gap-3 p-3 transition hover:bg-zinc-50 dark:hover:bg-zinc-800/80">
                        <a
                            href="{{ $result['url'] }}"
                            wire:navigate
                            wire:click="$set('open', false)"
                            class="flex min-w-0 flex-1 gap-3"
                        >
                            <div class="shrink-0">
                                @if ($result['thumbnail'])
                                    <img
                                        src="data:image/jpeg;base64,{{ base64_encode($result['thumbnail']) }}"
                                        alt="{{ $result['title'] }}"
                                        class="size-14 rounded-md object-cover shadow-sm"
                                    >
                                @else
                                    <div class="flex size-14 items-center justify-center rounded-md bg-zinc-100 dark:bg-zinc-800">
                                        <flux:icon name="package" class="size-6 text-zinc-400" />
                                    </div>
                                @endif
                            </div>

                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="truncate font-medium text-zinc-900 dark:text-zinc-100">{{ $result['title'] }}</span>
                                    <span class="text-xs text-zinc-500">{{ $result['code'] }}</span>
                                    @if (! empty($result['has_vat']))
                                        <flux:badge color="amber" size="sm">{{ __('app.item_vat_badge') }}</flux:badge>
                                    @endif
                                </div>

                                @if ($result['main_grouping'])
                                    <flux:badge size="sm" color="zinc" class="max-w-full truncate">
                                        {{ $result['main_grouping'] }}
                                    </flux:badge>
                                @endif

                                <div class="grid grid-cols-2 gap-x-3 gap-y-1 text-xs sm:grid-cols-4">
                                    <div>
                                        <span class="text-zinc-500">{{ __('app.stock') }}:</span>
                                        <span class="font-semibold text-teal-600 dark:text-teal-400">{{ number_format($result['stock']) }}</span>
                                    </div>
                                    <div>
                                        <span class="text-zinc-500">{{ __('app.last_sale_price') }}:</span>
                                        <span class="font-semibold text-sky-600 dark:text-sky-400">{{ number_format($result['last_sale_price']) }}</span>
                                    </div>
                                    <div>
                                        <span class="text-zinc-500">{{ __('app.last_purchase_price') }}:</span>
                                        <span class="font-semibold text-amber-600 dark:text-amber-400">
                                            <x-item.price-vat :amount="$result['last_purchase_fee']" :item-id="$result['id']" />
                                            {{ __('app.rial') }}
                                        </span>
                                    </div>
                                    <div>
                                        <span class="text-zinc-500">{{ __('app.site_price') }}:</span>
                                        <span class="font-semibold text-rose-600 dark:text-rose-400">
                                            @if ($result['site_price'] !== null)
                                                <x-item.price-vat :amount="$result['site_price']" :item-id="$result['id']" primary="base" />
                                            @else
                                                —
                                            @endif
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </a>

                        <div class="flex shrink-0 items-start gap-1">
                            @can('sales_invoice_create')
                                <flux:tooltip content="{{ __('app.send_to_temporary_invoice') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="teal"
                                        icon="file-text"
                                        icon:variant="outline"
                                        wire:click="sendToTemporaryInvoice({{ $result['id'] }})"
                                    />
                                </flux:tooltip>
                            @endcan

                            @if ($result['site_url'])
                                <flux:tooltip content="{{ __('app.website') }}">
                                    <flux:button
                                        size="xs"
                                        variant="primary"
                                        color="rose"
                                        icon="external-link"
                                        icon:variant="outline"
                                        href="{{ $result['site_url'] }}"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                    />
                                </flux:tooltip>
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
