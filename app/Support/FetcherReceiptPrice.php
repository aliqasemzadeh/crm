<?php

namespace App\Support;

use App\Models\Sepidar\INV\InventoryReceiptItem;
use Illuminate\Support\Facades\Cache;

final class FetcherReceiptPrice
{
    /**
     * Last non-return warehouse receipt fee in rial, keyed by item id.
     *
     * @param  list<int>  $itemIds
     * @return array<int, float>
     */
    public static function lastFeesRial(array $itemIds): array
    {
        $itemIds = array_values(array_unique(array_filter(array_map('intval', $itemIds))));

        if ($itemIds === []) {
            return [];
        }

        $fees = [];
        $missing = [];

        foreach ($itemIds as $itemId) {
            $cached = Cache::get(self::cacheKey($itemId));

            if ($cached === null) {
                $missing[] = $itemId;

                continue;
            }

            if ((float) $cached > 0) {
                $fees[$itemId] = (float) $cached;
            }
        }

        if ($missing === []) {
            return $fees;
        }

        if (Cache::get('fetcher-receipt-sqlsrv-down')) {
            return $fees;
        }

        try {
            $latestIds = InventoryReceiptItem::query()
                ->selectRaw('MAX([InventoryReceiptItemID]) as id')
                ->whereIn('ItemRef', $missing)
                ->whereHas('receipt')
                ->groupBy('ItemRef')
                ->pluck('id');

            $fetched = $latestIds->isEmpty()
                ? collect()
                : InventoryReceiptItem::query()
                    ->whereIn('InventoryReceiptItemID', $latestIds)
                    ->with('item')
                    ->get(['InventoryReceiptItemID', 'ItemRef', 'Fee'])
                    ->mapWithKeys(function (InventoryReceiptItem $row): array {
                        $fee = $row->crmFee();

                        return $fee > 0 ? [(int) $row->ItemRef => $fee] : [];
                    });

            foreach ($missing as $itemId) {
                $fee = (float) ($fetched[$itemId] ?? 0);
                Cache::put(self::cacheKey($itemId), $fee, now()->addMinutes(10));

                if ($fee > 0) {
                    $fees[$itemId] = $fee;
                }
            }
        } catch (\Throwable) {
            Cache::put('fetcher-receipt-sqlsrv-down', true, now()->addMinute());

            return $fees;
        }

        return $fees;
    }

    public static function lastFeeRial(int $itemId): ?float
    {
        return self::lastFeesRial([$itemId])[$itemId] ?? null;
    }

    public static function sepidarUnavailable(): bool
    {
        return (bool) Cache::get('fetcher-receipt-sqlsrv-down');
    }

    private static function cacheKey(int $itemId): string
    {
        return 'fetcher-receipt-fee-vat-'.$itemId;
    }
}
