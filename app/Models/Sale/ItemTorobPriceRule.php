<?php

namespace App\Models\Sale;

use Illuminate\Database\Eloquent\Model;

class ItemTorobPriceRule extends Model
{
    public const STATUS_IDLE = 'idle';

    public const STATUS_MATCHED = 'matched';

    public const STATUS_NO_MATCH = 'no_match';

    public const STATUS_NO_COMPETITOR = 'no_competitor';

    public const STATUS_FLOOR_REACHED = 'floor_reached';

    public const STATUS_READY = 'ready';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_FETCH_FAILED = 'fetch_failed';

    public const STATUS_CHALLENGE = 'challenge';

    protected $fillable = [
        'item_id',
        'torob_url',
        'torob_product_key',
        'torob_title',
        'own_shop_names',
        'min_price_rial',
        'step_amount_rial',
        'max_price_rial',
        'status',
        'last_competitor_shop',
        'last_competitor_price_rial',
        'last_target_price_rial',
        'last_offers',
        'last_reference_prices',
        'last_error',
        'last_checked_at',
    ];

    protected function casts(): array
    {
        return [
            'own_shop_names' => 'array',
            'min_price_rial' => 'integer',
            'step_amount_rial' => 'integer',
            'max_price_rial' => 'integer',
            'last_competitor_price_rial' => 'integer',
            'last_target_price_rial' => 'integer',
            'last_offers' => 'array',
            'last_reference_prices' => 'array',
            'last_checked_at' => 'datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function ownShopNames(): array
    {
        $names = $this->own_shop_names;

        if (! is_array($names) || $names === []) {
            return config('services.torob.own_shop_names', []);
        }

        return array_values(array_filter(array_map('strval', $names)));
    }
}
