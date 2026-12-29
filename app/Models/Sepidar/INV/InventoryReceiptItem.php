<?php

namespace App\Models\Sepidar\INV;

use App\Support\ItemVat;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryReceiptItem extends Model
{
    public $table = 'INV.InventoryReceiptItem';

    public $connection = 'sqlsrv';

    public $primaryKey = 'InventoryReceiptItemID';

    public function receipt(): BelongsTo
    {
        return $this->belongsTo(InventoryReceipt::class, 'InventoryReceiptRef', 'InventoryReceiptID');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'ItemRef', 'ItemID');
    }

    public function crmFee(): float
    {
        return ItemVat::apply($this->Fee ?? 0, $this->item ?? $this->ItemRef);
    }

    public function crmPrice(): float
    {
        return ItemVat::apply($this->Price ?? 0, $this->item ?? $this->ItemRef);
    }

    public function crmFeeTax(): float
    {
        return ItemVat::taxAmount($this->Fee ?? 0, $this->item ?? $this->ItemRef);
    }

    public function crmPriceTax(): float
    {
        return ItemVat::taxAmount($this->Price ?? 0, $this->item ?? $this->ItemRef);
    }
}
