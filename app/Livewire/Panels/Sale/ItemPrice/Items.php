<?php

namespace App\Livewire\Panels\Sale\ItemPrice;

use App\Models\Sepidar\INV\Item;
use App\Support\ItemVat;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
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

    /** @var array<int, int> */
    #[Reactive]
    public array $selectedItemIds = [];

    #[On('panels.sale.item-price.items.refresh')]
    public function refresh(): void
    {
        Cache::forget($this->cacheKey());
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
        $groupingId = (int) $this->groupingId;

        if (! $this->showGroupTools && blank($this->search) && $this->sortBy === 'Title' && $this->sortDirection === 'asc') {
            $itemIds = Cache::remember($this->cacheKey(), now()->addMinutes(8000), function () use ($groupingId) {
                return Item::query()
                    ->where('CodingGroupRef', $groupingId)
                    ->orderBy('Title')
                    ->pluck('ItemID')
                    ->map(fn ($id) => (int) $id)
                    ->values()
                    ->all();
            });

            if (! is_array($itemIds) || $itemIds === []) {
                return collect();
            }

            $itemIds = array_values(array_filter(array_map('intval', $itemIds)));

            return $this->itemsQuery($groupingId)
                ->whereIn('ItemID', $itemIds)
                ->orderBy('Title')
                ->get();
        }

        return $this->itemsQuery($groupingId)->get();
    }

    public function placeholder()
    {
        return <<<'HTML'
        <div>
            <flux:icon.loading />
        </div>
        HTML;
    }

    public function render()
    {
        return view('livewire.panels.sale.item-price.items');
    }

    /**
     * @return Builder<Item>
     */
    private function itemsQuery(int $groupingId): Builder
    {
        $fiscalYearRef = (string) config('sepidar.FiscalYearRef');

        $query = Item::query()
            ->where('CodingGroupRef', $groupingId)
            ->when(! blank($this->search), function (Builder $query): void {
                $query->where('Title', 'like', '%'.$this->search.'%');
            });

        if ($this->showGroupTools) {
            $query->withSum([
                'stockSummaries as stock_quantity' => function ($stockQuery) use ($fiscalYearRef): void {
                    $stockQuery->where('FiscalYearRef', $fiscalYearRef);
                },
            ], 'Quantity');
        }

        $this->applySort($query, $fiscalYearRef);

        return $query;
    }

    /**
     * @param  Builder<Item>  $query
     */
    private function applySort(Builder $query, string $fiscalYearRef): void
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        match ($this->showGroupTools ? $this->sortBy : 'Title') {
            'stock_quantity' => $query->orderByRaw($this->stockQuantitySubquerySql().' '.$direction, [$fiscalYearRef]),
            'last_purchase_price' => $query->orderByRaw($this->lastPurchasePriceSubquerySql().' '.$direction),
            'last_sale_price' => $query->orderByRaw($this->lastSalePriceSubquerySql().' '.$direction),
            'fee' => $query->orderByRaw($this->feeSubquerySql().' '.$direction),
            default => $query->orderBy('Title', $this->showGroupTools ? $direction : 'asc'),
        };

        $query->orderBy('ItemID');
    }

    private function stockQuantitySubquerySql(): string
    {
        return '(SELECT COALESCE(SUM(CAST(s.[Quantity] AS DECIMAL(18,4))), 0) FROM [INV].[ItemStockSummary] s WHERE s.[ItemRef] = [INV].[Item].[ItemID] AND s.[FiscalYearRef] = ?)';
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

    private function cacheKey(): string
    {
        return 'sale_items_by_grouping_v3_'.(int) $this->groupingId;
    }
}
