<?php

namespace App\Services\Sale;

use App\Models\Sale\ItemTorobPriceRule;
use App\Models\Sepidar\INV\Item;
use App\Support\FafaitPriceFetcher;
use App\Support\FetcherOutOfStockException;
use App\Support\Money;
use App\Support\TorobChallengeException;
use App\Support\TorobClient;
use App\Support\TorobPriceCalculator;
use App\Support\TorobProductMatcher;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class TorobPricingService
{
    public function __construct(private readonly TorobClient $torob) {}

    public function ruleFor(int $itemId): ItemTorobPriceRule
    {
        return ItemTorobPriceRule::query()->firstOrCreate(
            ['item_id' => $itemId],
            [
                'own_shop_names' => config('services.torob.own_shop_names', []),
                'status' => ItemTorobPriceRule::STATUS_IDLE,
            ],
        );
    }

    public function refresh(ItemTorobPriceRule $rule, Item $item): ItemTorobPriceRule
    {
        $siteName = $this->siteName($item);

        try {
            if (! filled($rule->torob_product_key)) {
                $query = TorobProductMatcher::searchQuery((string) $item->Title, $siteName);
                $match = TorobProductMatcher::bestMatch((string) $item->Title, $this->torob->search($query), $siteName);

                if ($match === null) {
                    $rule->forceFill([
                        'status' => ItemTorobPriceRule::STATUS_NO_MATCH,
                        'last_error' => null,
                        'last_offers' => [],
                        'last_checked_at' => now(),
                    ])->save();

                    $this->refreshReferencePrices($rule, $item, $siteName);

                    return $rule->refresh();
                }

                $productKey = (string) ($match['random_key'] ?? '');
                $rule->forceFill([
                    'torob_product_key' => $productKey,
                    'torob_title' => (string) ($match['name1'] ?? $match['name2'] ?? ''),
                    'torob_url' => $this->torob->productUrl($productKey),
                    'status' => ItemTorobPriceRule::STATUS_MATCHED,
                ]);
            }

            $offers = $this->torob->sellers((string) $rule->torob_product_key);
            $suggestion = TorobPriceCalculator::suggest(
                $offers,
                $rule->ownShopNames(),
                (int) $rule->min_price_rial,
                (int) $rule->step_amount_rial,
                $rule->max_price_rial !== null ? (int) $rule->max_price_rial : null,
            );

            $rule->forceFill([
                'status' => $suggestion['status'],
                'last_competitor_shop' => $suggestion['selected']['shop_name'] ?? null,
                'last_competitor_price_rial' => $suggestion['selected']['price_rial'] ?? null,
                'last_target_price_rial' => $suggestion['target_rial'],
                'last_offers' => $suggestion['eligible'],
                'last_error' => null,
                'last_checked_at' => now(),
            ])->save();

            $this->refreshReferencePrices($rule, $item, $siteName);
        } catch (TorobChallengeException $exception) {
            $rule->forceFill([
                'status' => ItemTorobPriceRule::STATUS_CHALLENGE,
                'last_error' => $exception->getMessage(),
                'last_checked_at' => now(),
            ])->save();

            $this->refreshReferencePrices($rule, $item, $siteName);
        } catch (Throwable $exception) {
            report($exception);
            $rule->forceFill([
                'status' => ItemTorobPriceRule::STATUS_FETCH_FAILED,
                'last_error' => $exception->getMessage(),
                'last_checked_at' => now(),
            ])->save();
        }

        return $rule->refresh();
    }

    public function recalculate(ItemTorobPriceRule $rule): ItemTorobPriceRule
    {
        $offers = [];

        foreach ($rule->last_offers ?? [] as $offer) {
            if (! is_array($offer)) {
                continue;
            }

            $offers[] = [
                'shop_name' => $offer['shop_name'] ?? '',
                'price' => isset($offer['price_rial']) ? Money::rialToToman($offer['price_rial']) : null,
                'availability' => true,
                'page_url' => $offer['page_url'] ?? null,
            ];
        }

        $suggestion = TorobPriceCalculator::suggest(
            $offers,
            $rule->ownShopNames(),
            (int) $rule->min_price_rial,
            (int) $rule->step_amount_rial,
            $rule->max_price_rial !== null ? (int) $rule->max_price_rial : null,
        );

        $rule->forceFill([
            'status' => $suggestion['status'] === 'no_competitor' && filled($rule->torob_product_key)
                ? ItemTorobPriceRule::STATUS_NO_COMPETITOR
                : $suggestion['status'],
            'last_competitor_shop' => $suggestion['selected']['shop_name'] ?? null,
            'last_competitor_price_rial' => $suggestion['selected']['price_rial'] ?? null,
            'last_target_price_rial' => $suggestion['target_rial'],
            'last_offers' => $suggestion['eligible'] !== [] ? $suggestion['eligible'] : $rule->last_offers,
        ])->save();

        return $rule->refresh();
    }

    private function siteName(Item $item): ?string
    {
        try {
            $name = $item->product()->value('Name');

            return is_string($name) && trim($name) !== '' ? $name : null;
        } catch (Throwable) {
            return null;
        }
    }

    private function refreshReferencePrices(ItemTorobPriceRule $rule, Item $item, ?string $siteName): void
    {
        $rule->forceFill([
            'last_reference_prices' => $this->referenceLookups((string) $item->Title, $siteName),
        ])->save();
    }

    /**
     * @return list<array{source: string, title: string, url: string, price_rial: ?int, status: string}>
     */
    private function referenceLookups(string $itemTitle, ?string $siteName): array
    {
        $query = TorobProductMatcher::searchQuery($itemTitle, $siteName);

        foreach ($this->searchFafait($query) as $hit) {
            $title = $hit['title'];

            if (! TorobProductMatcher::matches($itemTitle, $title, $siteName)) {
                $pageTitle = $this->fafaitPageTitle($hit['url']);
                $title = $pageTitle ?: $title;
            }

            if (! TorobProductMatcher::matches($itemTitle, $title, $siteName)) {
                continue;
            }

            return [$this->readFafait($title, $hit['url'])];
        }

        return [];
    }

    /**
     * @return list<array{title: string, url: string}>
     */
    private function searchFafait(string $query): array
    {
        try {
            $response = Http::withoutVerifying()
                ->timeout(8)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
                    'Accept' => 'text/html',
                ])
                ->get('https://fafait.net/search', ['q' => $query]);

            if (! $response->successful()) {
                return [];
            }

            preg_match_all('/href="(\/product\/[^"]+)"/i', $response->body(), $matches);
            $hits = [];

            foreach (array_unique($matches[1] ?? []) as $path) {
                $hits[] = [
                    'title' => str_replace(['-', '/'], ' ', urldecode($path)),
                    'url' => 'https://fafait.net'.$path,
                ];
            }

            return $hits;
        } catch (Throwable $exception) {
            Log::info('Fafait reference search skipped', ['error' => $exception->getMessage()]);

            return [];
        }
    }

    private function fafaitPageTitle(string $url): ?string
    {
        try {
            $response = Http::withoutVerifying()->timeout(8)->get($url);

            if (! $response->successful()) {
                return null;
            }

            if (preg_match('/<h1[^>]*>(.*?)<\/h1>/is', $response->body(), $matches)) {
                return trim(html_entity_decode(strip_tags($matches[1])));
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    /**
     * @return array{source: string, title: string, url: string, price_rial: ?int, status: string}
     */
    private function readFafait(string $title, string $url): array
    {
        try {
            $amount = FafaitPriceFetcher::fetchPrice($url);

            return [
                'source' => 'فافا',
                'title' => $title,
                'url' => $url,
                'price_rial' => $amount !== null ? (int) Money::tomanToRial($amount) : null,
                'status' => $amount !== null ? 'ok' : 'failed',
            ];
        } catch (FetcherOutOfStockException) {
            return [
                'source' => 'فافا',
                'title' => $title,
                'url' => $url,
                'price_rial' => null,
                'status' => 'out_of_stock',
            ];
        } catch (Throwable) {
            return [
                'source' => 'فافا',
                'title' => $title,
                'url' => $url,
                'price_rial' => null,
                'status' => 'failed',
            ];
        }
    }
}
