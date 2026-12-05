<?php

namespace App\Models\Sepidar\Local;

use App\Models\Sepidar\INV\Item;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ItemUsdtPriceStat extends Model
{
    protected $connection = 'mysql';

    protected $fillable = [
        'item_id',
        'purchase_avg_usdt',
        'purchase_min_usdt',
        'purchase_min_date',
        'purchase_max_usdt',
        'purchase_max_date',
        'purchase_first_usdt',
        'purchase_first_date',
        'purchase_last_usdt',
        'purchase_last_date',
        'sale_avg_usdt',
        'sale_min_usdt',
        'sale_min_date',
        'sale_max_usdt',
        'sale_max_date',
        'sale_first_usdt',
        'sale_first_date',
        'sale_last_usdt',
        'sale_last_date',
    ];

    protected function casts(): array
    {
        return [
            'item_id' => 'integer',
            'purchase_avg_usdt' => 'decimal:6',
            'purchase_min_usdt' => 'decimal:6',
            'purchase_min_date' => 'date:Y-m-d',
            'purchase_max_usdt' => 'decimal:6',
            'purchase_max_date' => 'date:Y-m-d',
            'purchase_first_usdt' => 'decimal:6',
            'purchase_first_date' => 'date:Y-m-d',
            'purchase_last_usdt' => 'decimal:6',
            'purchase_last_date' => 'date:Y-m-d',
            'sale_avg_usdt' => 'decimal:6',
            'sale_min_usdt' => 'decimal:6',
            'sale_min_date' => 'date:Y-m-d',
            'sale_max_usdt' => 'decimal:6',
            'sale_max_date' => 'date:Y-m-d',
            'sale_first_usdt' => 'decimal:6',
            'sale_first_date' => 'date:Y-m-d',
            'sale_last_usdt' => 'decimal:6',
            'sale_last_date' => 'date:Y-m-d',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class, 'item_id', 'ItemID');
    }
}
