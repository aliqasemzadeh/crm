<?php

namespace App\Models\Accounting\PriceNote;

use Illuminate\Database\Eloquent\Model;

class ItemPriceFetchAttempt extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['created_at', 'status', 'previous_price', 'received_price', 'unit', 'change_amount', 'floor_toman'];
}
