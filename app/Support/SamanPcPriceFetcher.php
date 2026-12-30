<?php

namespace App\Support;

class SamanPcPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        return WooShopHtmlPrice::fetch($url, 'https://samanpc.com/', 'SamanPc', $logger);
    }
}
