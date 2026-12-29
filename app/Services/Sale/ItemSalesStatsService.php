<?php

namespace App\Services\Sale;

use App\Models\CurrencyRate;
use App\Models\Sepidar\INV\InventoryReceiptItem;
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
        return "sale_item_sales_stats_v2_{$itemId}_{$jalaliYear}";
    }

    public static function purchaseCacheKey(int $itemId, int $jalaliYear): string
    {
        return "sale_item_purchase_stats_vat_{$itemId}_{$jalaliYear}";
    }

    public static function yearsCacheKey(int $itemId): string
    {
        return "sale_item_sales_stats_years_v2_{$itemId}";
    }

    public static function lifetimeCacheKey(int $itemId): string
    {
        return "sale_item_usdt_lifetime_{$itemId}";
    }

    public static function clearCache(int $itemId, ?int $jalaliYear = null): void
    {
        Cache::forget(self::yearsCacheKey($itemId));
        Cache::forget(self::lifetimeCacheKey($itemId));

        $currentYear = (int) Jalalian::now()->getYear();

        if ($jalaliYear !== null) {
            Cache::forget(self::cacheKey($itemId, $jalaliYear));
            Cache::forget(self::purchaseCacheKey($itemId, $jalaliYear));

            return;
        }

        for ($year = self::START_JALALI_YEAR; $year <= $currentYear + 1; $year++) {
            Cache::forget(self::cacheKey($itemId, $year));
            Cache::forget(self::purchaseCacheKey($itemId, $year));
        }
    }

    /**
     * @return list<int>
     */
    public function availableYears(int $itemId): array
    {
        return Cache::remember(self::yearsCacheKey($itemId), now()->addMinutes(self::CACHE_TTL_MINUTES), function () use ($itemId) {
            $currentYear = (int) Jalalian::now()->getYear();

            $saleDates = InvoiceItem::query()
                ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
                ->where('SLS.InvoiceItem.ItemRef', $itemId)
                ->where('SLS.Invoice.State', '<>', 2)
                ->whereNotNull('SLS.Invoice.Date')
                ->selectRaw('MIN(SLS.Invoice.Date) as min_date, MAX(SLS.Invoice.Date) as max_date')
                ->first();

            $purchaseDates = InventoryReceiptItem::query()
                ->join('INV.InventoryReceipt', 'INV.InventoryReceiptItem.InventoryReceiptRef', '=', 'INV.InventoryReceipt.InventoryReceiptID')
                ->where('INV.InventoryReceiptItem.ItemRef', $itemId)
                ->where('INV.InventoryReceipt.IsReturn', 0)
                ->whereNotNull('INV.InventoryReceipt.Date')
                ->selectRaw('MIN(INV.InventoryReceipt.Date) as min_date, MAX(INV.InventoryReceipt.Date) as max_date')
                ->first();

            $minDates = collect([$saleDates?->min_date, $purchaseDates?->min_date])->filter();
            $maxDates = collect([$saleDates?->max_date, $purchaseDates?->max_date])->filter();

            $startYear = $currentYear;

            if ($minDates->isNotEmpty()) {
                $startYear = max(self::START_JALALI_YEAR, (int) Jalalian::fromDateTime($minDates->min())->getYear());
            }

            $endYear = $currentYear;

            if ($maxDates->isNotEmpty()) {
                $endYear = max($currentYear, (int) Jalalian::fromDateTime($maxDates->max())->getYear());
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
            'lifetime' => $this->lifetimeStats($itemId)['sale'],
        ];
    }

    /**
     * @return array{
     *     summary: array{
     *         quantity: float,
     *         rial: float,
     *         usdt: float,
     *         avg_usdt: float,
     *         avg_rial: float,
     *         receipts: int,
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
     *     lifetime: array{
     *         avg: float|null,
     *         min: float|null,
     *         max: float|null,
     *         last: float|null,
     *         min_date: string|null,
     *         max_date: string|null,
     *         last_date: string|null
     *     }
     * }
     */
    public function yearPurchaseStats(int $itemId, int $jalaliYear): array
    {
        return Cache::remember(
            self::purchaseCacheKey($itemId, $jalaliYear),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): array => $this->buildYearPurchaseStats($itemId, $jalaliYear)
        );
    }

    /**
     * @return array{sale: array<string, mixed>, purchase: array<string, mixed>}
     */
    public function lifetimeStats(int $itemId): array
    {
        return Cache::remember(
            self::lifetimeCacheKey($itemId),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            function () use ($itemId): array {
                $stat = ItemUsdtPriceStat::query()->where('item_id', $itemId)->first();

                return [
                    'sale' => $this->lifetimeSide($stat, 'sale'),
                    'purchase' => $this->lifetimeSide($stat, 'purchase'),
                ];
            }
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildYearPurchaseStats(int $itemId, int $jalaliYear): array
    {
        [$from, $to] = $this->jalaliYearBounds($jalaliYear);

        $rows = InventoryReceiptItem::query()
            ->join('INV.InventoryReceipt', 'INV.InventoryReceiptItem.InventoryReceiptRef', '=', 'INV.InventoryReceipt.InventoryReceiptID')
            ->where('INV.InventoryReceiptItem.ItemRef', $itemId)
            ->where('INV.InventoryReceipt.IsReturn', 0)
            ->whereBetween('INV.InventoryReceipt.Date', [$from, $to])
            ->orderBy('INV.InventoryReceipt.Date')
            ->orderBy('INV.InventoryReceiptItem.InventoryReceiptItemID')
            ->get([
                'INV.InventoryReceiptItem.InventoryReceiptItemID as receipt_item_id',
                'INV.InventoryReceiptItem.Quantity as quantity',
                'INV.InventoryReceiptItem.Fee as fee',
                'INV.InventoryReceiptItem.Price as price',
                'INV.InventoryReceiptItem.Tax as tax',
                'INV.InventoryReceipt.InventoryReceiptID as receipt_id',
                'INV.InventoryReceipt.Date as receipt_date',
            ]);

        $receiptItemIds = $rows->pluck('receipt_item_id')->map(fn ($id) => (int) $id)->all();

        $usdtByItemId = $receiptItemIds === []
            ? collect()
            : ItemUsdtPrice::query()
                ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
                ->whereIn('sepidar_item_id', $receiptItemIds)
                ->get()
                ->keyBy(fn (ItemUsdtPrice $row) => (int) $row->sepidar_item_id);

        $rateByDate = $this->ratesForDates($rows->pluck('receipt_date'));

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

        $receiptIdsInYear = [];
        $usdtIncomplete = false;
        $totalQuantity = 0.0;
        $totalRial = 0.0;
        $totalUsdt = 0.0;

        foreach ($rows as $row) {
            if (! $row->receipt_date) {
                continue;
            }

            $jalali = Jalalian::fromDateTime($row->receipt_date);
            $month = (int) $jalali->getMonth();
            $quantity = (float) $row->quantity;
            $receiptLine = [
                'Fee' => $row->fee,
                'Price' => $row->price,
                'Quantity' => $row->quantity,
                'Tax' => $row->tax,
            ];
            $fee = \App\Support\ItemVat::apply($row->fee, $receiptLine);
            $price = \App\Support\ItemVat::apply($row->price, $receiptLine);
            $receiptItemId = (int) $row->receipt_item_id;
            $receiptId = (int) $row->receipt_id;
            $dateString = Carbon::parse($row->receipt_date)->toDateString();

            $unitUsdt = $this->resolveUnitUsdt(
                $usdtByItemId->get($receiptItemId),
                $fee,
                $rateByDate[$dateString] ?? null
            );

            $lineUsdt = $unitUsdt !== null ? round($unitUsdt * $quantity, 6) : null;

            if ($lineUsdt === null) {
                $usdtIncomplete = true;
            }

            $months[$month]['quantity'] += $quantity;
            $months[$month]['rial'] += $price;

            if ($lineUsdt !== null) {
                $months[$month]['usdt'] += $lineUsdt;
            }

            $totalQuantity += $quantity;
            $totalRial += $price;
            $totalUsdt += $lineUsdt ?? 0;
            $receiptIdsInYear[$receiptId] = true;
        }

        foreach ($months as $month => $data) {
            $months[$month]['avg_usdt'] = $data['quantity'] > 0 ? round($data['usdt'] / $data['quantity'], 6) : 0.0;
            $months[$month]['avg_rial'] = $data['quantity'] > 0 ? round($data['rial'] / $data['quantity'], 2) : 0.0;
            $months[$month]['quantity'] = round($data['quantity'], 4);
            $months[$month]['rial'] = round($data['rial'], 2);
            $months[$month]['usdt'] = round($data['usdt'], 6);
        }

        return [
            'summary' => [
                'quantity' => round($totalQuantity, 4),
                'rial' => round($totalRial, 2),
                'usdt' => round($totalUsdt, 6),
                'avg_usdt' => $totalQuantity > 0 ? round($totalUsdt / $totalQuantity, 6) : 0.0,
                'avg_rial' => $totalQuantity > 0 ? round($totalRial / $totalQuantity, 2) : 0.0,
                'receipts' => count($receiptIdsInYear),
                'usdt_incomplete' => $usdtIncomplete,
            ],
            'months' => array_values($months),
            'lifetime' => $this->lifetimeStats($itemId)['purchase'],
        ];
    }

    /**
     * @return array{
     *     avg: float|null,
     *     min: float|null,
     *     max: float|null,
     *     last: float|null,
     *     min_date: string|null,
     *     max_date: string|null,
     *     last_date: string|null
     * }
     */
    protected function lifetimeSide(?ItemUsdtPriceStat $stat, string $prefix): array
    {
        $avg = $stat?->{$prefix.'_avg_usdt'};
        $min = $stat?->{$prefix.'_min_usdt'};
        $max = $stat?->{$prefix.'_max_usdt'};
        $first = $stat?->{$prefix.'_first_usdt'};
        $last = $stat?->{$prefix.'_last_usdt'};

        return [
            'avg' => $avg !== null ? (float) $avg : null,
            'min' => $min !== null ? (float) $min : null,
            'max' => $max !== null ? (float) $max : null,
            'first' => $first !== null ? (float) $first : null,
            'last' => $last !== null ? (float) $last : null,
            'min_date' => $stat?->{$prefix.'_min_date'}?->toDateString(),
            'max_date' => $stat?->{$prefix.'_max_date'}?->toDateString(),
            'first_date' => $stat?->{$prefix.'_first_date'}?->toDateString(),
            'last_date' => $stat?->{$prefix.'_last_date'}?->toDateString(),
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

        foreach ($dates->filter()->map(fn ($date) => Carbon::parse($date)->toDateString())->unique() as $dateString) {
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
