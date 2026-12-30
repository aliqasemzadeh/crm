<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class FafaitPriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 1_000_000_000;

    public static function fetchPrice(string $url, $logger = null): ?int
    {
        if ($logger) {
            $logger->info("Fetching price from fafait.net: {$url}");
        }

        if ($logger) {
            $logger->info('Trying HTML scraping method...');
        }

        try {
            $price = self::tryHtmlScraping($url, $logger);
        } catch (FetcherOutOfStockException $e) {
            throw $e;
        }

        if ($price) {
            if ($logger) {
                $logger->info("Price found via HTML scraping: {$price}");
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
                'Referer' => 'https://fafait.net/',
            ])->timeout(15)->get($url);

            if ($response->successful()) {
                $html = $response->body();
                if (self::isOutOfStock($html, $url)) {
                    if ($logger) {
                        $logger->info('Fafait product is out of stock');
                    }

                    throw new FetcherOutOfStockException;
                }

                $extracted = self::extractPrice($html, $url);
                if ($extracted !== null) {
                    if ($logger) {
                        $logger->info("Selected price: {$extracted['price']} from source: {$extracted['source']}");
                    }

                    return $extracted['price'];
                }

                if ($logger) {
                    $logger->warning('Could not find price in HTML content');
                }
            } else {
                if ($logger) {
                    $logger->warning("HTML request failed with status: {$response->status()}");
                }
            }
        } catch (FetcherOutOfStockException $e) {
            throw $e;
        } catch (\Exception $e) {
            if ($logger) {
                $logger->warning("HTML scraping exception: {$e->getMessage()}");
            }
        }

        return null;
    }

    private static function isOutOfStock(string $html, string $url): bool
    {
        $sku = self::skuFromUrl($url);

        $variantAvailability = self::availabilityFromMatchingVariant($html, $sku);
        if ($variantAvailability !== null) {
            return $variantAvailability;
        }

        $productAvailability = self::availabilityFromJsonLdProduct($html);
        if ($productAvailability !== null) {
            return $productAvailability;
        }

        $metaAvailability = self::availabilityTextIsOutOfStock(self::metaContent($html, 'product:availability'));
        if ($metaAvailability !== null) {
            return $metaAvailability;
        }

        return self::availabilityTextIsOutOfStock(self::metaContent($html, 'availability')) === true;
    }

    private static function availabilityFromMatchingVariant(string $html, ?string $sku): ?bool
    {
        if ($sku === null || $sku === '') {
            return null;
        }

        foreach (self::jsonLdProducts($html) as $product) {
            $variant = self::matchingVariant($product, $sku);
            if ($variant === null) {
                continue;
            }

            $availability = self::availabilityFromOffer($variant['offers'] ?? null);
            if ($availability !== null) {
                return $availability;
            }
        }

        return null;
    }

    private static function availabilityFromJsonLdProduct(string $html): ?bool
    {
        foreach (self::jsonLdProducts($html) as $product) {
            $availability = self::availabilityFromOffer($product['offers'] ?? null);
            if ($availability !== null) {
                return $availability;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $product
     * @return array<string, mixed>|null
     */
    private static function matchingVariant(array $product, string $sku): ?array
    {
        $variants = $product['hasVariant'] ?? null;
        if (! is_array($variants)) {
            return null;
        }

        $prefix = null;

        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }

            $variantSku = isset($variant['sku']) ? (string) $variant['sku'] : '';
            if ($variantSku === '') {
                continue;
            }

            if ($variantSku === $sku) {
                return $variant;
            }

            if ($prefix === null && (str_starts_with($variantSku, $sku) || str_starts_with($sku, $variantSku))) {
                $prefix = $variant;
            }
        }

        return $prefix;
    }

    private static function availabilityFromOffer(mixed $offers): ?bool
    {
        if (! is_array($offers)) {
            return null;
        }

        if (array_is_list($offers)) {
            foreach ($offers as $offer) {
                $availability = self::availabilityFromOffer($offer);
                if ($availability !== null) {
                    return $availability;
                }
            }

            return null;
        }

        $value = isset($offers['availability']) ? (string) $offers['availability'] : '';
        if ($value === '') {
            return null;
        }

        return str_contains($value, 'OutOfStock');
    }

    private static function availabilityTextIsOutOfStock(?string $availability): ?bool
    {
        if ($availability === null || trim($availability) === '') {
            return null;
        }

        $normalized = strtolower($availability);

        return str_contains($normalized, 'out of stock')
            || str_contains($normalized, 'outofstock')
            || str_contains($normalized, 'out_of_stock');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function jsonLdProducts(string $html): array
    {
        if (! preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.+?)<\/script>/s', $html, $scriptMatches)) {
            return [];
        }

        $products = [];

        foreach ($scriptMatches[1] as $scriptContent) {
            $jsonData = json_decode($scriptContent, true);
            if (! is_array($jsonData)) {
                continue;
            }

            foreach (self::productNodes($jsonData) as $product) {
                $products[] = $product;
            }
        }

        return $products;
    }

    /**
     * @return array{price: int, source: string}|null
     */
    private static function extractPrice(string $html, string $url): ?array
    {
        $sku = self::skuFromUrl($url);

        $metaPrice = self::priceFromMeta($html);
        if ($metaPrice !== null) {
            return ['price' => $metaPrice, 'source' => 'meta-product-price-amount'];
        }

        $jsonLdPrice = self::priceFromJsonLd($html, $sku);
        if ($jsonLdPrice !== null) {
            return ['price' => $jsonLdPrice, 'source' => 'json-ld'];
        }

        $buyBoxPrice = self::priceFromBuyBox($html);
        if ($buyBoxPrice !== null) {
            return ['price' => $buyBoxPrice, 'source' => 'page-product-buy-box'];
        }

        return null;
    }

    private static function priceFromMeta(string $html): ?int
    {
        $amount = self::metaContent($html, 'product:price:amount');
        if ($amount === null || ! is_numeric($amount)) {
            return null;
        }

        $currency = self::metaContent($html, 'product:price:currency') ?? 'IRR';

        return self::normalizeAmount((float) $amount, $currency);
    }

    private static function priceFromJsonLd(string $html, ?string $sku): ?int
    {
        if (! preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.+?)<\/script>/s', $html, $scriptMatches)) {
            return null;
        }

        foreach ($scriptMatches[1] as $scriptContent) {
            $jsonData = json_decode($scriptContent, true);
            if (! is_array($jsonData)) {
                continue;
            }

            foreach (self::productNodes($jsonData) as $product) {
                $variantPrice = self::priceFromMatchingVariant($product, $sku);
                if ($variantPrice !== null) {
                    return $variantPrice;
                }

                $offerPrice = self::priceFromOffer($product['offers'] ?? null);
                if ($offerPrice !== null) {
                    return $offerPrice;
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $product
     */
    private static function priceFromMatchingVariant(array $product, ?string $sku): ?int
    {
        if ($sku === null || $sku === '') {
            return null;
        }

        $variants = $product['hasVariant'] ?? null;
        if (! is_array($variants)) {
            return null;
        }

        $exact = null;
        $prefix = null;

        foreach ($variants as $variant) {
            if (! is_array($variant)) {
                continue;
            }

            $variantSku = isset($variant['sku']) ? (string) $variant['sku'] : '';
            if ($variantSku === '') {
                continue;
            }

            $price = self::priceFromOffer($variant['offers'] ?? null);
            if ($price === null) {
                continue;
            }

            if ($variantSku === $sku) {
                $exact = $price;
                break;
            }

            if ($prefix === null && (str_starts_with($variantSku, $sku) || str_starts_with($sku, $variantSku))) {
                $prefix = $price;
            }
        }

        return $exact ?? $prefix;
    }

    private static function priceFromOffer(mixed $offers): ?int
    {
        if (! is_array($offers)) {
            return null;
        }

        if (array_is_list($offers)) {
            foreach ($offers as $offer) {
                $price = self::priceFromOffer($offer);
                if ($price !== null) {
                    return $price;
                }
            }

            return null;
        }

        $amount = $offers['price'] ?? $offers['lowPrice'] ?? null;
        if ($amount === null || ! is_numeric($amount)) {
            return null;
        }

        $currency = isset($offers['priceCurrency']) ? (string) $offers['priceCurrency'] : 'IRR';

        return self::normalizeAmount((float) $amount, $currency);
    }

    /**
     * @param  array<string, mixed>  $jsonData
     * @return list<array<string, mixed>>
     */
    private static function productNodes(array $jsonData): array
    {
        $nodes = [];

        if (isset($jsonData['@graph']) && is_array($jsonData['@graph'])) {
            foreach ($jsonData['@graph'] as $node) {
                if (is_array($node)) {
                    $nodes = array_merge($nodes, self::productNodes($node));
                }
            }

            return $nodes;
        }

        $type = $jsonData['@type'] ?? null;
        $types = is_array($type) ? $type : [$type];
        if (in_array('Product', $types, true)) {
            $nodes[] = $jsonData;
        }

        return $nodes;
    }

    private static function priceFromBuyBox(string $html): ?int
    {
        $section = self::pageProductSection($html);
        if ($section === null) {
            return null;
        }

        if (! preg_match('/<(?:div|span)[^>]*class=["\'][^"\']*\bprice\b[^"\']*["\'][^>]*>(.*?)<\/(?:div|span)>/su', $section, $matches)) {
            return null;
        }

        return self::parseDisplayedPrice(strip_tags($matches[1]));
    }

    private static function pageProductSection(string $html): ?string
    {
        if (! preg_match('/\bid=["\']pageProduct["\']/', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $start = $matches[0][1];
        $related = preg_match('/\bid=["\']relatedProducts["\']/', $html, $relatedMatches, PREG_OFFSET_CAPTURE, $start)
            ? $relatedMatches[0][1]
            : strlen($html);

        return substr($html, $start, max(0, $related - $start));
    }

    private static function parseDisplayedPrice(string $priceText): ?int
    {
        $normalized = self::normalizeDigits($priceText);
        $isRial = str_contains($normalized, 'ریال');

        if (! preg_match('/(\d{1,3}(?:[٬،,\s]\d{3})+|\d+)/u', $normalized, $matches)) {
            return null;
        }

        $digits = preg_replace('/[^\d]/', '', $matches[1]);
        if ($digits === null || $digits === '') {
            return null;
        }

        return self::normalizeAmount((float) $digits, $isRial ? 'IRR' : 'IRT');
    }

    private static function normalizeAmount(float $amount, string $currency): ?int
    {
        if ($amount <= 0) {
            return null;
        }

        $unit = strtoupper(trim($currency));
        $toman = in_array($unit, ['IRR', 'RIAL', 'ریال'], true)
            ? Money::rialToToman($amount)
            : $amount;

        $price = (int) round($toman);

        return self::isValidToman($price) ? $price : null;
    }

    private static function isValidToman(int $price): bool
    {
        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN;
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

    private static function skuFromUrl(string $url): ?string
    {
        $query = parse_url($url, PHP_URL_QUERY);
        if (! is_string($query) || $query === '') {
            return null;
        }

        parse_str($query, $params);
        $sku = $params['sku'] ?? null;

        return is_string($sku) && $sku !== '' ? $sku : null;
    }

    private static function normalizeDigits(string $value): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value
        );
    }
}
