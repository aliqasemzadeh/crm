<?php

namespace App\Livewire\Panels\Accounting\InventoryReceipt;

use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;

class View extends Component
{
    public ?InventoryReceipt $receipt = null;

    /** @var array<int, array{price_usdt: float, rate_irr: int}> */
    public array $lineUsdtByItemId = [];

    #[On('panels.accounting.inventory-receipt.view.assign-data')]
    public function assignData($id): void
    {
        $receiptId = (int) $id;
        $service = app(SyncItemUsdtPricesService::class);

        $this->receipt = InventoryReceipt::with(['items', 'items.item', 'dl'])->findOrFail($receiptId);

        $itemIds = $this->receipt->items->pluck('InventoryReceiptItemID')->filter()->values();

        $hasUsdt = ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
            ->whereIn('sepidar_item_id', $itemIds)
            ->exists();

        if (! $hasUsdt) {
            $service->syncInventoryReceiptById($receiptId);
        }

        $this->lineUsdtByItemId = ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
            ->whereIn('sepidar_item_id', $itemIds)
            ->get(['sepidar_item_id', 'price_usdt', 'rate_irr'])
            ->mapWithKeys(fn (ItemUsdtPrice $row) => [
                (int) $row->sepidar_item_id => [
                    'price_usdt' => (float) $row->price_usdt,
                    'rate_irr' => (int) $row->rate_irr,
                ],
            ])
            ->all();

        Flux::modal('panels.accounting.inventory-receipt.view.modal')->show();
    }

    public function render()
    {
        return view('livewire.panels.accounting.inventory-receipt.view');
    }
}
