<?php

namespace App\Livewire\Panels\Accounting\InventoryReceipt;

use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Component;

class View extends Component
{
    public ?InventoryReceipt $receipt = null;

    /** @var array<int, float> */
    public array $lineUsdtByItemId = [];

    #[On('panels.accounting.inventory-receipt.view.assign-data')]
    public function assignData($id): void
    {
        $this->receipt = InventoryReceipt::with(['items', 'items.item', 'dl'])->findOrFail($id);

        $itemIds = $this->receipt->items->pluck('InventoryReceiptItemID')->filter()->values();

        $this->lineUsdtByItemId = ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
            ->whereIn('sepidar_item_id', $itemIds)
            ->get(['sepidar_item_id', 'price_usdt'])
            ->mapWithKeys(fn (ItemUsdtPrice $row) => [(int) $row->sepidar_item_id => (float) $row->price_usdt])
            ->all();

        Flux::modal('panels.accounting.inventory-receipt.view.modal')->show();
    }

    public function render()
    {
        return view('livewire.panels.accounting.inventory-receipt.view');
    }
}
