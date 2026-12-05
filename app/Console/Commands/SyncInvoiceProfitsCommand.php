<?php

namespace App\Console\Commands;

use App\Models\Sepidar\FMK\FiscalYear;
use App\Services\Sepidar\SyncItemUsdtPricesService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Morilog\Jalali\Jalalian;

#[Signature('app:sync-invoice-profits {year? : Jalali fiscal year title, e.g. 1405}')]
#[Description('Recalculate InvoiceProfit (sell/buy/profit USDT) for all invoices in a fiscal year')]
class SyncInvoiceProfitsCommand extends Command
{
    public function handle(SyncItemUsdtPricesService $service): int
    {
        Log::info('Command app:sync-invoice-profits started.');

        $year = $this->argument('year');

        if ($year === null) {
            $fiscalYear = FiscalYear::query()
                ->where('FiscalYearID', config('sepidar.FiscalYearRef'))
                ->first();

            $year = $fiscalYear?->Title ?? Jalalian::now()->getYear();
        }

        $jalaliYear = (int) $year;

        $this->info("Syncing invoice profits for fiscal year {$jalaliYear}...");
        $this->comment('Tip: if buy/sell USDT looks empty, run app:sync-item-usdt-prices '.$jalaliYear.' first.');

        try {
            $result = $service->syncInvoiceProfitsByJalaliYear($jalaliYear);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            Log::warning('Command app:sync-invoice-profits failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("FiscalYearID: {$result['fiscal_year_id']}");
        $this->info("Invoices processed: {$result['invoices']}");
        $this->info("Profit lines synced: {$result['lines_synced']}");

        Log::info('Command app:sync-invoice-profits finished.', $result);

        return self::SUCCESS;
    }
}
