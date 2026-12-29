<?php

namespace App\Console\Commands\Sale;

use App\Jobs\Notification\BaleSendMessageJob;
use App\Models\Accounting\PriceNote\ItemPriceFetcher;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:sale:fetcher-error-morning-report')]
#[Description('Send a morning Bale summary of failed item price fetchers')]
class FetcherErrorMorningReportCommand extends Command
{
    public function handle(): int
    {
        $count = ItemPriceFetcher::query()->whereNotNull('message')->count();
        $url = route('panels.sale.fetcher-error.index');

        BaleSendMessageJob::dispatch(
            __('app.fetcher_error_morning_report', [
                'count' => number_format($count),
                'url' => $url,
            ]),
            'crm'
        );

        $this->info("Queued fetcher error morning report for {$count} failed fetchers.");

        return self::SUCCESS;
    }
}
