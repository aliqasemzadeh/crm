<?php

namespace App\Services\Sale;

use App\Models\CurrencyRate;
use App\Models\Sepidar\Local\DocumentUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Models\Sepidar\SLS\InvoiceItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Morilog\Jalali\Jalalian;

class ItemSalesStatsService
{
    public const START_JALALI_YEAR = 1400;

    public const CACHE_TTL_MINUTES = 15;

    public static function cacheKey(int $itemId, int $jalaliYear): string
    {
        return "sale_item_sales_stats_{$itemId}_{$jalaliYear}";
    }

    public static function yearsCacheKey(int $itemId): string
    {
        return "sale_item_sales_stats_years_{$itemId}";
    }

    public static function clearCache(int $itemId, ?int $jalaliYear = null): void
    {
        Cache::forget(self::yearsCacheKey($itemId));

        $currentYear = (int) Jalalian::now()->getYear();

        if ($jalaliYear !== null) {
            Cache::forget(self::cacheKey($itemId, $jalaliYear));

            return;
        }

        for ($year = self::START_JALALI_YEAR; $year <= $currentYear; $year++) {
            Cache::forget(self::cacheKey($itemId, $year));
        }
    }

    /**
     * @return list<int>
     */
    public function availableYears(int $itemId): array
    {
        return Cache::remember(self::yearsCacheKey($itemId), now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($itemId) {
            $currentYear = (int) Jalalian::now()->getYear();

            $dates = InvoiceItem::query()
                ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
                ->where('SLS.InvoiceItem.ItemRef', $itemId)
                ->where('SLS.Invoice.State', '<>', 2)
                ->whereNotNull('SLS.Invoice.Date')
                ->selectRaw('MIN(SLS.Invoice.Date) as min_date, MAX(SLS.Invoice.Date) as max_date')
                ->first();

            $startYear = $currentYear;

            if ($dates?->min_date) {
                $startYear = max(self::START_JALALI_YEAR, (int) Jalalian::fromDateTime($dates->min_date)->getYear());
            }

            $endYear = $currentYear;

            if ($dates?->max_date) {
                $endYear = max($currentYear, (int) Jalalian::fromDateTime($dates->max_date)->getYear());
            }

            $years = [];

            for ($year = $endYear; $year >= $startYear; $year--) {
                $years[] = $year;
            }

            return $years !== [] ? $years : [$currentYear];
        });
    }

