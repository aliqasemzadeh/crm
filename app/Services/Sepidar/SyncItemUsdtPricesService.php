<?php

namespace App\Services\Sepidar;

use App\Models\CurrencyRate;
use App\Models\Sepidar\FMK\FiscalYear;
use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\Local\DocumentUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\SLS\Invoice;
use App\Models\Sepidar\SLS\InvoiceItem;
use Illuminate\Support\Carbon;

class SyncItemUsdtPricesService
{
    /**
     * Sync line items first, then document totals, for a Jalali fiscal year (e.g. 1405).
     *
     * @return array{
     *     fiscal_year_id: int,
     *     items: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}},
     *     documents: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}}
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
     *     items: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}},
     *     documents: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}}
     * }
     */
    public function syncByFiscalYearId(int $fiscalYearId): array
    {
        $itemReasons = $this->emptyReasons();
        $documentReasons = $this->emptyReasons();

        $itemInvoiceSynced = $this->syncInvoiceItems($fiscalYearId, $itemReasons);
        $itemReceiptSynced = $this->syncReceiptItems($fiscalYearId, $itemReasons);

        $documentInvoiceSynced = $this->syncInvoices($fiscalYearId, $documentReasons);
        $documentReceiptSynced = $this->syncReceipts($fiscalYearId, $documentReasons);

        return [
            'fiscal_year_id' => $fiscalYearId,
            'items' => [
                'invoices' => $itemInvoiceSynced,
                'receipts' => $itemReceiptSynced,
                'skipped' => array_sum($itemReasons),
                'skip_reasons' => $itemReasons,
            ],
            'documents' => [
                'invoices' => $documentInvoiceSynced,
                'receipts' => $documentReceiptSynced,
                'skipped' => array_sum($documentReasons),
                'skip_reasons' => $documentReasons,
            ],
        ];
    }

    /**
     * @return array{missing_date: int, zero_amount: int, missing_rate: int}
     */
    protected function emptyReasons(): array
    {
        return [
            'missing_date' => 0,
            'zero_amount' => 0,
            'missing_rate' => 0,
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
                if ($this->processItem(
                    ItemUsdtPrice::TYPE_INVOICE_ITEM,
                    (int) $item->InvoiceItemID,
                    $item->document_date,
                    (float) ($item->NetPrice ?? 0),
                    $reasons
                )) {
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
                if ($this->processItem(
                    ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM,
                    (int) $item->InventoryReceiptItemID,
                    $item->document_date,
                    (float) ($item->Price ?? 0),
                    $reasons
                )) {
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
    protected function syncInvoices(int $fiscalYearId, array &$reasons): int
    {
        $synced = 0;
        $lastId = 0;

        while (true) {
            $invoices = Invoice::query()
                ->select([
                    'InvoiceId',
                    'NetPrice',
                    'Date',
                ])
                ->where('FiscalYearRef', $fiscalYearId)
                ->where('InvoiceId', '>', $lastId)
                ->orderBy('InvoiceId')
                ->limit(500)
                ->get();

            if ($invoices->isEmpty()) {
                break;
            }

            foreach ($invoices as $invoice) {
                if ($this->processDocument(
                    DocumentUsdtPrice::TYPE_INVOICE,
                    (int) $invoice->InvoiceId,
                    $invoice->Date,
                    (float) ($invoice->NetPrice ?? 0),
                    $reasons
                )) {
                    $synced++;
                }
            }

            $lastId = (int) $invoices->last()->InvoiceId;
        }

        return $synced;
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     */
    protected function syncReceipts(int $fiscalYearId, array &$reasons): int
    {
        $synced = 0;
        $lastId = 0;

        while (true) {
            $receipts = InventoryReceipt::query()
                ->select([
                    'InventoryReceiptID',
                    'TotalPrice',
                    'Date',
                ])
                ->where('FiscalYearRef', $fiscalYearId)
                ->where('InventoryReceiptID', '>', $lastId)
                ->orderBy('InventoryReceiptID')
                ->limit(500)
                ->get();

            if ($receipts->isEmpty()) {
                break;
            }

            foreach ($receipts as $receipt) {
                if ($this->processDocument(
                    DocumentUsdtPrice::TYPE_INVENTORY_RECEIPT,
                    (int) $receipt->InventoryReceiptID,
                    $receipt->Date,
                    (float) ($receipt->TotalPrice ?? 0),
                    $reasons
                )) {
                    $synced++;
                }
            }

            $lastId = (int) $receipts->last()->InventoryReceiptID;
        }

        return $synced;
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     */
    protected function processItem(string $itemType, int $sepidarItemId, mixed $date, float $amountIrr, array &$reasons): bool
    {
        $payload = $this->resolveUsdtPayload($date, $amountIrr, $reasons);

        if ($payload === null) {
            return false;
        }

        ItemUsdtPrice::query()->updateOrCreate(
            [
                'item_type' => $itemType,
                'sepidar_item_id' => $sepidarItemId,
            ],
            $payload
        );

        return true;
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     */
    protected function processDocument(string $documentType, int $sepidarDocumentId, mixed $date, float $amountIrr, array &$reasons): bool
    {
        $payload = $this->resolveUsdtPayload($date, $amountIrr, $reasons);

        if ($payload === null) {
            return false;
        }

        DocumentUsdtPrice::query()->updateOrCreate(
            [
                'document_type' => $documentType,
                'sepidar_document_id' => $sepidarDocumentId,
            ],
            $payload
        );

        return true;
    }

    /**
     * Sepidar amounts and CurrencyRate::rate_irr are both in Rial.
     * price_usdt = amount_irr / rate_irr
     *
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     * @return array{rate_irr: int, price_usdt: float, rate_date: string}|null
     */
    protected function resolveUsdtPayload(mixed $date, float $amountIrr, array &$reasons): ?array
    {
        if (! $date) {
            $reasons['missing_date']++;

            return null;
        }

        if ($amountIrr <= 0) {
            $reasons['zero_amount']++;

            return null;
        }

        $rateDate = Carbon::parse($date)->startOfDay();
        $rateIrr = CurrencyRate::getRate($rateDate);

        if (! $rateIrr || $rateIrr <= 0) {
            $reasons['missing_rate']++;

            return null;
        }

        return [
            'rate_irr' => (int) $rateIrr,
            'price_usdt' => round($amountIrr / $rateIrr, 6),
            'rate_date' => $rateDate->toDateString(),
        ];
    }
}
