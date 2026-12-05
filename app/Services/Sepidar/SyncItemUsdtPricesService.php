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
     * @return array{fiscal_year_id: int, invoices: int, receipts: int, skipped: int}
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
     * @return array{fiscal_year_id: int, invoices: int, receipts: int, skipped: int}
     */
    public function syncByFiscalYearId(int $fiscalYearId): array
    {
        $invoices = $this->syncInvoiceItems($fiscalYearId);
        $receipts = $this->syncReceiptItems($fiscalYearId);

        return [
            'fiscal_year_id' => $fiscalYearId,
            'invoices' => $invoices['synced'],
            'receipts' => $receipts['synced'],
            'skipped' => $invoices['skipped'] + $receipts['skipped'],
        ];
    }

    /**
     * @return array{synced: int, skipped: int}
     */
    protected function syncInvoiceItems(int $fiscalYearId): array
    {
        $synced = 0;
        $skipped = 0;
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
                $date = $item->document_date;
                $amount = (float) ($item->NetPrice ?? 0);

                if (! $date || $amount <= 0) {
                    $skipped++;

                    continue;
                }

                if ($this->upsertPrice($item, $date, $amount)) {
                    $synced++;
                } else {
                    $skipped++;
                }
            }

            $lastId = (int) $items->last()->InvoiceItemID;
        }

        return ['synced' => $synced, 'skipped' => $skipped];
    }

    /**
     * @return array{synced: int, skipped: int}
     */
    protected function syncReceiptItems(int $fiscalYearId): array
    {
        $synced = 0;
        $skipped = 0;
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
                $date = $item->document_date;
                $amount = (float) ($item->Price ?? 0);

                if (! $date || $amount <= 0) {
                    $skipped++;

                    continue;
                }

                if ($this->upsertPrice($item, $date, $amount)) {
                    $synced++;
                } else {
                    $skipped++;
                }
            }

            $lastId = (int) $items->last()->InventoryReceiptItemID;
        }

        return ['synced' => $synced, 'skipped' => $skipped];
    }

    /**
     * Sepidar amounts and CurrencyRate::rate_irr are both in Rial.
     * price_usdt = amount_irr / rate_irr
     */
    protected function upsertPrice(Model $item, mixed $date, float $amountIrr): bool
    {
        $rateDate = Carbon::parse($date)->startOfDay();
        $rateIrr = CurrencyRate::getRate($rateDate);

        if (! $rateIrr || $rateIrr <= 0) {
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
