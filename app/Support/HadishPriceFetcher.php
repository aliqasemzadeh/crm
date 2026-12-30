<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;

class HadishPriceFetcher
{
    private const MIN_TOMAN = 1000;

    private const MAX_TOMAN = 1_000_000_000;

    public static function fetchPrice(string $url, $logger = null, ?string &$unit = null): ?int
    {
        $unit = null;

        if ($logger) {
            $logger->info("Fetching price from Hadish: {$url}");
        }

        if ($logger) {
            $logger->info('Trying HTML scraping method...');
        }

        $price = self::tryHtmlScraping($url, $logger);

        if ($price) {
            $unit = 'toman';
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
                'Referer' => 'https://www.ehadish.com/',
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
                    $logger->info('Hadish product is out of stock');
                }

                throw new FetcherOutOfStockException;
            }

            $price = self::priceFromFinalPrice($html)
                ?? self::priceFromBuyBox($html)
                ?? self::priceFromJsonLd($html);

            if ($price === null) {
                if ($logger) {
                    $logger->warning('Could not find price in HTML content');
                }

                return null;
            }

            if ($logger) {
                $logger->info("Selected price {$price} from Hadish product fields");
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
        if (preg_match('/"availability"\s*:\s*"[^"]*OutOfStock"/i', $html)) {
            return true;
        }

        if (str_contains($html, 'btn-awareme')) {
            return true;
        }

        $finalPrice = self::rawFinalPrice($html);

        return $finalPrice === 0 && self::buyBoxSection($html) === null;
    }

    private static function priceFromFinalPrice(string $html): ?int
    {
        $price = self::rawFinalPrice($html);

        return $price !== null && self::isValidPrice($price) ? $price : null;
    }

    private static function rawFinalPrice(string $html): ?int
    {
        if (preg_match('/\bid=["\']?FinalPrice["\']?[^>]*>\s*(\d+)\s*</i', $html, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private static function priceFromBuyBox(string $html): ?int
    {
        $section = self::buyBoxSection($html);
        if ($section === null) {
            return null;
        }

        if (preg_match('/\bid=["\']?minPrice["\']?[^>]*\bvalue=["\']?(\d+)/i', $section, $matches)
            || preg_match('/\bvalue=["\']?(\d+)["\']?[^>]*\bid=["\']?minPrice["\']?/i', $section, $matches)) {
            $price = (int) $matches[1];
            if (self::isValidPrice($price)) {
                return $price;
            }
        }

        if (preg_match('/<(?:div|span)[^>]*(?:class=["\']?[^"\'>]*\bbx-price\b[^"\'>]*["\']?|class=bx-price)[^>]*>(.*?)<\/(?:div|span)>/is', $section, $matches)) {
            $price = self::parsePersianPrice(strip_tags($matches[1]));
            if ($price !== null && self::isValidPrice($price)) {
                return $price;
            }
        }

        return null;
    }

    private static function buyBoxSection(string $html): ?string
    {
        if (! preg_match('/\bid=["\']?Price_Div["\']?/i', $html, $matches, PREG_OFFSET_CAPTURE)) {
            return null;
        }

        $start = $matches[0][1];
        $section = substr($html, $start, 2500);

        if (! preg_match('/\d/', $section)) {
            return null;
        }

        return $section;
    }

    private static function priceFromJsonLd(string $html): ?int
    {
        if (! preg_match_all('/<script[^>]*type=["\']?application\/ld\+json["\']?[^>]*>(.+?)<\/script>/is', $html, $scriptMatches)) {
            return null;
        }

        foreach ($scriptMatches[1] as $scriptContent) {
            $jsonData = json_decode($scriptContent, true);
            if (! is_array($jsonData)) {
                continue;
            }

            $type = $jsonData['@type'] ?? null;
            $types = is_array($type) ? $type : [$type];
            if (! in_array('Product', $types, true)) {
                continue;
            }

            $offers = $jsonData['offers'] ?? null;
            if (! is_array($offers)) {
                continue;
            }

            $offer = array_is_list($offers) ? ($offers[0] ?? null) : $offers;
            if (! is_array($offer)) {
                continue;
            }

            $amount = $offer['price'] ?? null;
            if ($amount === null || ! is_numeric($amount)) {
                continue;
            }

            $currency = isset($offer['priceCurrency']) ? (string) $offer['priceCurrency'] : 'IRR';
            $price = self::normalizeAmount((float) $amount, $currency);
            if ($price !== null) {
                return $price;
            }
        }

        return null;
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

        return self::isValidPrice($price) ? $price : null;
    }

    private static function parsePersianPrice(string $priceText): ?int
    {
        $persianDigits = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];
        $englishDigits = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

        $normalized = str_replace($persianDigits, $englishDigits, $priceText);
        $normalized = preg_replace('/[تومان|ریال|Toman|Rial|\$|€|£]/ui', '', $normalized);
        $normalized = preg_replace('/[,\s٬،]/u', '', $normalized);

        if (preg_match('/(\d+)/', $normalized, $matches)) {
            return (int) $matches[1];
        }

        return null;
    }

    private static function isValidPrice(int $price): bool
    {
        return $price >= self::MIN_TOMAN && $price <= self::MAX_TOMAN;
    }
}
