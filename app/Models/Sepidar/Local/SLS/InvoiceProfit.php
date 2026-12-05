<?php

namespace App\Models\Sepidar\Local\SLS;

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\Item;
use App\Models\Sepidar\SLS\Invoice;
use App\Models\Sepidar\SLS\InvoiceItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceProfit extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'invoice_ref',
        'invoice_item_ref',
        'item_ref',
        'buy_receipt_item_ref',
        'buy_fee_irr',
        'buy_price_irr',
        'sell_price_irr',
        'profit_irr',
        'buy_price_usdt',
        'sell_price_usdt',
        'profit_usdt',
        'buy_rate_irr',
        'sell_rate_irr',
    ];

    protected function casts(): array
    {
        return [
            'invoice_ref' => 'integer',
            'invoice_item_ref' => 'integer',
            'item_ref' => 'integer',
            'buy_receipt_item_ref' => 'integer',
            'buy_fee_irr' => 'decimal:0',
            'buy_price_irr' => 'decimal:0',
            'sell_price_irr' => 'decimal:0',
            'profit_irr' => 'decimal:0',
            'buy_price_usdt' => 'decimal:6',
            'sell_price_usdt' => 'decimal:6',
            'profit_usdt' => 'decimal:6',
            'buy_rate_irr' => 'integer',
            'sell_rate_irr' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_ref', 'InvoiceId');
    }

    public function invoiceItem(): BelongsTo
    {
        return $this->belongsTo(InvoiceItem::class, 'invoice_item_ref', 'InvoiceItemID');
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_ref', 'ItemID');
    }

    public function buyReceiptItem(): BelongsTo
    {
        return $this->belongsTo(InventoryReceiptItem::class, 'buy_receipt_item_ref', 'InventoryReceiptItemID');
    }
}
