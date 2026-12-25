<?php

namespace App\Models\Accounting\PriceNote;

use Illuminate\Database\Eloquent\Model;

class ItemPriceFetcher extends Model
{
    protected $casts = ['last_test' => 'array'];

    protected $fillable = [
        'floor_toman',
        'output_unit',
        'last_test',
        'item_id',
        'fetcher',
        'link',
        'price',
        'message',
    ];
}
