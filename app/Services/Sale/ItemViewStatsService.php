<?php

namespace App\Services\Sale;

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\ItemStockSummary;
use App\Models\Sepidar\SLS\InvoiceItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class ItemViewStatsService
{
    public const CACHE_TTL_MINUTES = 15;

    public static function cacheKey(int $itemId, string $suffix): string
    {
        return "sale_item_view_{$itemId}_{$suffix}";
    }

    public static function stockCacheKey(int $itemId, string $fiscalYearRef): string
    {
        return self::cacheKey($itemId, 'stock_'.$fiscalYearRef);
    }

    public static function clearCache(int $itemId, ?string $fiscalYearRef = null): void
    {
        foreach ([
            'purchase_qty',
            'purchase_count',
            'sale_qty',
            'sale_count',
            'purchases_by_supplier',
            'sales_by_customer',
        ] as $suffix) {
            Cache::forget(self::cacheKey($itemId, $suffix));
        }

        Cache::forget(self::cacheKey($itemId, 'stock'));

        $fiscalYearRef ??= (string) config('sepidar.FiscalYearRef');
        Cache::forget(self::stockCacheKey($itemId, $fiscalYearRef));

        Cache::forget("item_{$itemId}_last_purchase_price");
        Cache::forget("item_{$itemId}_last_purchase_fee");
        Cache::forget("item_{$itemId}_last_purchase_price_vat");
        Cache::forget("item_{$itemId}_last_sale_price");
        Cache::forget("item_{$itemId}_site_product");
        \App\Support\ItemVat::forget($itemId);
    }

    public function stock(int $itemId, string $fiscalYearRef): float
    {
        return (float) Cache::remember(
            self::stockCacheKey($itemId, $fiscalYearRef),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): float => (float) ItemStockSummary::query()
                ->where('ItemRef', $itemId)
                ->where('FiscalYearRef', $fiscalYearRef)
                ->sum('Quantity')
        );
    }

    public function totalPurchasesQuantity(int $itemId): float
    {
        return (float) Cache::remember(
            self::cacheKey($itemId, 'purchase_qty'),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): float => (float) InventoryReceiptItem::query()
                ->where('ItemRef', $itemId)
                ->sum('Quantity')
        );
    }

    public function totalPurchasesCount(int $itemId): int
    {
        return (int) Cache::remember(
            self::cacheKey($itemId, 'purchase_count'),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): int => (int) InventoryReceiptItem::query()
                ->where('ItemRef', $itemId)
                ->count()
        );
    }

    public function totalSalesQuantity(int $itemId): float
    {
        return (float) Cache::remember(
            self::cacheKey($itemId, 'sale_qty'),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): float => (float) InvoiceItem::query()
                ->where('ItemRef', $itemId)
                ->sum('Quantity')
        );
    }

    public function totalSalesCount(int $itemId): int
    {
        return (int) Cache::remember(
            self::cacheKey($itemId, 'sale_count'),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): int => (int) InvoiceItem::query()
                ->where('ItemRef', $itemId)
                ->count()
        );
    }

    /**
     * @return Collection<int, object>
     */
    public function purchasesBySupplier(int $itemId): Collection
    {
        $rows = Cache::remember(
            self::cacheKey($itemId, 'purchases_by_supplier'),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): array => InventoryReceiptItem::query()
                ->join('INV.InventoryReceipt', 'INV.InventoryReceiptItem.InventoryReceiptRef', '=', 'INV.InventoryReceipt.InventoryReceiptID')
                ->leftJoin('ACC.DL', 'INV.InventoryReceipt.DelivererDLRef', '=', 'ACC.DL.DLId')
                ->where('INV.InventoryReceiptItem.ItemRef', $itemId)
                ->where('INV.InventoryReceipt.IsReturn', 0)
                ->selectRaw('COALESCE(ACC.DL.Title, CAST(INV.InventoryReceipt.DelivererDLRef AS NVARCHAR(50))) as party_name, COUNT(DISTINCT INV.InventoryReceipt.InventoryReceiptID) as receipt_count, SUM(INV.InventoryReceiptItem.Quantity) as total_quantity')
                ->groupBy('ACC.DL.Title', 'INV.InventoryReceipt.DelivererDLRef')
                ->orderByDesc('total_quantity')
                ->get()
                ->map(fn ($row) => [
                    'party_name' => $row->party_name,
                    'receipt_count' => $row->receipt_count,
                    'total_quantity' => $row->total_quantity,
                ])
                ->all()
        );

        return collect($rows)->map(fn (array $row) => (object) $row);
    }

    /**
     * @return Collection<int, object>
     */
    public function salesByCustomer(int $itemId): Collection
    {
        $rows = Cache::remember(
            self::cacheKey($itemId, 'sales_by_customer'),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            fn (): array => InvoiceItem::query()
                ->join('SLS.Invoice', 'SLS.InvoiceItem.InvoiceRef', '=', 'SLS.Invoice.InvoiceId')
                ->where('SLS.InvoiceItem.ItemRef', $itemId)
                ->selectRaw('COALESCE(SLS.Invoice.CustomerRealName, N\'نامشخص\') as customer_name, COUNT(DISTINCT SLS.Invoice.InvoiceId) as invoice_count, SUM(SLS.InvoiceItem.Quantity) as total_quantity')
                ->groupBy('SLS.Invoice.CustomerRealName')
                ->orderByDesc('total_quantity')
                ->get()
                ->map(fn ($row) => [
                    'customer_name' => $row->customer_name,
                    'invoice_count' => $row->invoice_count,
                    'total_quantity' => $row->total_quantity,
                ])
                ->all()
        );

        return collect($rows)->map(fn (array $row) => (object) $row);
    }
}
