<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * Jalbo runs on Shopfa. Each warranty option is a separate variant with its own price.
 * The cheapest in-stock option is used, unless the link has ?variant=ID.
 */
class JalboPriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 2_000_000_000;

    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        $logger?->info("Fetching price from jalbo.net: {$url}");

        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => 'https://jalbo.net/',
            ])->timeout(20)->get($url);

            if (! $response->successful()) {
                $logger?->warning("HTML request failed with status: {$response->status()}");

                return null;
            }

            $html = $response->body();
            $offers = self::offers($html, self::variantId($url));

            if (self::isOutOfStock($html, $offers)) {
                $logger?->info('Jalbo product is out of stock');

                throw new FetcherOutOfStockException;
            }

            $price = self::priceFromOffers($offers ?? [])
                ?? self::priceFromMeta($html)
                ?? self::priceFromBuyBox($html);

            if ($price === null) {
                $logger?->warning('Could not find price in HTML content');

                return null;
            }

            $logger?->info("Selected price {$price} from Jalbo product fields");

            return $price;
        } catch (FetcherOutOfStockException $e) {
            throw $e;
        } catch (\Exception $e) {
            $logger?->warning("HTML scraping exception: {$e->getMessage()}");

            return null;
        }
    }

    /**
     * @param  list<array<string, mixed>>|null  $offers
     */
    private static function isOutOfStock(string $html, ?array $offers): bool
    {
        $availability = str_replace(' ', '', strtolower(self::metaContent($html, 'product:availability') ?? ''));
        if (in_array($availability, ['oos', 'outofstock'], true)) {
            return true;
        }

        // Null means the page has no structured offers, so they say nothing about stock.
        return $offers !== null && array_filter($offers, self::isAvailable(...)) === [];
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private static function isAvailable(array $offer): bool
    {
        return ! str_contains((string) ($offer['availability'] ?? ''), 'OutOfStock');
    }

    /**
     * @param  list<array<string, mixed>>  $offers
     */
    private static function priceFromOffers(array $offers): ?int
    {
        $prices = [];

        foreach (array_filter($offers, self::isAvailable(...)) as $offer) {
            $price = self::toToman($offer['price'] ?? null, (string) ($offer['priceCurrency'] ?? 'IRR'));
            if ($price !== null) {
                $prices[] = $price;
            }
        }

        return $prices === [] ? null : min($prices);
    }

    private static function priceFromMeta(string $html): ?int
    {
        return self::toToman(
            self::metaContent($html, 'product:price:amount'),
            self::metaContent($html, 'product:price:currency') ?? 'IRR'
        );
    }

    private static function priceFromBuyBox(string $html): ?int
    {
        if (! preg_match('/<span\b[^>]*\bid=["\']ProductPrice["\'][^>]*\bdata-price=["\'](\d+)["\']/i', $html, $matches)) {
            return null;
        }

        return self::toToman($matches[1], 'IRT');
    }

    /**
     * Offers of the main product, limited to one variant when the link asks for it.
     *
     * @return list<array<string, mixed>>|null
     */
    private static function offers(string $html, ?string $variantId): ?array
    {
        if (! preg_match_all('/<script[^>]*type=["\']application\/ld\+json["\'][^>]*>(.+?)<\/script>/is', $html, $scripts)) {
            return null;
        }

        foreach ($scripts[1] as $script) {
            $data = json_decode($script, true);
            if (! is_array($data)) {
                continue;
            }

            foreach (array_is_list($data) ? $data : [$data] as $node) {
                $type = is_array($node) ? ($node['@type'] ?? null) : null;

                if ($type === 'Product' && is_array($node['offers'] ?? null)) {
                    return [$node['offers']];
                }

                if ($type === 'ProductGroup' && is_array($node['hasVariant'] ?? null)) {
                    $variants = array_filter(
                        $node['hasVariant'],
                        fn (mixed $variant): bool => is_array($variant)
                            && is_array($variant['offers'] ?? null)
                            && ($variantId === null || (string) ($variant['sku'] ?? '') === $variantId)
                    );

                    return array_values(array_column($variants, 'offers'));
                }
            }
        }

        return null;
    }

    private static function variantId(string $url): ?string
    {
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $variant = $query['variant'] ?? null;

        return is_string($variant) && ctype_digit($variant) ? $variant : null;
    }

    private static function toToman(mixed $amount, string $currency): ?int
    {
        if (! is_numeric($amount)) {
            return null;
        }

        $toman = strtoupper(trim($currency)) === 'IRR' ? Money::rialToToman((float) $amount) : (float) $amount;
        $price = (int) round($toman);

        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN ? $price : null;
    }

    private static function metaContent(string $html, string $property): ?string
    {
        return preg_match('/<meta\b[^>]*\bproperty=["\']'.preg_quote($property, '/').'["\'][^>]*\bcontent=["\']([^"\']*)["\']/i', $html, $matches)
            ? $matches[1]
            : null;
    }
}
