<?php

namespace App\Console\Commands;

use App\Models\Sepidar\FMK\FiscalYear;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;

#[Signature('app:sync-item-usdt-prices {year? : Jalali fiscal year title, e.g. 1405}')]
#[Description('Sync USDT rate and price for invoice and inventory receipt items by fiscal year')]
class SyncItemUsdtPricesCommand extends Command
{
    public function handle(SyncItemUsdtPricesService $service): int
    {
        Log::info('Command app:sync-item-usdt-prices started.');

        $year = $this->argument('year');

        if ($year === null) {
            $fiscalYear = FiscalYear::query()
                ->where('FiscalYearID', config('sepidar.FiscalYearRef'))
                ->first();

            $year = $fiscalYear?->Title ?? Jalalian::now()->getYear();
        }

        $jalaliYear = (int) $year;

        $this->info("Syncing item USDT prices for fiscal year {$jalaliYear}...");

        try {
            $result = $service->syncByJalaliYear($jalaliYear);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            Log::warning('Command app:sync-item-usdt-prices failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("FiscalYearID: {$result['fiscal_year_id']}");
        $this->info("Invoices synced: {$result['invoices']}");
        $this->info("Receipts synced: {$result['receipts']}");
        $this->info("Skipped: {$result['skipped']}");
        $this->line('  - missing date: '.$result['skip_reasons']['missing_date']);
        $this->line('  - zero amount: '.$result['skip_reasons']['zero_amount']);
        $this->line('  - missing currency rate: '.$result['skip_reasons']['missing_rate']);

        Log::info('Command app:sync-item-usdt-prices finished.', $result);

        return self::SUCCESS;
    }
}
