<?php

namespace App\Services\Sale;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\Sale\ItemTorobPriceRule;
use App\Models\Sepidar\INV\Item;
use App\Services\PriceFetcher\FetcherUpdater;
use App\Support\FetcherOutOfStockException;
use App\Support\Money;
use App\Support\TorobChallengeException;
use App\Support\TorobClient;
use App\Support\TorobPriceCalculator;
use App\Support\TorobProductMatcher;
use RuntimeException;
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

    public function assignTorobUrl(ItemTorobPriceRule $rule, string $url): ItemTorobPriceRule
    {
        $url = trim($url);

        if ($url === '') {
            $rule->forceFill([
                'torob_url' => null,
                'torob_product_key' => null,
                'torob_title' => null,
                'last_competitor_shop' => null,
                'last_competitor_price_rial' => null,
                'last_target_price_rial' => null,
                'last_offers' => [],
                'status' => ItemTorobPriceRule::STATUS_IDLE,
                'last_error' => null,
            ])->save();

            return $rule->refresh();
        }

        $productKey = $this->torob->extractProductKey($url);
        $urlChanged = $rule->torob_product_key !== $productKey;

        $rule->forceFill([
            'torob_url' => $this->torob->productUrl($productKey),
            'torob_product_key' => $productKey,
            'torob_title' => $urlChanged ? null : $rule->torob_title,
            'last_offers' => $urlChanged ? [] : $rule->last_offers,
            'last_competitor_shop' => $urlChanged ? null : $rule->last_competitor_shop,
            'last_competitor_price_rial' => $urlChanged ? null : $rule->last_competitor_price_rial,
            'last_target_price_rial' => $urlChanged ? null : $rule->last_target_price_rial,
            'status' => $urlChanged ? ItemTorobPriceRule::STATUS_IDLE : $rule->status,
        ])->save();

        return $rule->refresh();
    }

    public function refresh(ItemTorobPriceRule $rule, Item $item): ItemTorobPriceRule
    {
        $siteName = $this->siteName($item);

        try {
            if (! filled($rule->torob_product_key)) {
                throw new RuntimeException('torob_url_required');
            }

            $offers = $this->torob->sellers((string) $rule->torob_product_key);
            $torobTitle = $this->offerTitle($offers);

            if ($torobTitle !== '' && ! TorobProductMatcher::matches((string) $item->Title, $torobTitle, $siteName)) {
                $rule->forceFill([
                    'torob_title' => $torobTitle,
                    'status' => ItemTorobPriceRule::STATUS_NO_MATCH,
                    'last_competitor_shop' => null,
                    'last_competitor_price_rial' => null,
                    'last_target_price_rial' => null,
                    'last_offers' => [],
                    'last_error' => null,
                    'last_checked_at' => now(),
                ])->save();

                $this->refreshReferencePrices($rule, $item);

                return $rule->refresh();
            }

            $suggestion = TorobPriceCalculator::suggest(
                $offers,
                $rule->ownShopNames(),
                (int) $rule->min_price_rial,
                (int) $rule->step_amount_rial,
                $rule->max_price_rial !== null ? (int) $rule->max_price_rial : null,
            );

            $rule->forceFill([
                'torob_title' => $torobTitle !== '' ? $torobTitle : $rule->torob_title,
                'status' => $suggestion['status'],
                'last_competitor_shop' => $suggestion['selected']['shop_name'] ?? null,
                'last_competitor_price_rial' => $suggestion['selected']['price_rial'] ?? null,
                'last_target_price_rial' => $suggestion['target_rial'],
                'last_offers' => $suggestion['eligible'],
                'last_error' => null,
                'last_checked_at' => now(),
            ])->save();

            $this->refreshReferencePrices($rule, $item);
        } catch (TorobChallengeException $exception) {
            $rule->forceFill([
                'status' => ItemTorobPriceRule::STATUS_CHALLENGE,
                'last_error' => $exception->getMessage(),
                'last_checked_at' => now(),
            ])->save();

            $this->refreshReferencePrices($rule, $item);
        } catch (Throwable $exception) {
            if ($exception->getMessage() !== 'torob_url_required') {
                report($exception);
            }

            $rule->forceFill([
                'status' => $exception->getMessage() === 'torob_url_required'
                    ? ItemTorobPriceRule::STATUS_IDLE
                    : ItemTorobPriceRule::STATUS_FETCH_FAILED,
                'last_error' => $exception->getMessage() === 'torob_url_required'
                    ? null
                    : $exception->getMessage(),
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

    /**
     * @param  list<array<string, mixed>>  $offers
     */
    private function offerTitle(array $offers): string
    {
        foreach ($offers as $offer) {
            $title = trim((string) ($offer['name1'] ?? $offer['name2'] ?? ''));

            if ($title !== '') {
                return $title;
            }
        }

        return '';
    }

    private function refreshReferencePrices(ItemTorobPriceRule $rule, Item $item): void
    {
        $rule->forceFill([
            'last_reference_prices' => $this->referenceLookups($item),
        ])->save();
    }

    /**
     * @return list<array{source: string, title: string, url: string, price_rial: ?int, status: string}>
     */
    private function referenceLookups(Item $item): array
    {
        $references = [];

        try {
            $fetchers = ItemPriceFetcher::query()
                ->where('item_id', $item->ItemID)
                ->get();
        } catch (Throwable) {
            return [];
        }

        foreach ($fetchers as $fetcher) {
            if ($fetcher->fetcher === 'SetareganPriceFetcher' || TorobPriceCalculator::isOwnStoreUrl((string) $fetcher->link)) {
                continue;
            }

            $class = FetcherUpdater::SUPPORTED_FETCHERS[$fetcher->fetcher] ?? null;

            if (! is_string($class) || ! method_exists($class, 'fetchPrice')) {
                continue;
            }

            $references[] = $this->readFetcher($fetcher, $class);
        }

        return $references;
    }

    /**
     * @param  class-string  $class
     * @return array{source: string, title: string, url: string, price_rial: ?int, status: string}
     */
    private function readFetcher(ItemPriceFetcher $fetcher, string $class): array
    {
        $title = (string) ($fetcher->base_domain ?: $fetcher->fetcher);
        $url = (string) $fetcher->link;

        try {
            $amount = $class::fetchPrice($url);

            return [
                'source' => $title,
                'title' => $title,
                'url' => $url,
                'price_rial' => $amount !== null ? (int) Money::tomanToRial($amount) : null,
                'status' => $amount !== null ? 'ok' : 'failed',
            ];
        } catch (FetcherOutOfStockException) {
            return [
                'source' => $title,
                'title' => $title,
                'url' => $url,
                'price_rial' => null,
                'status' => 'out_of_stock',
            ];
        } catch (Throwable) {
            return [
                'source' => $title,
                'title' => $title,
                'url' => $url,
                'price_rial' => null,
                'status' => 'failed',
            ];
        }
    }
}
