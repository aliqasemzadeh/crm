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
        return ItemVat::receiptCrmFee($this);
    }

    public function crmPrice(): float
    {
        return ItemVat::receiptCrmPrice($this);
    }

    public function crmFeeTax(): float
    {
        return ItemVat::receiptFeeTax($this);
    }

    public function crmPriceTax(): float
    {
        return ItemVat::receiptPriceTax($this);
    }
}
