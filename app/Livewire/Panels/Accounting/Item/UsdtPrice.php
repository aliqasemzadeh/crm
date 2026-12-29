<?php

namespace App\Livewire\Panels\Accounting\Item;

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Models\Sepidar\SLS\InvoiceItem;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class UsdtPrice extends Component
{
    public ?Item $item = null;

    public ?ItemUsdtPriceStat $stat = null;

    #[On('panels.accounting.item.usdt-price.assign-data')]
    public function assignData(int $id): void
    {
        $this->authorize('accounting_profit_index');

        $service = app(SyncItemUsdtPricesService::class);

        $this->item = Item::query()->findOrFail($id);

        $result = $service->ensureItemUsdtData((int) $this->item->ItemID);

        $this->stat = ItemUsdtPriceStat::query()
            ->where('item_id', $this->item->ItemID)
            ->first();

        unset($this->recentPrices);

        if ($result['calculated']) {
            Flux::toast(__('app.usdt_price_updated'));
        }

        Flux::modal('panels.accounting.item.usdt-price.modal')->show();
    }

    public function rebuildStats(): void
    {
        $this->authorize('accounting_profit_index');

        if (! $this->item) {
            return;
        }

        $service = app(SyncItemUsdtPricesService::class);
        $result = $service->ensureItemUsdtData((int) $this->item->ItemID);

        if ($result['items'] === 0 && ! ItemUsdtPrice::query()->where('item_ref', $this->item->ItemID)->exists()) {
            Flux::toast(__('app.item_usdt_prices_empty'), variant: 'danger');

            return;
        }

        $service->rebuildStatsForItems([(int) $this->item->ItemID]);

        $this->stat = ItemUsdtPriceStat::query()
            ->where('item_id', $this->item->ItemID)
            ->first();

        unset($this->recentPrices);

        Flux::toast(__('app.item_usdt_stats_rebuilt'));
    }

    #[Computed]
    public function recentPrices()
    {
        if (! $this->item) {
            return collect();
        }

        $prices = ItemUsdtPrice::query()
            ->where('item_ref', $this->item->ItemID)
            ->orderByDesc('rate_date')
            ->orderByDesc('sepidar_item_id')
            ->limit(20)
            ->get();

        $invoiceItemIds = $prices
            ->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)
            ->pluck('sepidar_item_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $receiptItemIds = $prices
            ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
            ->pluck('sepidar_item_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $invoiceFees = $invoiceItemIds === []
            ? collect()
            : InvoiceItem::query()
                ->whereIn('InvoiceItemID', $invoiceItemIds)
                ->pluck('Fee', 'InvoiceItemID');

        $receiptFees = $receiptItemIds === []
            ? collect()
            : InventoryReceiptItem::query()
                ->with('item')
                ->whereIn('InventoryReceiptItemID', $receiptItemIds)
                ->get(['InventoryReceiptItemID', 'ItemRef', 'Fee'])
                ->mapWithKeys(fn (InventoryReceiptItem $row) => [
                    (int) $row->InventoryReceiptItemID => $row->crmFee(),
                ]);

        return $prices->map(function (ItemUsdtPrice $price) use ($invoiceFees, $receiptFees) {
            $feeIrr = $price->item_type === ItemUsdtPrice::TYPE_INVOICE_ITEM
                ? $invoiceFees->get((int) $price->sepidar_item_id)
                : $receiptFees->get((int) $price->sepidar_item_id);

            $price->setAttribute(
                'fee_irr',
                $feeIrr !== null
                    ? (float) $feeIrr
                    : round((float) $price->price_usdt * (int) $price->rate_irr)
            );

            return $price;
        });
    }

    public function render()
    {
        return view('livewire.panels.accounting.item.usdt-price');
    }
}
