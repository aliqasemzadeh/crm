<?php

namespace App\Support;

class SamanPcPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null): ?int
    {
        return WooShopHtmlPrice::fetch($url, 'https://samanpc.com/', 'SamanPc', $logger);
    }
}
