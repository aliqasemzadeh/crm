<?php

namespace App\Console\Commands;

use App\Services\Sepidar\SyncItemUsdtPricesService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('app:sync-item-usdt-prices-incremental')]
#[Description('Incrementally sync new invoice/receipt line item USDT prices and rebuild item stats')]
class SyncItemUsdtPricesIncrementalCommand extends Command
{
    public function handle(SyncItemUsdtPricesService $service): int
    {
        Log::info('Command app:sync-item-usdt-prices-incremental started.');

        $result = $service->syncIncremental();

        $this->info('Incremental USDT price sync finished.');
        $this->info("  Invoice items synced: {$result['items']['invoices']}");
        $this->info("  Receipt items synced: {$result['items']['receipts']}");
        $this->info("  Skipped: {$result['items']['skipped']}");
        $this->line('    - missing date: '.$result['items']['skip_reasons']['missing_date']);
        $this->line('    - zero amount: '.$result['items']['skip_reasons']['zero_amount']);
        $this->line('    - missing currency rate: '.$result['items']['skip_reasons']['missing_rate']);
        $this->info("  Stats rebuilt: {$result['stats_rebuilt']}");

        Log::info('Command app:sync-item-usdt-prices-incremental finished.', $result);

        return self::SUCCESS;
    }
}
