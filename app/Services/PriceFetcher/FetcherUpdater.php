<?php

namespace App\Services\PriceFetcher;

use App\Jobs\Notification\BaleSendMessageJob;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Support\FetcherPriceCheck;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetcherUpdater
{
    public const SUPPORTED_FETCHERS = [
        'DigikalaPriceFetcher' => \App\Support\DigikalaPriceFetcher::class,
        'FafaitPriceFetcher' => \App\Support\FafaitPriceFetcher::class,
        'FaterPriceFetcher' => \App\Support\FaterPriceFetcher::class,
        'MarkaziPriceFetcher' => \App\Support\MarkaziPriceFetcher::class,
        'SetareganPriceFetcher' => \App\Support\SetareganPriceFetcher::class,
        'HadishPriceFetcher' => \App\Support\HadishPriceFetcher::class,
        'TechnolifePriceFetcher' => \App\Support\TechnolifePriceFetcher::class,
        'SnappShopPriceFetcher' => \App\Support\SnappShopPriceFetcher::class,
        'WooCommerce' => \App\Support\WooPriceFetcher::class,
    ];

    public function update(ItemPriceFetcher $fetcher): bool
    {
        $now = now();
        $detected = null;
        $amount = null;
        $error = null;
        try {
            $class = self::SUPPORTED_FETCHERS[$fetcher->fetcher] ?? null;
            if (! $class) {
                throw new \RuntimeException('Unsupported fetcher: '.$fetcher->fetcher);
            }
            $logger = Log::channel('single');
            $amount = in_array($class, [\App\Support\DigikalaPriceFetcher::class, \App\Support\WooPriceFetcher::class], true)
                ? $class::fetchPrice($fetcher->link, $logger, $detected)
                : $class::fetchPrice($fetcher->link, $logger);
            if ($amount === null) {
                throw new \RuntimeException('Could not fetch price');
            }
            $check = FetcherPriceCheck::evaluate((int) $amount, $detected, $fetcher->output_unit ?? 'auto', (int) ($fetcher->floor_toman ?? 0));
            if ($check['status'] !== 'قبول') {
                throw new \RuntimeException('Price rejected: '.$check['status']);
            }
            $old = $fetcher->price;
            $fetcher->forceFill([
                'price' => (string) $amount,
                'message' => null,
                'last_attempt_at' => $now,
                'last_success_at' => $now,
                'last_price_change_at' => ($old === null || (string) $old !== (string) $amount) ? $now : $fetcher->last_price_change_at,
                'last_alert_at' => null,
                'last_test' => $check + ['at' => $now->toDateTimeString(), 'previous_price' => $old, 'change' => $old === null ? null : (int) $amount - (int) $old],
            ])->save();
            Cache::forget('item-fetchers-'.$fetcher->item_id);
            return true;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $fetcher->forceFill([
                'message' => $error,
                'last_attempt_at' => $now,
                'last_test' => FetcherPriceCheck::evaluate($amount === null ? null : (int) $amount, $detected, $fetcher->output_unit ?? 'auto', (int) ($fetcher->floor_toman ?? 0)) + ['at' => $now->toDateTimeString(), 'previous_price' => $fetcher->price, 'change' => null],
            ])->save();
            if ($now->diffInHours($fetcher->last_success_at ?? $fetcher->created_at, true) >= 48
                && (! $fetcher->last_alert_at || $fetcher->last_alert_at->lt($now->subHours(24)))) {
                $name = $fetcher->item_id;
                try {
                    $name = \App\Models\Sepidar\INV\Item::query()->where('ItemID', $fetcher->item_id)->value('Title') ?: $name;
                } catch (Throwable) {
                    // Sepidar may be unavailable; the item ID is still actionable.
                }
                BaleSendMessageJob::dispatch("هشدار عدم بروزرسانی قیمت\nکالا: {$name} (ID: {$fetcher->item_id})\nمنبع: {$fetcher->fetcher}\nآخرین قیمت معتبر: ".($fetcher->price ?? 'ندارد')."\nآخرین دریافت موفق: ".($fetcher->last_success_at?->toDateTimeString() ?? 'ندارد')."\nعلت: {$error}", 'crm');
                $fetcher->forceFill(['last_alert_at' => $now])->save();
            }
            Cache::forget('item-fetchers-'.$fetcher->item_id);
            Log::warning('Price fetch failed', ['fetcher_id' => $fetcher->id, 'error' => $error]);
            return false;
        }
    }
}
