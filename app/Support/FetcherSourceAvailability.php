<?php

namespace App\Support;

final class FetcherSourceAvailability
{
    public static function htmlIsOutOfStock(string $html): bool
    {
        if (preg_match('/"availability"\s*:\s*"[^"]*OutOfStock"/i', $html)) {
            return true;
        }

        if (preg_match('/(?:product:availability|og:availability|availability)["\'][^>]*content=["\'][^"\']*(?:out[\s_-]*of[\s_-]*stock|outofstock|oos)/i', $html)) {
            return true;
        }

        if (preg_match('/content=["\'][^"\']*(?:out[\s_-]*of[\s_-]*stock|outofstock)[^"\']*["\'][^>]*(?:product:availability|og:availability|availability)/i', $html)) {
            return true;
        }

        if (preg_match('/schema\.org\\\\?\/OutOfStock/i', $html)) {
            return true;
        }

        return false;
    }

    public static function throwIfHtmlOutOfStock(string $html, mixed $logger = null, string $source = ''): void
    {
        if (! self::htmlIsOutOfStock($html)) {
            return;
        }

        if ($logger) {
            $logger->info(($source !== '' ? $source.' ' : '').'product is out of stock');
        }

        throw new FetcherOutOfStockException;
    }

    public static function statusIsOutOfStock(mixed $status): bool
    {
        if (! is_string($status) && ! is_numeric($status)) {
            return false;
        }

        $normalized = strtolower(trim((string) $status));

        return in_array($normalized, [
            'out_of_stock',
            'outofstock',
            'out of stock',
            'unavailable',
            'not-available',
            'namojood',
            'stop_production',
            'inactive',
        ], true);
    }
}
