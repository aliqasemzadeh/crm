<?php

namespace App\Services\Sepidar;

use App\Models\CurrencyRate;
use App\Models\Sepidar\FMK\FiscalYear;
use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\SLS\InvoiceItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class SyncItemUsdtPricesService
{
    /**
     * Sync USDT prices for all invoice and receipt items in a Jalali fiscal year (e.g. 1405).
     *
     * @return array{
     *     fiscal_year_id: int,
     *     invoices: int,
     *     receipts: int,
     *     skipped: int,
     *     skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}
     * }
     */
    public function syncByJalaliYear(int $jalaliYear): array
    {
        $fiscalYear = FiscalYear::query()
            ->where('Title', (string) $jalaliYear)
            ->first();

        if (! $fiscalYear) {
            throw new \InvalidArgumentException("Fiscal year {$jalaliYear} was not found.");
        }

        $fiscalYearId = (int) ($fiscalYear->FiscalYearID ?? $fiscalYear->FiscalYearId ?? $fiscalYear->getKey());

        if ($fiscalYearId <= 0) {
            throw new \InvalidArgumentException("Fiscal year {$jalaliYear} has an invalid ID.");
        }

        return $this->syncByFiscalYearId($fiscalYearId);
    }

    /**
     * @return array{
     *     fiscal_year_id: int,
     *     invoices: int,
     *     receipts: int,
     *     skipped: int,
     *     skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}
     * }
     */
    public function syncByFiscalYearId(int $fiscalYearId): array
    {
        $reasons = [
            'missing_date' => 0,
            'zero_amount' => 0,
            'missing_rate' => 0,
        ];

        $invoices = $this->syncInvoiceItems($fiscalYearId, $reasons);
        $receipts = $this->syncReceiptItems($fiscalYearId, $reasons);

        return [
            'fiscal_year_id' => $fiscalYearId,
            'invoices' => $invoices,
            'receipts' => $receipts,
            'skipped' => array_sum($reasons),
            'skip_reasons' => $reasons,
        ];
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     */
    protected function syncInvoiceItems(int $fiscalYearId, array &$reasons): int
    {
        $synced = 0;
        $lastId = 0;

        while (true) {
            $items = InvoiceItem::query()
                ->select([
                    'SLS.InvoiceItem.InvoiceItemID',
                    'SLS.InvoiceItem.NetPrice',
                    'SLS.Invoice.Date as document_date',
                ])
                ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
                ->where('SLS.Invoice.FiscalYearRef', $fiscalYearId)
                ->where('SLS.InvoiceItem.InvoiceItemID', '>', $lastId)
                ->orderBy('SLS.InvoiceItem.InvoiceItemID')
                ->limit(500)
                ->get();

            if ($items->isEmpty()) {
                break;
            }

            foreach ($items as $item) {
                $result = $this->processItem($item, $item->document_date, (float) ($item->NetPrice ?? 0), $reasons);

                if ($result) {
                    $synced++;
                }
            }

            $lastId = (int) $items->last()->InvoiceItemID;
        }

        return $synced;
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     */
    protected function syncReceiptItems(int $fiscalYearId, array &$reasons): int
    {
        $synced = 0;
        $lastId = 0;

        while (true) {
            $items = InventoryReceiptItem::query()
                ->select([
                    'INV.InventoryReceiptItem.InventoryReceiptItemID',
                    'INV.InventoryReceiptItem.Price',
                    'INV.InventoryReceipt.Date as document_date',
                ])
                ->join(
                    'INV.InventoryReceipt',
                    'INV.InventoryReceiptItem.InventoryReceiptRef',
                    '=',
                    'INV.InventoryReceipt.InventoryReceiptID'
                )
                ->where('INV.InventoryReceipt.FiscalYearRef', $fiscalYearId)
                ->where('INV.InventoryReceipt.IsReturn', 0)
                ->where('INV.InventoryReceiptItem.InventoryReceiptItemID', '>', $lastId)
                ->orderBy('INV.InventoryReceiptItem.InventoryReceiptItemID')
                ->limit(500)
                ->get();

            if ($items->isEmpty()) {
                break;
            }

            foreach ($items as $item) {
                $result = $this->processItem($item, $item->document_date, (float) ($item->Price ?? 0), $reasons);

                if ($result) {
                    $synced++;
                }
            }

            $lastId = (int) $items->last()->InventoryReceiptItemID;
        }

        return $synced;
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     */
    protected function processItem(Model $item, mixed $date, float $amountIrr, array &$reasons): bool
    {
        if (! $date) {
            $reasons['missing_date']++;

            return false;
        }

        if ($amountIrr <= 0) {
            $reasons['zero_amount']++;

            return false;
        }

        $rateDate = Carbon::parse($date)->startOfDay();
        $rateIrr = CurrencyRate::getRate($rateDate);

        if (! $rateIrr || $rateIrr <= 0) {
            $reasons['missing_rate']++;

            return false;
        }

        $priceUsdt = $amountIrr / $rateIrr;

        ItemUsdtPrice::query()->updateOrCreate(
            [
                'priceable_type' => $item->getMorphClass(),
                'priceable_id' => $item->getKey(),
            ],
            [
                'rate_irr' => (int) $rateIrr,
                'price_usdt' => round($priceUsdt, 6),
                'rate_date' => $rateDate->toDateString(),
            ]
        );

        return true;
    }
}
