<?php

namespace App\Support;

class SelePriceFetcher
{
    public static function fetchPrice(string $url, $logger = null): ?int
    {
        return WooShopHtmlPrice::fetch($url, 'https://sele.shop/', 'Sele', $logger);
    }
}
