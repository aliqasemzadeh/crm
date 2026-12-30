<?php

namespace App\Support;

/**
 * Technosun is not WooCommerce, but its Product JSON-LD (real IRR amounts and availability)
 * is in the format the shared helper reads.
 */
class TechnosunPriceFetcher
{
    public static function fetchPrice(string $url, $logger = null): ?int
    {
        return WooShopHtmlPrice::fetch($url, 'https://technosun.ir/', 'Technosun', $logger);
    }
}
