<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

final class WooShopHtmlPrice
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 2_000_000_000;

    public static function fetch(string $url, string $referer, string $source, mixed $logger = null): ?int
    {
        if ($logger) {
            $logger->info("Fetching price from {$source}: {$url}");
        }

        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => $referer,
            ])->timeout(20)->get($url);

            if (! $response->successful()) {
                if ($logger) {
                    $logger->warning("HTML request failed with status: {$response->status()}");
                }

                return null;
            }

            $html = $response->body();
            $variations = self::variations($html);

            if (self::isOutOfStock($html, $variations)) {
                if ($logger) {
                    $logger->info($source.' product is out of stock');
                }

                throw new FetcherOutOfStockException;
            }

            $price = self::priceFromJsonLd($html)
                ?? self::priceFromMeta($html)
                ?? self::priceFromTwitter($html)
                ?? self::priceFromVariations($variations)
                ?? self::priceFromYektanet($html)
                ?? self::priceFromBuyBox($html);

            if ($price === null) {
                if ($logger) {
                    $logger->warning('Could not find price in HTML content');
                }

                return null;
            }

            if ($logger) {
                $logger->info("Selected price {$price} from {$source} product fields");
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
     * @param  list<array<string, mixed>>  $variations
     */
    private static function isOutOfStock(string $html, array $variations): bool
    {
        $wrapperClass = self::mainProductClass($html);
        if (is_string($wrapperClass) && preg_match('/\boutofstock\b/', $wrapperClass)) {
            return true;
        }

        $availability = strtolower((string) (self::metaContent($html, 'product:availability') ?? self::metaContent($html, 'og:availability') ?? ''));
        if ($availability !== '' && (str_contains($availability, 'out of stock') || str_contains($availability, 'outofstock'))) {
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

        if ($variations !== []) {
            $inStock = array_filter(
                $variations,
                fn (array $variation): bool => ($variation['is_in_stock'] ?? false) === true
            );

            return $inStock === [];
        }

        return false;
    }

    private static function priceFromJsonLd(string $html): ?int
    {
        foreach (self::productNodesFromHtml($html) as $product) {
            $price = self::priceFromOffer($product['offers'] ?? null);
            if ($price !== null) {
                return $price;
            }
        }

        return null;
    }

    private static function priceFromMeta(string $html): ?int
    {
        $amount = self::metaContent($html, 'product:price:amount');
        if ($amount === null || ! is_numeric($amount)) {
            return null;
        }

        $currency = self::metaContent($html, 'product:price:currency') ?? 'IRT';

        return self::normalizeAmount((float) $amount, $currency);
    }

    private static function priceFromTwitter(string $html): ?int
    {
        $content = self::metaContent($html, 'twitter:data1');
        if ($content === null || ! str_contains($content, 'تومان')) {
            return null;
        }

        return self::parseDisplayedPrice($content);
    }

    /**
     * @param  list<array<string, mixed>>  $variations
     */
    private static function priceFromVariations(array $variations): ?int
    {
        $prices = [];

        foreach ($variations as $variation) {
            if (($variation['is_in_stock'] ?? true) === false) {
                continue;
            }

            $amount = $variation['display_price'] ?? null;
            if (! is_numeric($amount)) {
                continue;
            }

            $price = self::normalizeAmount((float) $amount, 'IRT');
            if ($price !== null) {
                $prices[] = $price;
            }
        }

        return $prices === [] ? null : min($prices);
    }

    private static function priceFromYektanet(string $html): ?int
    {
        if (! preg_match('/window\.yektanetWoo\s*=\s*(\{.*?\});/s', $html, $matches)) {
            return null;
        }

        $data = json_decode($matches[1], true);
        $amount = is_array($data) ? ($data['detail']['price'] ?? null) : null;
        if (! is_numeric($amount)) {
            return null;
        }

        return self::normalizeAmount((float) $amount, 'IRT');
    }

    private static function priceFromBuyBox(string $html): ?int
    {
        $section = self::buyBoxSection($html);
        if ($section === null) {
            return null;
        }

        if (preg_match('/<ins\b[^>]*>(.*?)<\/ins>/is', $section, $matches)) {
            $price = self::parseDisplayedPrice(strip_tags($matches[1]));
            if ($price !== null) {
                return $price;
            }
        }

        $withoutOldPrice = preg_replace('/<del\b[^>]*>.*?<\/del>/is', '', $section) ?? $section;

        if (preg_match('/\bwoocommerce-Price-amount\b[^>]*>(.*?(?:تومان|ریال))/su', $withoutOldPrice, $matches)) {
            return self::parseDisplayedPrice(strip_tags($matches[1]));
        }

        return self::parseDisplayedPrice(strip_tags($withoutOldPrice));
    }

    private static function buyBoxSection(string $html): ?string
    {
        $markers = [
            'wd-single-price',
            'jet-listing-dynamic-field',
            'column-cart',
        ];

        foreach ($markers as $marker) {
            if (! preg_match_all('/\b'.preg_quote($marker, '/').'\b/', $html, $matches, PREG_OFFSET_CAPTURE)) {
                continue;
            }

            foreach ($matches[0] as $match) {
                // Start after the marker's own tag so attribute values are not read as prices.
                $tagEnd = strpos($html, '>', $match[1]);
                if ($tagEnd === false) {
                    continue;
                }

                $section = mb_strcut($html, $tagEnd + 1, 2500, 'UTF-8');
                if (str_contains($section, 'woocommerce-Price-amount') || str_contains($section, 'تومان') || preg_match('/\d{1,3}(?:[٬،,]\d{3})+/', $section)) {
                    return $section;
                }
            }
        }

        $productHtml = self::mainProductHtml($html);
        if ($productHtml !== null && preg_match('/<(?:p|div)[^>]*class=["\'][^"\']*\bprice\b[^"\']*["\'][^>]*>.*?<\/(?:p|div)>/is', $productHtml, $matches)) {
            return $matches[0];
        }

        return null;
    }

    private static function mainProductHtml(string $html): ?string
    {
        $class = self::mainProductClass($html);
        if ($class === null) {
            return $html;
        }

        $offset = strpos($html, $class);
        if ($offset === false) {
            return $html;
        }

        $section = substr($html, $offset);
        foreach (['related products', 'محصولات مرتبط', 'slider-item', 'product-grid-item'] as $endMarker) {
            $end = stripos($section, $endMarker);
            if ($end !== false && $end > 200) {
                $section = substr($section, 0, $end);
                break;
            }
        }

        return $section;
    }

    private static function mainProductClass(string $html): ?string
    {
        if (! preg_match_all('/class=["\']([^"\']*\bproduct type-product\b[^"\']*)["\']/', $html, $matches)) {
            return null;
        }

        foreach ($matches[1] as $class) {
            if (str_contains($class, 'product-grid-item') || str_contains($class, 'slider-item') || str_contains($class, 'wd-product')) {
                continue;
            }

            if (preg_match('/\b(?:instock|outofstock)\b/', $class)) {
                return $class;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function variations(string $html): array
    {
        if (! preg_match_all('/(?:data-product_id=["\'](\d+)["\']\s+)?data-product_variations=(["\'])(.*?)\2/s', $html, $forms, PREG_SET_ORDER)) {
            return [];
        }

        $mainProductId = preg_match('/<body\b[^>]*\bpostid-(\d+)\b/i', $html, $body) ? $body[1] : null;

        foreach ($forms as $form) {
            // Related product cards can carry their own variation form.
            if ($mainProductId !== null && $form[1] !== '' && $form[1] !== $mainProductId) {
                continue;
            }

            $variations = json_decode(html_entity_decode($form[3], ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);

            return is_array($variations) ? array_values(array_filter($variations, 'is_array')) : [];
        }

        return [];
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
            if (is_array($jsonData)) {
                $nodes = array_merge($nodes, self::productNodes($jsonData));
            }
        }

        return $nodes;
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
        $currency = isset($offers['priceCurrency']) ? (string) $offers['priceCurrency'] : 'IRR';

        if (($amount === null || ! is_numeric($amount)) && isset($offers['priceSpecification'])) {
            $spec = $offers['priceSpecification'];
            $spec = is_array($spec) && array_is_list($spec) ? ($spec[0] ?? null) : $spec;
            if (is_array($spec)) {
                $amount = $spec['price'] ?? null;
                $currency = isset($spec['priceCurrency']) ? (string) $spec['priceCurrency'] : $currency;
            }
        }

        if ($amount === null || ! is_numeric($amount)) {
            return null;
        }

        return self::normalizeAmount((float) $amount, $currency);
    }

    private static function parseDisplayedPrice(string $priceText): ?int
    {
        $normalized = self::normalizeDigits(html_entity_decode($priceText, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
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

    private static function normalizeDigits(string $value): string
    {
        return str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '0', '1', '2', '3', '4', '5', '6', '7', '8', '9'],
            $value
        );
    }
}
