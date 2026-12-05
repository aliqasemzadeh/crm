<?php

namespace App\Models\Sepidar\INV;

use App\Models\Sepidar\Local\ItemUsdtPrice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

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

    public function usdtPrice(): MorphOne
    {
        return $this->morphOne(ItemUsdtPrice::class, 'priceable');
    }
}
