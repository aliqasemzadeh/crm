<?php

namespace App\Console\Commands\Sale;

use App\Jobs\PriceFetcher\UpdateItemPriceFetcherJob;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class RefreshItemPricesCommand extends Command
{
    protected $signature = 'app:sale:refresh-item-prices';

    protected $description = 'Queue due item price fetchers';

    public function handle(): int
    {
        ItemPriceFetcher::query()->select(['id', 'last_attempt_at'])->orderBy('id')->chunkById(500, function ($fetchers): void {
            foreach ($fetchers as $fetcher) {
                if ($fetcher->last_attempt_at && $fetcher->last_attempt_at->gt(now()->subDay())) {
                    continue;
                }
                if (Cache::add('price-fetcher:queued:'.$fetcher->id, true, now()->addHours(2))) {
                    UpdateItemPriceFetcherJob::dispatch((int) $fetcher->id)->finally(function () use ($fetcher): void {
                        Cache::forget('price-fetcher:queued:'.$fetcher->id);
                    });
                }
            }
        });

        return self::SUCCESS;
    }
}
