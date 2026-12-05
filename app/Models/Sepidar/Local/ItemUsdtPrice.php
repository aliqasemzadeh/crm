<?php

namespace App\Models\Sepidar\Local;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ItemUsdtPrice extends Model
{
    protected $fillable = [
        'priceable_type',
        'priceable_id',
        'rate_irr',
        'price_usdt',
        'rate_date',
    ];

    protected function casts(): array
    {
        return [
            'rate_irr' => 'integer',
            'price_usdt' => 'decimal:6',
            'rate_date' => 'date:Y-m-d',
        ];
    }

    public function priceable(): MorphTo
    {
        return $this->morphTo();
    }
}
