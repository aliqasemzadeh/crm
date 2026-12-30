<?php

namespace App\Support;

class FeyzComputerPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        return WooShopHtmlPrice::fetch($url, 'https://feyzcomputer.com/', 'FeyzComputer', $logger);
    }
}
