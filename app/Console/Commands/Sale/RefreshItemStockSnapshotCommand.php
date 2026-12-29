<?php

namespace App\Console\Commands\Sale;

use App\Services\Sale\SaleItemPriceStockSnapshot;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

#[Signature('app:sale:refresh-item-stock-snapshot')]
#[Description('Refresh the warehouse stock snapshot used by item-price pages')]
class RefreshItemStockSnapshotCommand extends Command
{
    public function handle(SaleItemPriceStockSnapshot $snapshot): int
    {
        try {
            $changed = $snapshot->refresh();
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info($changed
            ? 'Item stock snapshot changed; item-price caches were invalidated.'
            : 'Item stock snapshot unchanged.');

        return self::SUCCESS;
    }
}
