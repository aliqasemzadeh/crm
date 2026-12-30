<?php

namespace App\Support;

class PskMarketPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        return WooShopHtmlPrice::fetch($url, 'https://pskmarket.com/', 'PskMarket', $logger);
    }
}
