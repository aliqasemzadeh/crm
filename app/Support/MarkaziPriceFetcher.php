<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class MarkaziPriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 2_000_000_000;

    public static function fetchPrice(string $url, $logger = null): ?int
    {
        if ($logger) {
            $logger->info("Fetching price from: {$url}");
        }

        $product = self::productFromApi($url, $logger) ?? self::productFromHtml($url, $logger);

        if ($product === null) {
            if ($logger) {
                $logger->warning('All methods failed to fetch price');
            }

            return null;
        }

        if (self::isOutOfStock($product)) {
            if ($logger) {
                $logger->info('Markazi product is out of stock');
            }

            throw new FetcherOutOfStockException;
        }

        $price = self::priceFromProduct($product);
        if ($price !== null) {
            if ($logger) {
                $logger->info("Price found: {$price}");
            }

            return $price;
        }

        if ($logger) {
            $logger->warning('All methods failed to fetch price');
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function productFromApi(string $url, $logger = null): ?array
    {
        $slug = self::slugFromUrl($url);
        if ($slug === null) {
            if ($logger) {
                $logger->warning('Could not extract Markazi product slug from URL');
            }

            return null;
        }

        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'application/json',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => 'https://www.markazi.co/',
            ])->timeout(15)->get('https://api.markazi.co/api/Shopping/Product/'.rawurlencode($slug));

            if (! $response->successful()) {
                if ($logger) {
                    $logger->warning("Markazi API request failed with status: {$response->status()}");
                }

                return null;
            }

            $data = $response->json();
            if (! is_array($data) || ! isset($data['_id'])) {
                if ($logger) {
                    $logger->warning('Markazi API returned unexpected product data');
                }

                return null;
            }

            return $data;
        } catch (\Exception $e) {
            if ($logger) {
                $logger->warning("Markazi API exception: {$e->getMessage()}");
            }

            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function productFromHtml(string $url, $logger = null): ?array
    {
        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => 'https://www.markazi.co/',
            ])->timeout(15)->get($url);

            if (! $response->successful()) {
                if ($logger) {
                    $logger->warning("HTML request failed with status: {$response->status()}");
                }

                return null;
            }

            return self::productFromTransferState($response->body());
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
    private static function productFromTransferState(string $html): ?array
    {
        if (! preg_match('/<script[^>]*id=["\']my-app-state["\'][^>]*>(.*?)<\/script>/is', $html, $matches)) {
            return null;
        }

        $decoded = str_replace(
            ['&q;', '&a;', '&s;', '&l;', '&g;'],
            ['"', '&', "'", '<', '>'],
            $matches[1]
        );
        $decoded = html_entity_decode($decoded, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $state = json_decode($decoded, true);

        if (! is_array($state)) {
            return null;
        }

        foreach ($state as $key => $payload) {
            if (! is_string($key) || ! str_contains($key, '/api/Shopping/Product/')) {
                continue;
            }

            $body = is_array($payload) ? ($payload['body'] ?? null) : null;
            if (is_array($body) && isset($body['_id'])) {
                return $body;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private static function isOutOfStock(array $product): bool
    {
        if (($product['isMojood'] ?? null) === false) {
            return true;
        }

        $key = strtolower((string) ($product['mojoodiKey'] ?? ''));

        return in_array($key, ['not-available', 'namojood', 'unavailable'], true);
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private static function priceFromProduct(array $product): ?int
    {
        $offerActive = (bool) ($product['offerActive'] ?? false);
        $candidates = [];

        if ($offerActive) {
            $candidates[] = $product['offerPrice'] ?? null;
        }

        $candidates[] = $product['finalPrice'] ?? null;
        $candidates[] = $product['price1'] ?? null;

        foreach ($candidates as $candidate) {
            if (! is_numeric($candidate)) {
                continue;
            }

            $price = (int) $candidate;
            if (self::isValidPrice($price)) {
                return $price;
            }
        }

        return null;
    }

    private static function slugFromUrl(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (! is_string($path) || $path === '') {
            return null;
        }

        if (! preg_match('#/product/([^/]+)/?$#', rawurldecode($path), $matches)
            && ! preg_match('#/product/([^/]+)#', $path, $matches)) {
            return null;
        }

        $slug = trim(rawurldecode($matches[1]));

        return $slug !== '' ? $slug : null;
    }

    private static function isValidPrice(int $price): bool
    {
        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN;
    }
}
