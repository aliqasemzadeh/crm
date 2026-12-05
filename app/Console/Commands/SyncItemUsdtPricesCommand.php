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
#[Description('Sync USDT prices for line items, document totals, then invoice profits, by fiscal year')]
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

        $this->info("Syncing USDT prices for fiscal year {$jalaliYear}...");
        $this->line('1) Line items (InvoiceItem / InventoryReceiptItem)');
        $this->line('2) Document totals (Invoice / InventoryReceipt)');
        $this->line('3) Invoice profits (InvoiceProfit)');

        try {
            $result = $service->syncByJalaliYear($jalaliYear);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());
            Log::warning('Command app:sync-item-usdt-prices failed: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info("FiscalYearID: {$result['fiscal_year_id']}");

        $this->newLine();
        $this->info('Line items:');
        $this->printSection($result['items']);

        $this->newLine();
        $this->info('Document totals:');
        $this->printSection($result['documents']);

        $this->newLine();
        $this->info("Item USDT stats rebuilt: {$result['stats_rebuilt']}");

        $this->newLine();
        $this->info('Invoice profits:');
        $this->info('  Invoices processed: '.($result['profits']['invoices'] ?? 0));
        $this->info('  Profit lines synced: '.($result['profits']['lines_synced'] ?? 0));

        Log::info('Command app:sync-item-usdt-prices finished.', $result);

        return self::SUCCESS;
    }

    /**
     * @param  array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}}  $section
     */
    protected function printSection(array $section): void
    {
        $this->info("  Invoices synced: {$section['invoices']}");
        $this->info("  Receipts synced: {$section['receipts']}");
        $this->info("  Skipped: {$section['skipped']}");
        $this->line('    - missing date: '.$section['skip_reasons']['missing_date']);
        $this->line('    - zero amount: '.$section['skip_reasons']['zero_amount']);
        $this->line('    - missing currency rate: '.$section['skip_reasons']['missing_rate']);
    }
}
