<?php

namespace App\Services\Sepidar;

use App\Models\CurrencyRate;
use App\Models\LastRecordCheck;
use App\Models\Sepidar\FMK\FiscalYear;
use App\Models\Sepidar\INV\InventoryReceipt;
use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\Local\DocumentUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPrice;
use App\Models\Sepidar\Local\ItemUsdtPriceStat;
use App\Models\Sepidar\Local\SLS\InvoiceProfit;
use App\Models\Sepidar\SLS\Invoice;
use App\Models\Sepidar\SLS\InvoiceItem;
use App\Support\ItemVat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class SyncItemUsdtPricesService
{
    /**
     * Sync line items first, then document totals, for a Jalali fiscal year (e.g. 1405).
     *
     * @return array{
     *     fiscal_year_id: int,
     *     items: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}},
     *     documents: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}},
     *     stats_rebuilt: int,
     *     profits: array{invoices: int, lines_synced: int}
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
     *     documents: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}},
     *     stats_rebuilt: int,
     *     profits: array{invoices: int, lines_synced: int}
     * }
     */
    public function syncByFiscalYearId(int $fiscalYearId): array
    {
        CurrencyRate::forgetRateCache(now());

        $itemReasons = $this->emptyReasons();
        $documentReasons = $this->emptyReasons();
        $touchedItemRefs = [];

        $itemInvoiceSynced = $this->syncInvoiceItems($fiscalYearId, $itemReasons, $touchedItemRefs);
        $itemReceiptSynced = $this->syncReceiptItems($fiscalYearId, $itemReasons, $touchedItemRefs);

        $documentInvoiceSynced = $this->syncInvoices($fiscalYearId, $documentReasons);
        $documentReceiptSynced = $this->syncReceipts($fiscalYearId, $documentReasons);

        $statsRebuilt = $this->rebuildStatsForItems(array_keys($touchedItemRefs));
        $this->advanceLastRecordCursors();

        $profits = $this->syncInvoiceProfitsByFiscalYearId($fiscalYearId);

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
            'stats_rebuilt' => $statsRebuilt,
            'profits' => [
                'invoices' => $profits['invoices'],
                'lines_synced' => $profits['lines_synced'],
            ],
        ];
    }

    /**
     * Sync a single invoice: line items, document total, then item stats.
     *
     * @return array{
     *     found: bool,
     *     items: int,
     *     document: bool,
     *     stats_rebuilt: int,
     *     skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}
     * }
     */
    public function syncInvoiceById(int $invoiceId): array
    {
        CurrencyRate::forgetRateCache(now());

        $reasons = $this->emptyReasons();
        $touchedItemRefs = [];

        $invoice = Invoice::query()
            ->select(['InvoiceId', 'NetPrice', 'Date'])
            ->where('InvoiceId', $invoiceId)
            ->first();

        if (! $invoice) {
            return [
                'found' => false,
                'items' => 0,
                'document' => false,
                'stats_rebuilt' => 0,
                'skip_reasons' => $reasons,
            ];
        }

        $itemsSynced = 0;

        $lineItems = InvoiceItem::query()
            ->select([
                'InvoiceItemID',
                'ItemRef',
                'Fee',
            ])
            ->where('InvoiceRef', $invoiceId)
            ->orderBy('InvoiceItemID')
            ->get();

        foreach ($lineItems as $item) {
            if ($this->processItem(
                ItemUsdtPrice::TYPE_INVOICE_ITEM,
                (int) $item->InvoiceItemID,
                $item->ItemRef !== null ? (int) $item->ItemRef : null,
                $invoice->Date,
                (float) ($item->Fee ?? 0),
                $reasons,
                $touchedItemRefs
            )) {
                $itemsSynced++;
            }
        }

        $documentSynced = $this->processDocument(
            DocumentUsdtPrice::TYPE_INVOICE,
            (int) $invoice->InvoiceId,
            $invoice->Date,
            (float) ($invoice->NetPrice ?? 0),
            $reasons
        );

        $statsRebuilt = $this->rebuildStatsForItems(array_keys($touchedItemRefs));
        $profitsSynced = $this->syncInvoiceProfitsForInvoice((int) $invoice->InvoiceId);

        return [
            'found' => true,
            'items' => $itemsSynced,
            'document' => $documentSynced,
            'stats_rebuilt' => $statsRebuilt,
            'profits' => $profitsSynced,
            'skip_reasons' => $reasons,
        ];
    }

    /**
     * Sync a single inventory receipt: line items, document total, then item stats.
     *
     * @return array{
     *     found: bool,
     *     items: int,
     *     document: bool,
     *     stats_rebuilt: int,
     *     skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}
     * }
     */
    public function syncInventoryReceiptById(int $receiptId): array
    {
        $reasons = $this->emptyReasons();
        $touchedItemRefs = [];

        $receipt = InventoryReceipt::query()
            ->select(['InventoryReceiptID', 'TotalPrice', 'Date'])
            ->where('InventoryReceiptID', $receiptId)
            ->first();

        if (! $receipt) {
            return [
                'found' => false,
                'items' => 0,
                'document' => false,
                'stats_rebuilt' => 0,
                'skip_reasons' => $reasons,
            ];
        }

        CurrencyRate::forgetRateCache(now());
        if ($receipt->Date) {
            CurrencyRate::forgetRateCache($receipt->Date);
        }

        $itemsSynced = 0;

        $lineItems = InventoryReceiptItem::query()
            ->select([
                'InventoryReceiptItemID',
                'ItemRef',
                'Fee',
                'Price',
                'Quantity',
                'Tax',
            ])
            ->where('InventoryReceiptRef', $receiptId)
            ->orderBy('InventoryReceiptItemID')
            ->get();

        foreach ($lineItems as $item) {
            if ($this->processItem(
                ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM,
                (int) $item->InventoryReceiptItemID,
                $item->ItemRef !== null ? (int) $item->ItemRef : null,
                $receipt->Date,
                ItemVat::receiptCrmFee($item),
                $reasons,
                $touchedItemRefs
            )) {
                $itemsSynced++;
            }
        }

        $documentSynced = $this->processDocument(
            DocumentUsdtPrice::TYPE_INVENTORY_RECEIPT,
            (int) $receipt->InventoryReceiptID,
            $receipt->Date,
            $this->receiptCrmTotal((int) $receipt->InventoryReceiptID, (float) ($receipt->TotalPrice ?? 0)),
            $reasons
        );

        $statsRebuilt = $this->rebuildStatsForItems(array_keys($touchedItemRefs));

        return [
            'found' => true,
            'items' => $itemsSynced,
            'document' => $documentSynced,
            'stats_rebuilt' => $statsRebuilt,
            'skip_reasons' => $reasons,
        ];
    }

    /**
     * Incrementally sync new invoice/receipt line items using LastRecordCheck cursors.
     *
     * @return array{
     *     items: array{invoices: int, receipts: int, skipped: int, skip_reasons: array{missing_date: int, zero_amount: int, missing_rate: int}},
     *     stats_rebuilt: int
     * }
     */
    public function syncIncremental(): array
    {
        CurrencyRate::forgetRateCache(now());

        $itemReasons = $this->emptyReasons();
        $touchedItemRefs = [];

        $itemInvoiceSynced = $this->syncInvoiceItemsIncremental($itemReasons, $touchedItemRefs);
        $itemReceiptSynced = $this->syncReceiptItemsIncremental($itemReasons, $touchedItemRefs);

        $statsRebuilt = $this->rebuildStatsForItems(array_keys($touchedItemRefs));

        return [
            'items' => [
                'invoices' => $itemInvoiceSynced,
                'receipts' => $itemReceiptSynced,
                'skipped' => array_sum($itemReasons),
                'skip_reasons' => $itemReasons,
            ],
            'stats_rebuilt' => $statsRebuilt,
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
     * @param  array<int, true>  $touchedItemRefs
     */
    protected function syncInvoiceItems(int $fiscalYearId, array &$reasons, array &$touchedItemRefs): int
    {
        $synced = 0;
        $lastId = 0;

        while (true) {
            $items = InvoiceItem::query()
                ->select([
                    'SLS.InvoiceItem.InvoiceItemID',
                    'SLS.InvoiceItem.ItemRef',
                    'SLS.InvoiceItem.Fee',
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
                    $item->ItemRef !== null ? (int) $item->ItemRef : null,
                    $item->document_date,
                    (float) ($item->Fee ?? 0),
                    $reasons,
                    $touchedItemRefs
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
     * @param  array<int, true>  $touchedItemRefs
     */
    protected function syncReceiptItems(int $fiscalYearId, array &$reasons, array &$touchedItemRefs): int
    {
        $synced = 0;
        $lastId = 0;

        while (true) {
            $items = InventoryReceiptItem::query()
                ->select([
                    'INV.InventoryReceiptItem.InventoryReceiptItemID',
                    'INV.InventoryReceiptItem.ItemRef',
                    'INV.InventoryReceiptItem.Fee',
                    'INV.InventoryReceiptItem.Price',
                    'INV.InventoryReceiptItem.Quantity',
                    'INV.InventoryReceiptItem.Tax',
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
                    $item->ItemRef !== null ? (int) $item->ItemRef : null,
                    $item->document_date,
                    ItemVat::receiptCrmFee($item),
                    $reasons,
                    $touchedItemRefs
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
     * @param  array<int, true>  $touchedItemRefs
     */
    protected function syncInvoiceItemsIncremental(array &$reasons, array &$touchedItemRefs): int
    {
        $lastRecord = LastRecordCheck::query()->firstOrCreate(
            ['model' => ItemUsdtPrice::LAST_RECORD_INVOICE_ITEM],
            ['last_record_id' => 0]
        );

        if ((int) $lastRecord->last_record_id === 0) {
            $maxId = (int) (InvoiceItem::query()->max('InvoiceItemID') ?? 0);
            $lastRecord->last_record_id = $maxId;
            $lastRecord->save();

            return 0;
        }

        $synced = 0;
        $lastId = (int) $lastRecord->last_record_id;

        while (true) {
            $items = InvoiceItem::query()
                ->select([
                    'SLS.InvoiceItem.InvoiceItemID',
                    'SLS.InvoiceItem.ItemRef',
                    'SLS.InvoiceItem.Fee',
                    'SLS.Invoice.Date as document_date',
                ])
                ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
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
                    $item->ItemRef !== null ? (int) $item->ItemRef : null,
                    $item->document_date,
                    (float) ($item->Fee ?? 0),
                    $reasons,
                    $touchedItemRefs
                )) {
                    $synced++;
                }
            }

            $lastId = (int) $items->last()->InvoiceItemID;
            $lastRecord->last_record_id = $lastId;
            $lastRecord->save();
        }

        return $synced;
    }

    /**
     * @param  array{missing_date: int, zero_amount: int, missing_rate: int}  $reasons
     * @param  array<int, true>  $touchedItemRefs
     */
    protected function syncReceiptItemsIncremental(array &$reasons, array &$touchedItemRefs): int
    {
        $lastRecord = LastRecordCheck::query()->firstOrCreate(
            ['model' => ItemUsdtPrice::LAST_RECORD_INVENTORY_RECEIPT_ITEM],
            ['last_record_id' => 0]
        );

        if ((int) $lastRecord->last_record_id === 0) {
            $maxId = (int) (InventoryReceiptItem::query()->max('InventoryReceiptItemID') ?? 0);
            $lastRecord->last_record_id = $maxId;
            $lastRecord->save();

            return 0;
        }

        $synced = 0;
        $lastId = (int) $lastRecord->last_record_id;

        while (true) {
            $items = InventoryReceiptItem::query()
                ->select([
                    'INV.InventoryReceiptItem.InventoryReceiptItemID',
                    'INV.InventoryReceiptItem.ItemRef',
                    'INV.InventoryReceiptItem.Fee',
                    'INV.InventoryReceiptItem.Price',
                    'INV.InventoryReceiptItem.Quantity',
                    'INV.InventoryReceiptItem.Tax',
                    'INV.InventoryReceipt.Date as document_date',
                ])
                ->join(
                    'INV.InventoryReceipt',
                    'INV.InventoryReceiptItem.InventoryReceiptRef',
                    '=',
                    'INV.InventoryReceipt.InventoryReceiptID'
                )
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
                    $item->ItemRef !== null ? (int) $item->ItemRef : null,
                    $item->document_date,
                    ItemVat::receiptCrmFee($item),
                    $reasons,
                    $touchedItemRefs
                )) {
                    $synced++;
                }
            }

            $lastId = (int) $items->last()->InventoryReceiptItemID;
            $lastRecord->last_record_id = $lastId;
            $lastRecord->save();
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
                    $this->receiptCrmTotal((int) $receipt->InventoryReceiptID, (float) ($receipt->TotalPrice ?? 0)),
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
     * @param  array<int, true>  $touchedItemRefs
     */
    protected function processItem(
        string $itemType,
        int $sepidarItemId,
        ?int $itemRef,
        mixed $date,
        float $amountIrr,
        array &$reasons,
        array &$touchedItemRefs
    ): bool {
        $payload = $this->resolveUsdtPayload($date, $amountIrr, $reasons);

        if ($payload === null) {
            return false;
        }

        $payload['item_ref'] = $itemRef;

        ItemUsdtPrice::query()->updateOrCreate(
            [
                'item_type' => $itemType,
                'sepidar_item_id' => $sepidarItemId,
            ],
            $payload
        );

        if ($itemRef !== null && $itemRef > 0) {
            $touchedItemRefs[$itemRef] = true;
        }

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
     * Sepidar amounts and CurrencyRate::rate_irr are both in Rial (not Toman).
     * ItemUsdtPrice uses unit Fee; DocumentUsdtPrice uses document totals.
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

    /**
     * @param  list<int>  $itemIds
     */
    public function rebuildStatsForItems(array $itemIds): int
    {
        $itemIds = array_values(array_unique(array_filter($itemIds, fn ($id) => (int) $id > 0)));

        if ($itemIds === []) {
            return 0;
        }

        $rebuilt = 0;

        foreach (array_chunk($itemIds, 200) as $chunk) {
            $prices = ItemUsdtPrice::query()
                ->whereIn('item_ref', $chunk)
                ->whereNotNull('item_ref')
                ->orderBy('rate_date')
                ->orderBy('sepidar_item_id')
                ->get(['item_type', 'item_ref', 'sepidar_item_id', 'price_usdt', 'rate_date']);

            $grouped = $prices->groupBy('item_ref');

            foreach ($chunk as $itemId) {
                $rows = $grouped->get($itemId, collect());
                $payload = $this->buildStatPayload((int) $itemId, $rows);

                ItemUsdtPriceStat::query()->updateOrCreate(
                    ['item_id' => (int) $itemId],
                    $payload
                );

                $rebuilt++;
            }
        }

        return $rebuilt;
    }

    /**
     * @param  Collection<int, ItemUsdtPrice>  $rows
     * @return array<string, mixed>
     */
    protected function buildStatPayload(int $itemId, Collection $rows): array
    {
        $purchaseRows = $rows->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)->values();
        $saleRows = $rows->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)->values();

        return array_merge(
            ['item_id' => $itemId],
            $this->sideStats($purchaseRows, 'purchase'),
            $this->sideStats($saleRows, 'sale'),
        );
    }

    /**
     * @param  Collection<int, ItemUsdtPrice>  $rows
     * @return array<string, mixed>
     */
    protected function sideStats(Collection $rows, string $prefix): array
    {
        if ($rows->isEmpty()) {
            return [
                "{$prefix}_avg_usdt" => null,
                "{$prefix}_min_usdt" => null,
                "{$prefix}_min_date" => null,
                "{$prefix}_max_usdt" => null,
                "{$prefix}_max_date" => null,
                "{$prefix}_first_usdt" => null,
                "{$prefix}_first_date" => null,
                "{$prefix}_last_usdt" => null,
                "{$prefix}_last_date" => null,
            ];
        }

        $ordered = $rows->sortBy(function ($row) {
            $date = $row->rate_date?->format('Y-m-d') ?? (string) $row->rate_date;

            return sprintf('%s-%020d', $date, (int) $row->sepidar_item_id);
        })->values();

        $first = $ordered->first();
        $last = $ordered->last();

        $min = $ordered->reduce(function (?ItemUsdtPrice $carry, ItemUsdtPrice $row) {
            if ($carry === null) {
                return $row;
            }

            $rowPrice = (float) $row->price_usdt;
            $carryPrice = (float) $carry->price_usdt;

            if ($rowPrice < $carryPrice) {
                return $row;
            }

            if ($rowPrice > $carryPrice) {
                return $carry;
            }

            return $this->preferEarlierPriceRow($carry, $row);
        }, null);

        $max = $ordered->reduce(function (?ItemUsdtPrice $carry, ItemUsdtPrice $row) {
            if ($carry === null) {
                return $row;
            }

            $rowPrice = (float) $row->price_usdt;
            $carryPrice = (float) $carry->price_usdt;

            if ($rowPrice > $carryPrice) {
                return $row;
            }

            if ($rowPrice < $carryPrice) {
                return $carry;
            }

            return $this->preferEarlierPriceRow($carry, $row);
        }, null);

        return [
            "{$prefix}_avg_usdt" => round((float) $ordered->avg('price_usdt'), 6),
            "{$prefix}_min_usdt" => $min->price_usdt,
            "{$prefix}_min_date" => $min->rate_date?->toDateString() ?? $min->rate_date,
            "{$prefix}_max_usdt" => $max->price_usdt,
            "{$prefix}_max_date" => $max->rate_date?->toDateString() ?? $max->rate_date,
            "{$prefix}_first_usdt" => $first->price_usdt,
            "{$prefix}_first_date" => $first->rate_date?->toDateString() ?? $first->rate_date,
            "{$prefix}_last_usdt" => $last->price_usdt,
            "{$prefix}_last_date" => $last->rate_date?->toDateString() ?? $last->rate_date,
        ];
    }

    protected function preferEarlierPriceRow(ItemUsdtPrice $current, ItemUsdtPrice $candidate): ItemUsdtPrice
    {
        $currentDate = $current->rate_date?->format('Y-m-d') ?? (string) $current->rate_date;
        $candidateDate = $candidate->rate_date?->format('Y-m-d') ?? (string) $candidate->rate_date;

        if ($candidateDate < $currentDate) {
            return $candidate;
        }

        if ($candidateDate > $currentDate) {
            return $current;
        }

        return (int) $candidate->sepidar_item_id < (int) $current->sepidar_item_id
            ? $candidate
            : $current;
    }

    /**
     * Recalculate InvoiceProfit rows for every invoice in a fiscal year.
     *
     * @return array{fiscal_year_id: int, invoices: int, lines_synced: int}
     */
    public function syncInvoiceProfitsByFiscalYearId(int $fiscalYearId): array
    {
        $invoiceIds = Invoice::query()
            ->where('FiscalYearRef', $fiscalYearId)
            ->orderBy('InvoiceId')
            ->pluck('InvoiceId')
            ->map(fn ($id) => (int) $id)
            ->all();

        $linesSynced = 0;

        foreach ($invoiceIds as $invoiceId) {
            $linesSynced += $this->syncInvoiceProfitsForInvoice($invoiceId);
        }

        $this->forgetPerformanceInvoiceCache($fiscalYearId);

        return [
            'fiscal_year_id' => $fiscalYearId,
            'invoices' => count($invoiceIds),
            'lines_synced' => $linesSynced,
        ];
    }

    /**
     * Recalculate InvoiceProfit rows for a Jalali fiscal year title (e.g. 1405).
     *
     * @return array{fiscal_year_id: int, invoices: int, lines_synced: int}
     */
    public function syncInvoiceProfitsByJalaliYear(int $jalaliYear): array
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

        return $this->syncInvoiceProfitsByFiscalYearId($fiscalYearId);
    }

    public function forgetPerformanceInvoiceCache(int|string|null $fiscalYearRef = null): void
    {
        if ($fiscalYearRef !== null) {
            Cache::forget("admin_performance_invoice_stats_v2_{$fiscalYearRef}");
            Cache::forget("admin_performance_invoice_usdt_stats_{$fiscalYearRef}");

            return;
        }

        Cache::forget('admin_performance_invoice_stats_v2_'.config('sepidar.FiscalYearRef'));
        Cache::forget('admin_performance_invoice_usdt_stats_'.config('sepidar.FiscalYearRef'));
    }

    /**
     * Build/store per-line invoice profits in Rial + USDT.
     *
     * Sell USDT aligns with DocumentUsdtPrice: line NetPrice / sell_rate_irr.
     * Buy USDT uses latest warehouse receipt unit USDT × quantity (fallback: ItemUsdtPriceStat).
     */
    public function syncInvoiceProfitsForInvoice(int $invoiceId): int
    {
        $invoice = Invoice::query()
            ->select(['InvoiceId', 'Date', 'CreationDate'])
            ->where('InvoiceId', $invoiceId)
            ->first();

        if (! $invoice) {
            return 0;
        }

        $lineItems = InvoiceItem::query()
            ->select(['InvoiceItemID', 'ItemRef', 'Quantity', 'NetPrice'])
            ->where('InvoiceRef', $invoiceId)
            ->orderBy('InvoiceItemID')
            ->get();

        if ($lineItems->isEmpty()) {
            return 0;
        }

        $invoiceItemIds = $lineItems->pluck('InvoiceItemID')->map(fn ($id) => (int) $id)->all();
        $itemRefs = $lineItems->pluck('ItemRef')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        $sellUsdtRows = ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)
            ->whereIn('sepidar_item_id', $invoiceItemIds)
            ->get()
            ->keyBy(fn (ItemUsdtPrice $row) => (int) $row->sepidar_item_id);

        $stats = ItemUsdtPriceStat::query()
            ->whereIn('item_id', $itemRefs)
            ->get()
            ->keyBy(fn (ItemUsdtPriceStat $row) => (int) $row->item_id);

        $cutoff = Carbon::parse($invoice->CreationDate ?? $invoice->Date)->startOfDay();
        $fallbackSellRateIrr = (int) (CurrencyRate::getRate($invoice->Date) ?? 0);
        $synced = 0;

        foreach ($lineItems as $line) {
            $invoiceItemId = (int) $line->InvoiceItemID;
            $itemRef = $line->ItemRef !== null ? (int) $line->ItemRef : null;
            $quantity = (float) ($line->Quantity ?? 0);
            $sellPriceIrr = (float) ($line->NetPrice ?? 0);

            // Same basis as DocumentUsdtPrice: amount_irr / rate_irr (line NetPrice).
            $sellUsdtRow = $sellUsdtRows->get($invoiceItemId);
            $sellRateIrr = $sellUsdtRow?->rate_irr ? (int) $sellUsdtRow->rate_irr : $fallbackSellRateIrr;
            $sellPriceUsdt = $sellRateIrr > 0
                ? round($sellPriceIrr / $sellRateIrr, 6)
                : null;

            $buyReceiptItem = null;
            $buyUsdtRow = null;

            if ($itemRef) {
                // Latest warehouse receipt before invoice (not max Fee).
                $buyUsdtRow = ItemUsdtPrice::query()
                    ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
                    ->where('item_ref', $itemRef)
                    ->where('rate_date', '<=', $cutoff->toDateString())
                    ->orderByDesc('rate_date')
                    ->orderByDesc('sepidar_item_id')
                    ->first();

                if ($buyUsdtRow) {
                    $buyReceiptItem = InventoryReceiptItem::query()
                        ->with('receipt:InventoryReceiptID,Date')
                        ->where('InventoryReceiptItemID', (int) $buyUsdtRow->sepidar_item_id)
                        ->first();
                }

                if (! $buyReceiptItem) {
                    $buyReceiptItem = InventoryReceiptItem::query()
                        ->select('INV.InventoryReceiptItem.*')
                        ->join(
                            'INV.InventoryReceipt',
                            'INV.InventoryReceiptItem.InventoryReceiptRef',
                            '=',
                            'INV.InventoryReceipt.InventoryReceiptID'
                        )
                        ->with('receipt:InventoryReceiptID,Date')
                        ->where('INV.InventoryReceiptItem.ItemRef', $itemRef)
                        ->where('INV.InventoryReceipt.Date', '<=', $cutoff)
                        ->where('INV.InventoryReceipt.IsReturn', 0)
                        ->orderByDesc('INV.InventoryReceipt.Date')
                        ->orderByDesc('INV.InventoryReceiptItem.InventoryReceiptItemID')
                        ->first();
                }
            }

            $buyFeeIrr = $buyReceiptItem
                ? ItemVat::receiptCrmFee($buyReceiptItem)
                : null;
            $buyPriceIrr = ($buyFeeIrr !== null && $quantity > 0) ? $buyFeeIrr * $quantity : null;

            $buyPriceUsdt = null;
            $buyRateIrr = null;
            $buyReceiptItemId = $buyReceiptItem ? (int) $buyReceiptItem->InventoryReceiptItemID : null;
            $buyUnitUsdt = null;

            if ($buyUsdtRow) {
                $buyRateIrr = (int) $buyUsdtRow->rate_irr;
                $buyUnitUsdt = (float) $buyUsdtRow->price_usdt;
            } elseif ($buyReceiptItemId) {
                $buyUsdtRow = ItemUsdtPrice::query()
                    ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
                    ->where('sepidar_item_id', $buyReceiptItemId)
                    ->first();

                if ($buyUsdtRow) {
                    $buyRateIrr = (int) $buyUsdtRow->rate_irr;
                    $buyUnitUsdt = (float) $buyUsdtRow->price_usdt;
                }
            }

            if ($buyUnitUsdt === null && $itemRef && $stats->has($itemRef)) {
                $stat = $stats->get($itemRef);
                $buyUnitUsdt = $stat->purchase_last_usdt !== null
                    ? (float) $stat->purchase_last_usdt
                    : ($stat->purchase_avg_usdt !== null ? (float) $stat->purchase_avg_usdt : null);
            }

            if ($buyUnitUsdt !== null && $quantity > 0) {
                $buyPriceUsdt = round($buyUnitUsdt * $quantity, 6);
            } elseif ($buyPriceIrr !== null) {
                $buyDate = $buyReceiptItem?->receipt?->Date ?? $invoice->Date;
                $buyRateIrr = (int) (CurrencyRate::getRate($buyDate) ?? 0);

                if ($buyRateIrr > 0) {
                    $buyPriceUsdt = round($buyPriceIrr / $buyRateIrr, 6);
                }
            }

            $profitIrr = ($buyPriceIrr !== null) ? $sellPriceIrr - $buyPriceIrr : null;
            $profitUsdt = ($buyPriceUsdt !== null && $sellPriceUsdt !== null)
                ? round($sellPriceUsdt - $buyPriceUsdt, 6)
                : null;

            InvoiceProfit::query()->updateOrCreate(
                ['invoice_item_ref' => $invoiceItemId],
                [
                    'invoice_ref' => $invoiceId,
                    'item_ref' => $itemRef,
                    'buy_receipt_item_ref' => $buyReceiptItemId,
                    'buy_fee_irr' => $buyFeeIrr,
                    'buy_price_irr' => $buyPriceIrr,
                    'sell_price_irr' => $sellPriceIrr,
                    'profit_irr' => $profitIrr,
                    'buy_price_usdt' => $buyPriceUsdt,
                    'sell_price_usdt' => $sellPriceUsdt,
                    'profit_usdt' => $profitUsdt,
                    'buy_rate_irr' => $buyRateIrr,
                    'sell_rate_irr' => $sellRateIrr > 0 ? $sellRateIrr : null,
                ]
            );

            $synced++;
        }

        return $synced;
    }

    protected function bumpLastRecord(string $model, int $id): void
    {
        $record = LastRecordCheck::query()->firstOrCreate(
            ['model' => $model],
            ['last_record_id' => 0]
        );

        if ($id > (int) $record->last_record_id) {
            $record->last_record_id = $id;
            $record->save();
        }
    }

    /**
     * Ensure USDT unit prices + stats exist for one Sepidar item.
     * Fast path when ItemUsdtPriceStat already exists; otherwise calculate then rebuild.
     *
     * @return array{ready: bool, calculated: bool, items: int, stats_rebuilt: int}
     */
    public function ensureItemUsdtData(int $itemId): array
    {
        if ($itemId <= 0) {
            return ['ready' => false, 'calculated' => false, 'items' => 0, 'stats_rebuilt' => 0];
        }

        CurrencyRate::forgetRateCache(now());

        $reasons = $this->emptyReasons();
        $touchedItemRefs = [];
        $synced = 0;

        // Always re-process with unit Fee so stale Price-based rows get corrected.
        $invoiceItems = InvoiceItem::query()
            ->select([
                'SLS.InvoiceItem.InvoiceItemID',
                'SLS.InvoiceItem.ItemRef',
                'SLS.InvoiceItem.Fee',
                'SLS.Invoice.Date as document_date',
            ])
            ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
            ->where('SLS.InvoiceItem.ItemRef', $itemId)
            ->orderBy('SLS.InvoiceItem.InvoiceItemID')
            ->get();

        foreach ($invoiceItems as $item) {
            if ($this->processItem(
                ItemUsdtPrice::TYPE_INVOICE_ITEM,
                (int) $item->InvoiceItemID,
                $itemId,
                $item->document_date,
                (float) ($item->Fee ?? 0),
                $reasons,
                $touchedItemRefs
            )) {
                $synced++;
            }
        }

        $receiptItems = InventoryReceiptItem::query()
            ->select([
                'INV.InventoryReceiptItem.InventoryReceiptItemID',
                'INV.InventoryReceiptItem.ItemRef',
                'INV.InventoryReceiptItem.Fee',
                'INV.InventoryReceiptItem.Price',
                'INV.InventoryReceiptItem.Quantity',
                'INV.InventoryReceiptItem.Tax',
                'INV.InventoryReceipt.Date as document_date',
            ])
            ->join(
                'INV.InventoryReceipt',
                'INV.InventoryReceiptItem.InventoryReceiptRef',
                '=',
                'INV.InventoryReceipt.InventoryReceiptID'
            )
            ->where('INV.InventoryReceiptItem.ItemRef', $itemId)
            ->where('INV.InventoryReceipt.IsReturn', 0)
            ->orderBy('INV.InventoryReceiptItem.InventoryReceiptItemID')
            ->get();

        foreach ($receiptItems as $item) {
            if ($this->processItem(
                ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM,
                (int) $item->InventoryReceiptItemID,
                $itemId,
                $item->document_date,
                ItemVat::receiptCrmFee($item),
                $reasons,
                $touchedItemRefs
            )) {
                $synced++;
            }
        }

        $statsRebuilt = $this->rebuildStatsForItems([$itemId]);

        return [
            'ready' => true,
            'calculated' => $synced > 0 || $statsRebuilt > 0,
            'items' => $synced,
            'stats_rebuilt' => $statsRebuilt,
        ];
    }

    protected function receiptCrmTotal(int $receiptId, float $fallback = 0): float
    {
        $receipt = InventoryReceipt::query()
            ->with(['items.item'])
            ->find($receiptId);

        if (! $receipt) {
            return $fallback;
        }

        return $receipt->crmTotalPrice();
    }

    /**
     * Ensure incremental cursors are at least at the global max Sepidar IDs already synced.
     */
    protected function advanceLastRecordCursors(): void
    {
        $maxInvoiceItemId = (int) ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVOICE_ITEM)
            ->max('sepidar_item_id');

        $maxReceiptItemId = (int) ItemUsdtPrice::query()
            ->where('item_type', ItemUsdtPrice::TYPE_INVENTORY_RECEIPT_ITEM)
            ->max('sepidar_item_id');

        if ($maxInvoiceItemId > 0) {
            $this->bumpLastRecord(ItemUsdtPrice::LAST_RECORD_INVOICE_ITEM, $maxInvoiceItemId);
        }

        if ($maxReceiptItemId > 0) {
            $this->bumpLastRecord(ItemUsdtPrice::LAST_RECORD_INVENTORY_RECEIPT_ITEM, $maxReceiptItemId);
        }
    }
}
