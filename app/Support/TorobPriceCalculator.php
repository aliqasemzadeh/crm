<?php

namespace App\Support;

final class TorobPriceCalculator
{
    /**
     * @param  list<array<string, mixed>>  $offers
     * @param  list<string>  $ownShopNames
     * @return array{
     *     eligible: list<array{rank: int, shop_name: string, price_rial: int, page_url: ?string}>,
     *     selected: ?array{rank: int, shop_name: string, price_rial: int, page_url: ?string},
     *     skipped_below_floor: list<array{rank: int, shop_name: string, price_rial: int, candidate_rial: int}>,
     *     target_rial: ?int,
     *     status: string,
     *     reason: string
     * }
     */
    public static function suggest(array $offers, array $ownShopNames, int $minPriceRial, int $stepAmountRial, ?int $maxPriceRial = null): array
    {
        $excluded = collect($ownShopNames)
            ->filter(fn ($name): bool => is_string($name) && trim($name) !== '')
            ->map(fn (string $name): string => self::normalizeShopName($name))
            ->unique()
            ->all();

        $eligible = collect($offers)
            ->map(function (array $offer): ?array {
                $priceToman = self::numericPrice($offer['price'] ?? null);
                $shopName = trim((string) ($offer['shop_name'] ?? ''));
                $available = ($offer['availability'] ?? false) === true || ($offer['availability'] ?? null) === 1;

                if (! $available || $priceToman === null || $priceToman <= 0 || $shopName === '' || self::isInstallmentOnly($offer)) {
                    return null;
                }

                if (self::isOwnStoreUrl((string) ($offer['page_url'] ?? $offer['shop_url'] ?? ''))) {
                    return null;
                }

                return [
                    'shop_name' => $shopName,
                    'price_rial' => (int) Money::tomanToRial($priceToman),
                    'page_url' => self::offerUrl($offer),
                ];
            })
            ->filter()
            ->filter(fn (array $offer): bool => ! in_array(self::normalizeShopName($offer['shop_name']), $excluded, true))
            ->sortBy('price_rial')
            ->values()
            ->map(fn (array $offer, int $index): array => $offer + ['rank' => $index + 1])
            ->all();

        if ($eligible === []) {
            return [
                'eligible' => [],
                'selected' => null,
                'skipped_below_floor' => [],
                'target_rial' => null,
                'status' => 'no_competitor',
                'reason' => 'no_competitor',
            ];
        }

        $skipped = [];

        foreach ($eligible as $offer) {
            $candidate = $offer['price_rial'] - $stepAmountRial;

            if ($candidate >= $minPriceRial) {
                $target = $maxPriceRial !== null ? min($candidate, $maxPriceRial) : $candidate;

                return [
                    'eligible' => $eligible,
                    'selected' => $offer,
                    'skipped_below_floor' => $skipped,
                    'target_rial' => max(0, $target),
                    'status' => 'ready',
                    'reason' => $skipped === [] ? 'first_eligible' : 'skipped_below_floor',
                ];
            }

            $skipped[] = [
                'rank' => $offer['rank'],
                'shop_name' => $offer['shop_name'],
                'price_rial' => $offer['price_rial'],
                'candidate_rial' => $candidate,
            ];
        }

        return [
            'eligible' => $eligible,
            'selected' => $eligible[0],
            'skipped_below_floor' => $skipped,
            'target_rial' => null,
            'status' => 'floor_reached',
            'reason' => 'all_below_floor',
        ];
    }

    public static function normalizeShopName(string $name): string
    {
        return TorobProductMatcher::normalize($name);
    }

    public static function isOwnStoreUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return false;
        }

        $host = str_starts_with($host, 'www.') ? substr($host, 4) : $host;

        return $host === 'setaregan.co';
    }

    private static function numericPrice(mixed $price): ?int
    {
        if (is_int($price)) {
            return $price;
        }

        if (is_float($price) || (is_string($price) && is_numeric($price))) {
            return (int) $price;
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private static function isInstallmentOnly(array $offer): bool
    {
        $mode = strtolower((string) ($offer['price_text_mode'] ?? ''));
        $buttonText = (string) ($offer['button_text'] ?? '');

        return in_array($mode, ['installment', 'bnpl'], true)
            || str_contains($buttonText, 'قسطی');
    }

    /**
     * @param  array<string, mixed>  $offer
     */
    private static function offerUrl(array $offer): ?string
    {
        foreach (['page_url', 'shop_url', 'url'] as $key) {
            $url = $offer[$key] ?? null;

            if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL)) {
                return $url;
            }
        }

        return null;
    }
}
