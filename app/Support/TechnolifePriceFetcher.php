<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class TechnolifePriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 2_000_000_000;

    public static function fetchPrice(string $url, $logger = null): ?int
    {
        if ($logger) {
            $logger->info("Fetching price from technolife.com: {$url}");
        }

        if ($logger) {
            $logger->info('Trying HTML scraping method...');
        }

        $price = self::tryHtmlScraping($url, $logger);
        if ($price) {
            if ($logger) {
                $logger->info("Price found via HTML scraping: {$price} Toman");
            }

            return $price;
        }

        if ($logger) {
            $logger->warning('All methods failed to fetch price');
        }

        return null;
    }

    private static function tryHtmlScraping(string $url, $logger = null): ?int
    {
        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => 'https://www.technolife.com/',
            ])->timeout(20)->get($url);

            if (! $response->successful()) {
                if ($logger) {
                    $logger->warning("HTML request failed with status: {$response->status()}");
                }

                return null;
            }

            $html = $response->body();
            $productData = self::productDataFromNext($html);

            if (self::isOutOfStock($html, $productData)) {
                if ($logger) {
                    $logger->info('Technolife product is out of stock');
                }

                throw new FetcherOutOfStockException;
            }

            $price = self::priceFromProductData($productData)
                ?? self::priceFromJsonLd($html)
                ?? self::priceFromBuyBox($html);

            if ($price === null) {
                if ($logger) {
                    $logger->warning('Could not find price in HTML content');
                }

                return null;
            }

            if ($logger) {
                $logger->info("Selected price {$price} from Technolife product fields");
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

    /**
     * @return array<string, mixed>|null
     */
    private static function productDataFromNext(string $html): ?array
    {
        if (! preg_match('/<script[^>]*id=["\']__NEXT_DATA__["\'][^>]*>(.+?)<\/script>/s', $html, $matches)) {
            return null;
        }

        $json = json_decode($matches[1], true);
        if (! is_array($json)) {
            return null;
        }

        $queries = $json['props']['pageProps']['dehydratedState']['queries'] ?? [];
        if (! is_array($queries)) {
            return null;
        }

        foreach ($queries as $query) {
            $data = $query['state']['data'] ?? null;
            if (is_array($data) && isset($data['product_info']) && is_array($data['product_info'])) {
                return $data;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $productData
     */
    private static function isOutOfStock(string $html, ?array $productData): bool
    {
        $info = is_array($productData['product_info'] ?? null) ? $productData['product_info'] : null;

        if ($info !== null && array_key_exists('is_available', $info) && $info['is_available'] === false) {
            return true;
        }

        if ($info !== null && self::priceFromProductData($productData) === null && ($info['color_items'] ?? null) === []) {
            return true;
        }

        if (preg_match('/"availability"\s*:\s*"[^"]*OutOfStock"/i', $html)) {
            return true;
        }

        return str_contains($html, 'این محصول در حال حاضر موجود نیست');
    }

    /**
     * @param  array<string, mixed>|null  $productData
     */
    private static function priceFromProductData(?array $productData): ?int
    {
        if ($productData === null) {
            return null;
        }

        $prices = [];
        $info = is_array($productData['product_info'] ?? null) ? $productData['product_info'] : [];

        foreach ($info['color_items'] ?? [] as $item) {
            $price = self::priceFromSellerItem($item);
            if ($price !== null) {
                $prices[] = $price;
            }
        }

        foreach ($productData['seller_items_component'] ?? [] as $group) {
            if (! is_array($group)) {
                continue;
            }

            foreach ($group['seller_items'] ?? [] as $item) {
                $price = self::priceFromSellerItem($item);
                if ($price !== null) {
                    $prices[] = $price;
                }
            }
        }

        if ($prices === []) {
            return null;
        }

        return min($prices);
    }

    private static function priceFromSellerItem(mixed $item): ?int
    {
        if (! is_array($item)) {
            return null;
        }

        if (array_key_exists('available', $item) && (int) $item['available'] <= 0) {
            return null;
        }

        $amount = $item['discounted_price'] ?? null;
        if ($amount === null || ! is_numeric($amount) || (float) $amount <= 0) {
            $amount = $item['price'] ?? null;
        }

        if ($amount === null || ! is_numeric($amount)) {
            return null;
        }

        $price = (int) $amount;

        return self::isValidPrice($price) ? $price : null;
    }

    private static function priceFromJsonLd(string $html): ?int
    {
        if (! preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.+?)<\/script>/s', $html, $scriptMatches)) {
            return null;
        }

        foreach ($scriptMatches[1] as $scriptContent) {
            $jsonData = json_decode($scriptContent, true);
            if (! is_array($jsonData) || ($jsonData['@type'] ?? null) !== 'Product') {
                continue;
            }

            $offers = $jsonData['offers'] ?? null;
            if (! is_array($offers)) {
                continue;
            }

            $availability = (string) ($offers['availability'] ?? '');
            if (str_contains($availability, 'OutOfStock')) {
                continue;
            }

            $candidates = [
                $offers['price'] ?? null,
                $offers['lowPrice'] ?? null,
            ];

            if (isset($offers['offers']) && is_array($offers['offers'])) {
                foreach ($offers['offers'] as $offer) {
                    if (is_array($offer)) {
                        $candidates[] = $offer['price'] ?? null;
                    }
                }
            }

            $prices = [];
            foreach ($candidates as $candidate) {
                if ($candidate !== null && is_numeric($candidate) && self::isValidPrice((int) $candidate)) {
                    $prices[] = (int) $candidate;
                }
            }

            if ($prices !== []) {
                return min($prices);
            }
        }

        return null;
    }

    private static function priceFromBuyBox(string $html): ?int
    {
        if (! preg_match('/text-\[19px\][^>]*>([\d,]+)/u', $html, $matches)) {
            return null;
        }

        $price = self::parsePrice($matches[1]);

        return $price !== null && self::isValidPrice($price) ? $price : null;
    }

    private static function parsePrice(string $priceText): ?int
    {
        $normalized = preg_replace('/[,\s]/', '', $priceText);
        $persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $englishDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];
        $normalized = str_replace($persianDigits, $englishDigits, (string) $normalized);

        if (is_numeric($normalized)) {
            return (int) $normalized;
        }

        return null;
    }

    private static function isValidPrice(int $price): bool
    {
        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN;
    }
}