    /**
     * @return array{
     *     summary: array{
     *         quantity: float,
     *         rial: float,
     *         usdt: float,
     *         avg_usdt: float,
     *         avg_rial: float,
     *         customers: int,
     *         invoices: int,
     *         usdt_incomplete: bool
     *     },
     *     months: list<array{
     *         month: string,
     *         month_number: int,
     *         quantity: float,
     *         rial: float,
     *         usdt: float,
     *         avg_usdt: float,
     *         avg_rial: float
     *     }>,
     *     customers: list<array{
     *         id: string,
     *         label: string,
     *         value: float,
     *         quantity: float,
     *         rial: float,
     *         usdt: float,
     *         invoices: int,
     *         share: float
     *     }>,
     *     lines: list<array{
     *         invoice_item_id: int,
     *         invoice_id: int,
     *         invoice_number: int|string|null,
     *         date: string|null,
     *         jalali_date: string|null,
     *         customer_id: string,
     *         customer_name: string,
     *         quantity: float,
     *         fee: float,
     *         price: float,
     *         unit_usdt: float|null,
     *         usdt: float|null,
     *         invoice_usdt: float|null
     *     }>,
     *     lifetime: array{
     *         avg: float|null,
     *         min: float|null,
     *         max: float|null,
     *         last: float|null
     *     }
     * }
     */
    public function yearStats(int $itemId, int $jalaliYear): array
    {
        return Cache::remember(
            self::cacheKey($itemId, $jalaliYear),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): array => $this->buildYearStats($itemId, $jalaliYear)
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildYearStats(int $itemId, int $jalaliYear): array
    {
        [$from, $to] = $this->jalaliYearBounds($jalaliYear);

        $rows = InvoiceItem::query()
            ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
            ->where('SLS.InvoiceItem.ItemRef', $itemId)
            ->where('SLS.Invoice.State', '<>', 2)
            ->whereBetween('SLS.Invoice.Date', [$from, $to])
            ->orderBy('SLS.Invoice.Date')
            ->orderBy('SLS.InvoiceItem.InvoiceItemID')
            ->get([
                'SLS.InvoiceItem.InvoiceItemID as invoice_item_id',
                'SLS.InvoiceItem.Quantity as quantity',
                'SLS.InvoiceItem.Fee as fee',
                'SLS.InvoiceItem.Price as price',
                'SLS.Invoice.InvoiceId as invoice_id',
                'SLS.Invoice.Number as invoice_number',
                'SLS.Invoice.Date as invoice_date',
                'SLS.Invoice.CustomerPartyRef as customer_party_ref',
                'SLS.Invoice.CustomerRealName as customer_name',
            ]);

        $invoiceItemIds = $rows->pluck('invoice_item_id')->map(fn ($id) => (int) $id)->all();
        $invoiceIds = $rows->pluck('invoice_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $usdtByItemId = $invoiceItemIds === []
            ? collect()
            : ItemUsdtPrice::query()
                ->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)
                ->whereIn('sepidar_item_id', $invoiceItemIds)
                ->get()
                ->keyBy(fn (ItemUsdtPrice $row) => (int) $row->sepidar_item_id);

        $documentUsdtByInvoiceId = $invoiceIds === []
            ? collect()
            : DocumentUsdtPrice::query()
                ->where('document_type', DocumentUsdtPrice::TYPE_INVOICE)
                ->whereIn('sepidar_document_id', $invoiceIds)
                ->get()
                ->keyBy(fn (DocumentUsdtPrice $row) => (int) $row->sepidar_document_id);

        $rateByDate = $this->ratesForDates($rows->pluck('invoice_date'));

        $months = [];

        for ($month = 1; $month <= 12; $month++) {
            $months[$month] = [
                'month' => __('app.jalali_months.'.$month),
                'month_number' => $month,
                'quantity' => 0.0,
                'rial' => 0.0,
                'usdt' => 0.0,
                'avg_usdt' => 0.0,
                'avg_rial' => 0.0,
            ];
        }

        $customers = [];
        $lines = [];
        $invoiceIdsInYear = [];
        $usdtIncomplete = false;
        $totalQuantity = 0.0;
        $totalRial = 0.0;
        $totalUsdt = 0.0;

        foreach ($rows as $row) {
            if (! $row->invoice_date) {
                continue;
            }

            $jalali = Jalalian::fromDateTime($row->invoice_date);
            $month = (int) $jalali->getMonth();
            $quantity = (float) $row->quantity;
            $fee = (float) $row->fee;
            $price = (float) $row->price;
            $invoiceItemId = (int) $row->invoice_item_id;
            $invoiceId = (int) $row->invoice_id;
            $dateString = Carbon::parse($row->invoice_date)->toDateString();

            $unitUsdt = $this->resolveUnitUsdt(
                $usdtByItemId->get($invoiceItemId),
                $fee,
                $rateByDate[$dateString] ?? null
            );

            $lineUsdt = $unitUsdt !== null ? round($unitUsdt * $quantity, 6) : null;

            if ($lineUsdt === null) {
                $usdtIncomplete = true;
            }

            $customerName = trim((string) ($row->customer_name ?? ''));
            $partyRef = (int) ($row->customer_party_ref ?? 0);
            $customerId = $partyRef > 0
                ? 'p-'.$partyRef
                : 'n-'.md5($customerName !== '' ? $customerName : 'unknown');

            if ($customerName === '') {
                $customerName = __('app.unknown');
            }

            $months[$month]['quantity'] += $quantity;
            $months[$month]['rial'] += $price;

            if ($lineUsdt !== null) {
                $months[$month]['usdt'] += $lineUsdt;
            }

            $totalQuantity += $quantity;
            $totalRial += $price;
            $totalUsdt += $lineUsdt ?? 0;
            $invoiceIdsInYear[$invoiceId] = true;

            if (! isset($customers[$customerId])) {
                $customers[$customerId] = [
                    'id' => $customerId,
                    'label' => $customerName,
                    'value' => 0.0,
                    'quantity' => 0.0,
                    'rial' => 0.0,
                    'usdt' => 0.0,
                    'invoices' => [],
                    'share' => 0.0,
                ];
            }

            $customers[$customerId]['quantity'] += $quantity;
            $customers[$customerId]['value'] += $quantity;
            $customers[$customerId]['rial'] += $price;
            $customers[$customerId]['usdt'] += $lineUsdt ?? 0;
            $customers[$customerId]['invoices'][$invoiceId] = true;

            $invoiceUsdt = $documentUsdtByInvoiceId->get($invoiceId)?->price_usdt;

            $lines[] = [
                'invoice_item_id' => $invoiceItemId,
                'invoice_id' => $invoiceId,
                'invoice_number' => $row->invoice_number,
                'date' => $dateString,
                'jalali_date' => $jalali->format('%Y/%m/%d'),
                'customer_id' => $customerId,
                'customer_name' => $customerName,
                'quantity' => $quantity,
                'fee' => $fee,
                'price' => $price,
                'unit_usdt' => $unitUsdt,
                'usdt' => $lineUsdt,
                'invoice_usdt' => $invoiceUsdt !== null ? (float) $invoiceUsdt : null,
            ];
        }

        foreach ($months as $month => $data) {
            $months[$month]['avg_usdt'] = $data['quantity'] > 0 ? round($data['usdt'] / $data['quantity'], 6) : 0.0;
            $months[$month]['avg_rial'] = $data['quantity'] > 0 ? round($data['rial'] / $data['quantity'], 2) : 0.0;
            $months[$month]['quantity'] = round($data['quantity'], 4);
            $months[$month]['rial'] = round($data['rial'], 2);
            $months[$month]['usdt'] = round($data['usdt'], 6);
        }

        $customerRows = collect($customers)
            ->map(function (array $customer) use ($totalQuantity) {
                $customer['invoices'] = count($customer['invoices']);
                $customer['share'] = $totalQuantity > 0 ? round(($customer['quantity'] / $totalQuantity) * 100, 2) : 0.0;
                $customer['quantity'] = round($customer['quantity'], 4);
                $customer['value'] = $customer['quantity'];
                $customer['rial'] = round($customer['rial'], 2);
                $customer['usdt'] = round($customer['usdt'], 6);

                return $customer;
            })
            ->sortByDesc('quantity')
            ->values()
            ->all();

        $stat = ItemUsdtPriceStat::query()->where('item_id', $itemId)->first();

        return [
            'summary' => [
                'quantity' => round($totalQuantity, 4),
                'rial' => round($totalRial, 2),
                'usdt' => round($totalUsdt, 6),
                'avg_usdt' => $totalQuantity > 0 ? round($totalUsdt / $totalQuantity, 6) : 0.0,
                'avg_rial' => $totalQuantity > 0 ? round($totalRial / $totalQuantity, 2) : 0.0,
                'customers' => count($customerRows),
                'invoices' => count($invoiceIdsInYear),
                'usdt_incomplete' => $usdtIncomplete,
            ],
            'months' => array_values($months),
            'customers' => $customerRows,
            'lines' => $lines,
            'lifetime' => [
                'avg' => $stat?->sale_avg_usdt !== null ? (float) $stat->sale_avg_usdt : null,
                'min' => $stat?->sale_min_usdt !== null ? (float) $stat->sale_min_usdt : null,
                'max' => $stat?->sale_max_usdt !== null ? (float) $stat->sale_max_usdt : null,
                'last' => $stat?->sale_last_usdt !== null ? (float) $stat->sale_last_usdt : null,
            ],
        ];
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    protected function jalaliYearBounds(int $jalaliYear): array
    {
        $from = Jalalian::fromFormat('Y/m/d', $jalaliYear.'/01/01')
            ->toCarbon()
            ->startOfDay();

        $to = Jalalian::fromFormat('Y/m/d', ($jalaliYear + 1).'/01/01')
            ->toCarbon()
            ->startOfDay()
            ->subSecond();

        return [$from, $to];
    }

    /**
     * @param  Collection<int, mixed>  $dates
     * @return array<string, int>
     */
    protected function ratesForDates(Collection $dates): array
    {
        $rates = [];

        foreach ($dates->filter()->unique() as $date) {
            $dateString = Carbon::parse($date)->toDateString();
            $rate = CurrencyRate::getRate($dateString);

            if ($rate) {
                $rates[$dateString] = (int) $rate;
            }
        }

        return $rates;
    }

    protected function resolveUnitUsdt(?ItemUsdtPrice $stored, float $fee, ?int $fallbackRate): ?float
    {
        if ($stored?->price_usdt !== null && (float) $stored->price_usdt > 0) {
            return (float) $stored->price_usdt;
        }

        $rate = $stored?->rate_irr ? (int) $stored->rate_irr : $fallbackRate;

        if (! $rate || $rate <= 0 || $fee <= 0) {
            return null;
        }

        return round($fee / $rate, 6);
    }
}
