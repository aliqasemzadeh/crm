<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class EtechShopPriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 2_000_000_000;

    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        if ($logger) {
            $logger->info("Fetching price from etechshop.ir: {$url}");
        }

        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => 'https://etechshop.ir/',
            ])->timeout(20)->get($url);

            if (! $response->successful()) {
                if ($logger) {
                    $logger->warning("HTML request failed with status: {$response->status()}");
                }

                return null;
            }

            $html = $response->body();

            if (self::isOutOfStock($html)) {
                if ($logger) {
                    $logger->info('EtechShop product is out of stock');
                }

                throw new FetcherOutOfStockException;
            }

            $price = self::priceFromMeta($html)
                ?? self::priceFromJsonLd($html)
                ?? self::priceFromBuyBox($html);

            if ($price === null) {
                if ($logger) {
                    $logger->warning('Could not find price in HTML content');
                }

                return null;
            }

            if ($logger) {
                $logger->info("Selected price {$price} from EtechShop product fields");
            }

            return $price;
        } catch (FetcherOutOfStockException $e) {
            throw $e;
        } catch (\Exception $e) {
            if ($logger) {
                $logger->warning("HTML scraping exception: {$e->getMessage()}");
            }

            return null;
        }
    }

    private static function isOutOfStock(string $html): bool
    {
        $availability = strtolower((string) (self::metaContent($html, 'availability') ?? ''));
        if ($availability !== '' && (str_contains($availability, 'out of stock') || str_contains($availability, 'outofstock'))) {
            return true;
        }

        $available = self::metaContent($html, 'product_available');
        if ($available !== null && in_array(trim($available), ['0', 'false'], true)) {
            return true;
        }

        foreach (self::productNodesFromHtml($html) as $product) {
            $offers = $product['offers'] ?? null;
            $offer = is_array($offers) && array_is_list($offers) ? ($offers[0] ?? null) : $offers;
            $offerAvailability = is_array($offer) ? (string) ($offer['availability'] ?? '') : '';
            if (str_contains($offerAvailability, 'OutOfStock')) {
                return true;
            }
        }

        return false;
    }

    private static function priceFromMeta(string $html): ?int
    {
        foreach (['product_price', 'og:price:amount'] as $name) {
            $amount = self::metaContent($html, $name);
            if ($amount === null || ! is_numeric($amount)) {
                continue;
            }

            $price = self::asToman((float) $amount);
            if ($price !== null) {
                return $price;
            }
        }

        return null;
    }

    private static function priceFromJsonLd(string $html): ?int
    {
        foreach (self::productNodesFromHtml($html) as $product) {
            $offers = $product['offers'] ?? null;
            $offer = is_array($offers) && array_is_list($offers) ? ($offers[0] ?? null) : $offers;
            $amount = is_array($offer) ? ($offer['price'] ?? null) : null;
            if ($amount === null || ! is_numeric($amount)) {
                continue;
            }

            $price = self::asToman((float) $amount);
            if ($price !== null) {
                return $price;
            }
        }

        return null;
    }

    private static function priceFromBuyBox(string $html): ?int
    {
        if (! preg_match('/class=["\'][^"\']*\bproduct-detail-price\b[^"\']*["\'][^>]*>(.*?)<\/div>/is', $html, $matches)) {
            return null;
        }

        $section = $matches[1];
        if (preg_match('/<ins\b[^>]*>(.*?)<\/ins>/is', $section, $saleMatch)) {
            return self::parseDisplayedPrice(strip_tags($saleMatch[1]));
        }

        $withoutOldPrice = preg_replace('/<del\b[^>]*>.*?<\/del>/is', '', $section) ?? $section;

        return self::parseDisplayedPrice(strip_tags($withoutOldPrice));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function productNodesFromHtml(string $html): array
    {
        if (! preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.+?)<\/script>/is', $html, $scriptMatches)) {
            return [];
        }

        $nodes = [];
        foreach ($scriptMatches[1] as $scriptContent) {
            $jsonData = json_decode($scriptContent, true);
            if (! is_array($jsonData)) {
                continue;
            }

            $graph = $jsonData['@graph'] ?? [$jsonData];
            if (! is_array($graph)) {
                continue;
            }

            foreach ($graph as $node) {
                if (! is_array($node)) {
                    continue;
                }

                $type = $node['@type'] ?? null;
                $types = is_array($type) ? $type : [$type];
                if (in_array('Product', $types, true)) {
                    $nodes[] = $node;
                }
            }
        }

        return $nodes;
    }

    private static function parseDisplayedPrice(string $priceText): ?int
    {
        $normalized = str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', ',', '٬', '،', ' '],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '', '', '', ''],
            html_entity_decode($priceText, ENT_QUOTES | ENT_HTML5, 'UTF-8')
        );

        if (! preg_match('/(\d+)/', $normalized, $matches)) {
            return null;
        }

        return self::asToman((float) $matches[1]);
    }

    private static function asToman(float $amount): ?int
    {
        $price = (int) round($amount);

        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN ? $price : null;
    }

    private static function metaContent(string $html, string $name): ?string
    {
        $quotedName = preg_quote($name, '/');

        if (preg_match('/<meta[^>]*(?:name|property)=["\']'.$quotedName.'["\'][^>]*content=["\']([^"\']*)["\']/i', $html, $matches)) {
            return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        if (preg_match('/<meta[^>]*content=["\']([^"\']*)["\'][^>]*(?:name|property)=["\']'.$quotedName.'["\']/i', $html, $matches)) {
            return html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return null;
    }
}
