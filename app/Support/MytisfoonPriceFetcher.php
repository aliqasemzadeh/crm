<?php

namespace App\Support;

class MytisfoonPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        return WooShopHtmlPrice::fetch($url, 'https://mytisfoon.com/', 'Mytisfoon', $logger);
    }
}
