<?php

namespace App\Support;

class MytisfoonPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null): ?int
    {
        return WooShopHtmlPrice::fetch($url, 'https://mytisfoon.com/', 'Mytisfoon', $logger);
    }
}
