<?php

namespace App\Support;

class SelePriceFetcher
{
    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        return WooShopHtmlPrice::fetch($url, 'https://sele.shop/', 'Sele', $logger);
    }
}
