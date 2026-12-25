<?php

namespace App\Jobs\PriceFetcher;

use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Services\PriceFetcher\FetcherUpdater;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class UpdateItemPriceFetcherJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $fetcherId) {}

    public function handle(FetcherUpdater $updater): void
    {
        $fetcher = ItemPriceFetcher::find($this->fetcherId);
        if ($fetcher) {
            $updater->update($fetcher);
        }
    }
}
