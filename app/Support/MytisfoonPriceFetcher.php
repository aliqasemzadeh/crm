<?php

namespace App\Support;

class MytisfoonPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $price = WooPriceFetcher::fetchPrice($url, $logger, $unit);
        if ($price !== null && $unit === 'toman') {
            return $price;
        }

        // Woo finds no price on sold-out products listed at 0; this parser reports them as out of stock.
        $unit = 'toman';

        return WooShopHtmlPrice::fetch($url, 'https://mytisfoon.com/', 'Mytisfoon', $logger);
    }
}
