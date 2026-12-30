<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

/**
 * The price box decides stock: items sold only with a full system are InStock in JSON-LD,
 * but the page shows them as sold out.
 */
class PcKosarPriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 2_000_000_000;

    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = 'toman';

        $logger?->info("Fetching price from pckosar.com: {$url}");

        try {
            $response = Http::withoutVerifying()->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/webp,*/*;q=0.8',
                'Accept-Language' => 'fa-IR,fa;q=0.9,en-US;q=0.8,en;q=0.7',
                'Referer' => 'https://pckosar.com/',
            ])->timeout(20)->get($url);

            if (! $response->successful()) {
                $logger?->warning("HTML request failed with status: {$response->status()}");

                return null;
            }

            $html = $response->body();
            $priceBox = self::priceBox($html);
            $offer = self::offer($html);

            if (self::isOutOfStock($priceBox, $offer)) {
                $logger?->info('PcKosar product is out of stock');

                throw new FetcherOutOfStockException;
            }

            $price = self::priceFromOffer($offer) ?? self::priceFromBox($priceBox);

            if ($price === null) {
                $logger?->warning('Could not find price in HTML content');

                return null;
            }

            $logger?->info("Selected price {$price} from PcKosar product fields");

            return $price;
        } catch (FetcherOutOfStockException $e) {
            throw $e;
        } catch (\Exception $e) {
            $logger?->warning("HTML scraping exception: {$e->getMessage()}");

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private static function isOutOfStock(string $priceBox, array $offer): bool
    {
        return str_contains($priceBox, 'اتمام موجودی')
            || str_contains($priceBox, 'ناموجود')
            || str_contains((string) ($offer['availability'] ?? ''), 'OutOfStock');
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private static function priceFromOffer(array $offer): ?int
    {
        $amount = $offer['price'] ?? null;
        if (! is_numeric($amount)) {
            return null;
        }

        $isRial = strtoupper((string) ($offer['priceCurrency'] ?? 'IRR')) === 'IRR';

        return self::validToman($isRial ? Money::rialToToman((float) $amount) : (float) $amount);
    }

    private static function priceFromBox(string $priceBox): ?int
    {
        $current = preg_replace('/<del\b[^>]*>.*?<\/del>/is', '', $priceBox) ?? $priceBox;
        $text = str_replace(
            ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹', '٬', ','],
            ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9', '', ''],
            strip_tags($current)
        );

        return preg_match('/(\d+)\s*تومان/u', $text, $matches) ? self::validToman((float) $matches[1]) : null;
    }

    private static function priceBox(string $html): string
    {
        return preg_match('/<div\b[^>]*\bid="wrb-product-price"[^>]*>(.*?)<\/div>/is', $html, $matches) ? $matches[1] : '';
    }

    /**
     * @return array<string, mixed>
     */
    private static function offer(string $html): array
    {
        preg_match_all('/<script[^>]*type="application\/ld\+json"[^>]*>(.+?)<\/script>/is', $html, $scripts);

        foreach ($scripts[1] as $script) {
            $data = json_decode($script, true);
            if (is_array($data) && ($data['@type'] ?? null) === 'Product' && is_array($data['offers'] ?? null)) {
                return $data['offers'];
            }
        }

        return [];
    }

    private static function validToman(float $amount): ?int
    {
        $price = (int) round($amount);

        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN ? $price : null;
    }
}
