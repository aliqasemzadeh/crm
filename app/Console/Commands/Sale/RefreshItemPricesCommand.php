<?php

namespace App\Console\Commands\Sale;

use App\Jobs\PriceFetcher\UpdateItemPriceFetcherJob;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use Illuminate\Console\Attributes\AsCommand;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[AsCommand(name: 'app:sale:refresh-item-prices', description: 'Queue due item price fetchers')]
class RefreshItemPricesCommand extends Command
{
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
