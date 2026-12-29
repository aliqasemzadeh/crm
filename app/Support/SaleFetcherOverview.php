<?php

namespace App\Support;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Models\Sepidar\INV\Item;
use Illuminate\Support\Collection;

final class SaleFetcherOverview
{
    public const BUCKET_OK = 'ok';

    public const BUCKET_ERROR = 'error';

    public const BUCKET_OUT_OF_STOCK = 'out_of_stock';

    /**
     * @return Collection<int, ItemPriceFetcher>
     */
    public static function rows(
        string $bucket,
        string $search = '',
        string $fetcherFilter = '',
        string $unitFilter = '',
        string $issueFilter = 'all',
    ): Collection {
        $search = trim($search);

        $rows = ItemPriceFetcher::query()
            ->when($fetcherFilter !== '', fn ($query) => $query->where('fetcher', $fetcherFilter))
            ->when($unitFilter !== '', fn ($query) => $query->where('output_unit', $unitFilter))
            ->when($search !== '', function ($query) use ($search): void {
                $itemIds = self::matchingItemIds($search);

                $query->where(function ($inner) use ($search, $itemIds): void {
                    $inner->where('fetcher', 'like', '%'.$search.'%')
                        ->orWhere('link', 'like', '%'.$search.'%')
                        ->orWhere('message', 'like', '%'.$search.'%');

                    if (ctype_digit($search)) {
                        $inner->orWhere('item_id', (int) $search);
                    }

                    if ($itemIds !== []) {
                        $inner->orWhereIn('item_id', $itemIds);
                    }
                });
            })
            ->orderByDesc('last_attempt_at')
            ->orderByDesc('id')
            ->get();

        $fees = FetcherReceiptPrice::lastFeesRial($rows->pluck('item_id')->all());

        return $rows
            ->map(function (ItemPriceFetcher $fetcher) use ($fees): ItemPriceFetcher {
                $fetcher->setAttribute('issue_state', FetcherPriceCheck::issueState(
                    $fetcher->message,
                    $fetcher->price,
                    $fetcher->last_test,
                    $fees[(int) $fetcher->item_id] ?? null
                ));

                return $fetcher;
            })
            ->filter(function (ItemPriceFetcher $fetcher) use ($bucket, $issueFilter): bool {
                $state = $fetcher->issue_state ?? [];
                $rowBucket = FetcherPriceCheck::listBucket($state);

                if ($rowBucket !== $bucket) {
                    return false;
                }

                if ($bucket !== self::BUCKET_ERROR) {
                    return true;
                }

                return match ($issueFilter) {
                    'error' => (bool) ($state['error'] ?? false),
                    'gap' => (bool) ($state['gap'] ?? false),
                    default => true,
                };
            })
            ->values();
    }

    /**
     * @return list<int>
     */
    public static function matchingItemIds(string $search): array
    {
        if (FetcherReceiptPrice::sepidarUnavailable()) {
            return [];
        }

        try {
            return Item::query()
                ->where(function ($query) use ($search): void {
                    $query->where('Code', 'like', '%'.$search.'%')
                        ->orWhere('Title', 'like', '%'.$search.'%')
                        ->orWhere('IranCode', 'like', '%'.$search.'%');
                })
                ->limit(500)
                ->pluck('ItemID')
                ->map(fn ($id) => (int) $id)
                ->all();
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * @param  list<int|string>  $ids
     * @return Collection<int, Item>
     */
    public static function itemsById(array $ids): Collection
    {
        $ids = collect($ids)->filter()->unique()->values();

        if ($ids->isEmpty() || FetcherReceiptPrice::sepidarUnavailable()) {
            return collect();
        }

        try {
            return Item::query()
                ->whereIn('ItemID', $ids)
                ->get(['ItemID', 'Code', 'Title', 'IranCode'])
                ->keyBy(fn (Item $item) => (int) $item->ItemID);
        } catch (\Throwable) {
            return collect();
        }
    }
}
