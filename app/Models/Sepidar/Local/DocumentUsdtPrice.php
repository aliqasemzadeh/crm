<?php

namespace App\Models\Sepidar\Local;

use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\SLS\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DocumentUsdtPrice extends Model
{
    public const TYPE_INVOICE = 'invoice';

    public const TYPE_INVENTORY_RECEIPT = 'inventory_receipt';

    protected $connection = 'mysql';

    protected $fillable = [
        'document_type',
        'sepidar_document_id',
        'rate_irr',
        'price_usdt',
        'rate_date',
    ];

    protected function casts(): array
    {
        return [
            'sepidar_document_id' => 'integer',
            'rate_irr' => 'integer',
            'price_usdt' => 'decimal:6',
            'rate_date' => 'date:Y-m-d',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'sepidar_document_id', 'InvoiceId');
    }

    public function inventoryReceipt(): BelongsTo
    {
        return $this->belongsTo(InventoryReceipt::class, 'sepidar_document_id', 'InventoryReceiptID');
    }
}
