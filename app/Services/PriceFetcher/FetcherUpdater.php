<?php

namespace App\Services\PriceFetcher;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Support\DigikalaPriceFetcher;
use App\Support\EtechShopPriceFetcher;
use App\Support\FafaitPriceFetcher;
use App\Support\FaterPriceFetcher;
use App\Support\FetcherOutOfStockException;
use App\Support\FetcherPriceCheck;
use App\Support\FetcherReceiptPrice;
use App\Support\FeyzComputerPriceFetcher;
use App\Support\HadishPriceFetcher;
use App\Support\JalboPriceFetcher;
use App\Support\MarkaziPriceFetcher;
use App\Support\MytisfoonPriceFetcher;
use App\Support\PcKosarPriceFetcher;
use App\Support\PskMarketPriceFetcher;
use App\Support\SamanPcPriceFetcher;
use App\Support\SelePriceFetcher;
use App\Support\SetareganPriceFetcher;
use App\Support\SnappShopPriceFetcher;
use App\Support\TechnolifePriceFetcher;
use App\Support\TechnosunPriceFetcher;
use App\Support\WooPriceFetcher;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class FetcherUpdater
{
    public const SUPPORTED_FETCHERS = [
        'DigikalaPriceFetcher' => DigikalaPriceFetcher::class,
        'FafaitPriceFetcher' => FafaitPriceFetcher::class,
        'FaterPriceFetcher' => FaterPriceFetcher::class,
        'MarkaziPriceFetcher' => MarkaziPriceFetcher::class,
        'SetareganPriceFetcher' => SetareganPriceFetcher::class,
        'HadishPriceFetcher' => HadishPriceFetcher::class,
        'TechnolifePriceFetcher' => TechnolifePriceFetcher::class,
        'SnappShopPriceFetcher' => SnappShopPriceFetcher::class,
        'SelePriceFetcher' => SelePriceFetcher::class,
        'MytisfoonPriceFetcher' => MytisfoonPriceFetcher::class,
        'SamanPcPriceFetcher' => SamanPcPriceFetcher::class,
        'FeyzComputerPriceFetcher' => FeyzComputerPriceFetcher::class,
        'EtechShopPriceFetcher' => EtechShopPriceFetcher::class,
        'TechnosunPriceFetcher' => TechnosunPriceFetcher::class,
        'JalboPriceFetcher' => JalboPriceFetcher::class,
        'PcKosarPriceFetcher' => PcKosarPriceFetcher::class,
        'PskMarketPriceFetcher' => PskMarketPriceFetcher::class,
        'WooCommerce' => WooPriceFetcher::class,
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
            // Fetchers that do not report a unit ignore the third argument and leave it null.
            $amount = $class::fetchPrice($fetcher->link, $logger, $detected);
            if ($amount === null) {
                throw new \RuntimeException('Could not fetch price');
            }
            $check = FetcherPriceCheck::evaluate(
                (int) $amount,
                $detected,
                $fetcher->output_unit ?? 'auto',
                (int) ($fetcher->floor_toman ?? 0),
                FetcherReceiptPrice::lastFeeRial((int) $fetcher->item_id)
            );
            if ($check['status'] !== 'قبول') {
                throw new \RuntimeException('Price rejected: '.$check['status']);
            }
            $old = $fetcher->price;
            $savedPrice = $this->tomanPrice($check['toman']);
            $fetcher->forceFill([
                'price' => $savedPrice,
                'message' => null,
                'last_attempt_at' => $now,
                'last_success_at' => $now,
                'last_price_change_at' => ($old === null || (string) $old !== $savedPrice) ? $now : $fetcher->last_price_change_at,
                'last_test' => $check + ['at' => $now->toDateTimeString(), 'previous_price' => $old, 'change' => $old === null ? null : (int) round((float) $check['toman']) - (int) $old],
            ])->save();
            Cache::forget('item-fetchers-'.$fetcher->item_id);

            return true;
        } catch (FetcherOutOfStockException $e) {
            $error = $e->getMessage();
            $fetcher->forceFill([
                'message' => $error,
                'last_attempt_at' => $now,
                'last_test' => FetcherPriceCheck::outOfStock(
                    null,
                    $detected,
                    $fetcher->output_unit ?? 'auto',
                    (int) ($fetcher->floor_toman ?? 0),
                    FetcherReceiptPrice::lastFeeRial((int) $fetcher->item_id)
                ) + ['at' => $now->toDateTimeString(), 'previous_price' => $fetcher->price, 'change' => null],
            ])->save();
            Cache::forget('item-fetchers-'.$fetcher->item_id);
            Log::info('Price fetch skipped because product is out of stock', ['fetcher_id' => $fetcher->id]);

            return false;
        } catch (Throwable $e) {
            $error = $e->getMessage();
            $fetcher->forceFill([
                'message' => $error,
                'last_attempt_at' => $now,
                'last_test' => FetcherPriceCheck::evaluate(
                    $amount === null ? null : (int) $amount,
                    $detected,
                    $fetcher->output_unit ?? 'auto',
                    (int) ($fetcher->floor_toman ?? 0),
                    FetcherReceiptPrice::lastFeeRial((int) $fetcher->item_id)
                ) + ['at' => $now->toDateTimeString(), 'previous_price' => $fetcher->price, 'change' => null],
            ])->save();
            Cache::forget('item-fetchers-'.$fetcher->item_id);
            Log::warning('Price fetch failed', ['fetcher_id' => $fetcher->id, 'error' => $error]);

            return false;
        }
    }

    public function applyUnitToSameSource(ItemPriceFetcher $row, string $unit): int
    {
        $count = $row->applyOutputUnitToSameSource($unit);
        $rows = $row->sameSourceRows();
        $fees = FetcherReceiptPrice::lastFeesRial($rows->pluck('item_id')->all());

        foreach ($rows as $same) {
            $this->reevaluateStoredOutput($same, $fees[(int) $same->item_id] ?? null);
        }

        return $count;
    }

    public function reevaluateStoredOutput(ItemPriceFetcher $fetcher, ?float $receiptFeeRial = null): void
    {
        $lastTest = $fetcher->last_test;

        if (! is_array($lastTest) || ($lastTest['amount'] ?? null) === null || $lastTest['amount'] === '') {
            return;
        }

        $detected = ($lastTest['basis'] ?? null) === 'خروجی مشخص دریافت‌کننده'
            ? ($lastTest['unit'] ?? null)
            : null;
        $detected = in_array($detected, ['rial', 'toman'], true) ? $detected : null;
        $old = $fetcher->price;
        $check = FetcherPriceCheck::evaluate(
            (int) $lastTest['amount'],
            $detected,
            $fetcher->output_unit ?? 'auto',
            (int) ($fetcher->floor_toman ?? 0),
            $receiptFeeRial ?? FetcherReceiptPrice::lastFeeRial((int) $fetcher->item_id)
        );
        $accepted = $check['status'] === 'قبول';
        $savedPrice = $accepted ? $this->tomanPrice($check['toman']) : $old;

        $fetcher->forceFill([
            'price' => $savedPrice,
            'message' => $accepted ? null : ($fetcher->message ?: 'Price rejected: '.$check['status']),
            'last_price_change_at' => $accepted && ($old === null || (string) $old !== (string) $savedPrice)
                ? now()
                : $fetcher->last_price_change_at,
            'last_test' => $check + [
                'at' => now()->toDateTimeString(),
                'previous_price' => $old,
                'change' => $accepted && $old !== null
                    ? (int) round((float) $check['toman']) - (int) $old
                    : null,
            ],
        ])->save();

        Cache::forget('item-fetchers-'.$fetcher->item_id);
    }

    private function tomanPrice(mixed $toman): string
    {
        $value = (float) $toman;

        return fmod($value, 1.0) === 0.0 ? (string) (int) $value : (string) $value;
    }
}
