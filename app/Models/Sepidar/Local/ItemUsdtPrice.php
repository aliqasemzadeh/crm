<?php

namespace App\Models\Sepidar\Local;

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\SLS\InvoiceItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Unit USDT price for a Sepidar line item.
 * amount source is Fee (Rial); price_usdt = fee_rial / rate_irr.
 */
class ItemUsdtPrice extends Model
{
    public const TYPE_INVOICE_ITEM = 'invoice_item';

    public const TYPE_INVENTORY_RECEIPT_ITEM = 'inventory_receipt_item';

    public const LAST_RECORD_INVOICE_ITEM = 'ItemUsdtPrice:invoice_item';

    public const LAST_RECORD_INVENTORY_RECEIPT_ITEM = 'ItemUsdtPrice:inventory_receipt_item';

    protected $connection = 'mysql';

    protected $fillable = [
        'item_type',
        'sepidar_item_id',
        'item_ref',
        'rate_irr',
        'price_usdt',
        'rate_date',
    ];

    protected function casts(): array
    {
        return [
            'sepidar_item_id' => 'integer',
            'item_ref' => 'integer',
            'rate_irr' => 'integer',
            'price_usdt' => 'decimal:6',
            'rate_date' => 'date:Y-m-d',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_ref', 'ItemID');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class, 'sepidar_item_id', 'InvoiceItemID');
    }

    public function inventoryReceiptItem(): BelongsTo
    {
        return $this->belongsTo(InventoryReceiptItem::class, 'sepidar_item_id', 'InventoryReceiptItemID');
    }
}
