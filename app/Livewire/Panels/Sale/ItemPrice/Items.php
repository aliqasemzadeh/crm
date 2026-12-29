<?php

namespace App\Livewire\Panels\Sale\ItemPrice;

use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\INV\ItemSiteExclusion;
use App\Services\Sale\SaleItemPriceStockSnapshot;
use App\Support\ItemVat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Lazy;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;

#[Lazy]
class Items extends Component
{
    public string $search = '';

    public $groupingId;

    public bool $showGroupTools = false;

    public string $sortBy = 'Title';

    public string $sortDirection = 'asc';

    #[Reactive]
    public string $stockFilter = 'in_stock';

    #[Reactive]
    public string $listFilter = '';

    /** @var array<int, int> */
    #[Reactive]
    public array $selectedItemIds = [];

    #[On('panels.sale.item-price.items.refresh')]
    public function refresh(): void
    {
        unset($this->items);
    }

    public function mount($groupingId, bool $showGroupTools = false): void
    {
        $this->groupingId = $groupingId;
        $this->showGroupTools = $showGroupTools;
    }

    public function toggleItem(int $itemId): void
    {
        $checked = ! in_array($itemId, array_map('intval', $this->selectedItemIds), true);
        $this->dispatch('panels.sale.item-price.selection.toggle', itemId: $itemId, checked: $checked);
    }

    public function sort(string $column): void
    {
        if (! in_array($column, ['Title', 'stock_quantity', 'last_purchase_price', 'last_sale_price', 'fee'], true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        unset($this->items);
    }

    #[Computed]
    public function items(): Collection
    {
        $snapshot = app(SaleItemPriceStockSnapshot::class);
        $quantities = $snapshot->quantities();
        $excluded = array_flip(ItemSiteExclusion::cachedItemRefs());
        $fetchers = array_flip($snapshot->fetcherItemIds());
        $matchedIds = $this->matchedItemIds((int) $this->groupingId, $quantities, $excluded, $fetchers);

        if ($matchedIds === []) {
            return collect();
        }

        $query = Item::query()->where(function (Builder $inner) use ($matchedIds): void {
            foreach (array_chunk($matchedIds, 1000) as $index => $chunk) {
                if ($index === 0) {
                    $inner->whereIn('ItemID', $chunk);

                    continue;
                }

                $inner->orWhereIn('ItemID', $chunk);
            }
        });
        $this->applySort($query);

        $items = $query->get()->each(function (Item $item) use ($quantities): void {
            $item->setAttribute('stock_quantity', (float) ($quantities[(int) $item->ItemID] ?? 0));
        });

        return $this->sortItems($items)->values();
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div>
            <flux:icon.loader-circle />
        </div>
        HTML;
    }

    public function render()
    {
        return view('livewire.panels.sale.item-price.items');
    }

    /**
     * @param  array<int, float>  $quantities
     * @param  array<int, int>  $excluded
     * @param  array<int, int>  $fetchers
     * @return list<int>
     */
    private function matchedItemIds(int $groupingId, array $quantities, array $excluded, array $fetchers): array
    {
        $candidates = Item::query()
            ->where('CodingGroupRef', $groupingId)
            ->when(! blank($this->search), function (Builder $query): void {
                $query->where('Title', 'like', '%'.$this->search.'%');
            })
            ->get(['ItemID', 'IranCode']);

        $matchedIds = [];

        foreach ($candidates as $item) {
            if ($this->matchesFilters($item, $quantities, $excluded, $fetchers)) {
                $matchedIds[] = (int) $item->ItemID;
            }
        }

        return $matchedIds;
    }

    /**
     * @param  array<int, float>  $quantities
     * @param  array<int, int>  $excluded
     * @param  array<int, int>  $fetchers
     */
    private function matchesFilters(Item $item, array $quantities, array $excluded, array $fetchers): bool
    {
        $itemId = (int) $item->ItemID;
        $quantity = (float) ($quantities[$itemId] ?? 0);
        $inStock = $quantity > 0;

        if ($this->stockFilter === 'out_of_stock') {
            if ($inStock) {
                return false;
            }
        } elseif (! $inStock) {
            return false;
        }

        $isExcluded = isset($excluded[$itemId]);
        $hasSiteCode = $item->hasSiteCode();

        return match ($this->listFilter) {
            'exceptions' => $isExcluded,
            'without_site' => ! $isExcluded && ! $hasSiteCode,
            'without_fetcher' => ! $isExcluded && $hasSiteCode && ! isset($fetchers[$itemId]),
            default => true,
        };
    }

    /**
     * @param  Collection<int, Item>  $items
     * @return Collection<int, Item>
     */
    private function sortItems(Collection $items): Collection
    {
        if (! $this->showGroupTools || $this->sortBy !== 'stock_quantity') {
            return $items;
        }

        return $this->sortDirection === 'desc'
            ? $items->sortByDesc(fn (Item $item) => (float) $item->stock_quantity)
            : $items->sortBy(fn (Item $item) => (float) $item->stock_quantity);
    }

    /**
     * @param  Builder<Item>  $query
     */
    private function applySort(Builder $query): void
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        match ($this->showGroupTools ? $this->sortBy : 'Title') {
            'stock_quantity' => $query->orderBy('Title'),
            'last_purchase_price' => $query->orderByRaw($this->lastPurchasePriceSubquerySql().' '.$direction),
            'last_sale_price' => $query->orderByRaw($this->lastSalePriceSubquerySql().' '.$direction),
            'fee' => $query->orderByRaw($this->feeSubquerySql().' '.$direction),
            default => $query->orderBy('Title', $this->showGroupTools ? $direction : 'asc'),
        };

        $query->orderBy('ItemID');
    }

    private function lastPurchasePriceSubquerySql(): string
    {
        $feeSql = '(SELECT TOP 1 ri.[Fee] FROM [INV].[InventoryReceiptItem] AS ri WHERE ri.[ItemRef] = [INV].[Item].[ItemID] ORDER BY ri.[InventoryReceiptItemID] DESC)';

        return 'COALESCE('.ItemVat::sqlAmount($feeSql).', 0)';
    }

    private function lastSalePriceSubquerySql(): string
    {
        return 'COALESCE((SELECT TOP 1 ii.[Fee] FROM [SLS].[InvoiceItem] AS ii WHERE ii.[ItemRef] = [INV].[Item].[ItemID] ORDER BY ii.[InvoiceItemID] DESC), 0)';
    }

    private function feeSubquerySql(): string
    {
        return 'COALESCE((SELECT TOP 1 p.[Fee] FROM [SLS].[PriceNoteItem] AS p WHERE p.[ItemRef] = [INV].[Item].[ItemID] ORDER BY p.[PriceNoteItemID] DESC), 0)';
    }
}
