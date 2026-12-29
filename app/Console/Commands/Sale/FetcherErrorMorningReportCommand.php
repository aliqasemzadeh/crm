<?php

namespace App\Console\Commands\Sale;

use App\Jobs\Notification\BaleSendMessageJob;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use App\Support\FetcherPriceCheck;
use App\Support\FetcherReceiptPrice;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:sale:fetcher-error-morning-report')]
#[Description('Send a morning Bale summary of failed item price fetchers and warehouse price gaps')]
class FetcherErrorMorningReportCommand extends Command
{
    public function handle(): int
    {
        $fetchers = ItemPriceFetcher::query()->get(['id', 'item_id', 'price', 'message', 'last_test']);
        $fees = FetcherReceiptPrice::lastFeesRial($fetchers->pluck('item_id')->all());

        $errorCount = 0;
        $gapCount = 0;

        foreach ($fetchers as $fetcher) {
            $state = FetcherPriceCheck::issueState(
                $fetcher->message,
                $fetcher->price,
                $fetcher->last_test,
                $fees[(int) $fetcher->item_id] ?? null
            );

            if ($state['out_of_stock'] ?? false) {
                continue;
            }

            if ($state['error']) {
                $errorCount++;
            }

            if ($state['gap']) {
                $gapCount++;
            }
        }

        $url = route('panels.sale.fetcher-error.index');

        BaleSendMessageJob::dispatch(
            __('app.fetcher_error_morning_report', [
                'count' => number_format($errorCount),
                'gap' => number_format($gapCount),
                'url' => $url,
            ]),
            'crm'
        );

        $this->info("Queued fetcher error morning report for {$errorCount} failed fetchers and {$gapCount} price gaps.");

        return self::SUCCESS;
    }
}
