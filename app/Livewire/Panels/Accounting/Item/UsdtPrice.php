<?php

namespace App\Livewire\Panels\Accounting\Item;

use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class UsdtPrice extends Component
{
    public ?Item $item = null;

    #[On('panels.accounting.item.usdt-price.assign-data')]
    public function assignData(int $id): void
    {
        $this->authorize('accounting_profit_index');

        $this->item = Item::query()
            ->with('usdtPriceStat')
            ->findOrFail($id);

        unset($this->recentPrices);

        Flux::modal('panels.accounting.item.usdt-price.modal')->show();
    }

    public function rebuildStats(SyncItemUsdtPricesService $service): void
    {
        $this->authorize('accounting_profit_index');

        if (! $this->item) {
            return;
        }

        $hasPrices = ItemUsdtPrice::query()
            ->where('item_ref', $this->item->ItemID)
            ->exists();

        if (! $hasPrices) {
            Flux::toast(__('app.item_usdt_prices_empty'), variant: 'danger');

            return;
        }

        $service->rebuildStatsForItems([(int) $this->item->ItemID]);

        $this->item->load('usdtPriceStat');
        unset($this->recentPrices);

        Flux::toast(__('app.item_usdt_stats_rebuilt'));
    }

    #[Computed]
    public function recentPrices()
    {
        if (! $this->item) {
            return collect();
        }

        return ItemUsdtPrice::query()
            ->where('item_ref', $this->item->ItemID)
            ->orderByDesc('rate_date')
            ->orderByDesc('sepidar_item_id')
            ->limit(20)
            ->get();
    }

    public function render()
    {
        return view('livewire.panels.accounting.item.usdt-price');
    }
}
