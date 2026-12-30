<?php

namespace App\Support;

class FeyzComputerPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null): ?int
    {
        return WooShopHtmlPrice::fetch($url, 'https://feyzcomputer.com/', 'FeyzComputer', $logger);
    }
}
