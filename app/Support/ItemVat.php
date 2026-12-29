<?php

namespace App\Support;

use App\Models\Sepidar\INV\InventoryReceiptItem;
use App\Models\Sepidar\INV\Item;
use Illuminate\Support\Facades\Cache;

final class ItemVat
{
    public const CACHE_TTL_MINUTES = 30;

    public static function percent(): float
    {
        return max(0, (float) config('sepidar.TaxPercent', 10));
    }

    public static function multiplier(): float
    {
        return 1 + (self::percent() / 100);
    }

    public static function isPurchaseTaxable(mixed $item): bool
    {
        $line = self::resolveReceiptLine($item);

        return $line !== null && self::lineHasVat($line);
    }

    public static function isPurchaseTaxableById(?int $itemId): bool
    {
        if ($itemId === null || $itemId <= 0) {
            return false;
        }

        return self::isPurchaseTaxable($itemId);
    }

    public static function apply(float|int|string|null $amount, mixed $item): float
    {
        $breakdown = self::breakdown($amount, $item);

        return $breakdown['total'];
    }

    public static function applyForItemId(float|int|string|null $amount, ?int $itemId): float
    {
        return self::apply($amount, $itemId);
    }

    public static function taxAmount(float|int|string|null $amount, mixed $item): float
    {
        return self::breakdown($amount, $item)['tax'];
    }

    /**
     * @return array{base: float, tax: float, total: float, taxable: bool}
     */
    public static function breakdown(float|int|string|null $amount, mixed $item): array
    {
        $base = (float) ($amount ?? 0);
        $line = self::resolveReceiptLine($item);
        $taxable = $line !== null && self::lineHasVat($line);
        $tax = ($base == 0.0 || ! $taxable) ? 0.0 : self::taxForAmount($base, $line);

        return [
            'base' => $base,
            'tax' => $tax,
            'total' => round($base + $tax, 4),
            'taxable' => $taxable,
        ];
    }

    public static function receiptCrmFee(mixed $line): float
    {
        return self::apply(self::numeric($line, 'Fee'), $line);
    }

    public static function receiptCrmPrice(mixed $line): float
    {
        return self::apply(self::numeric($line, 'Price'), $line);
    }

    public static function receiptFeeTax(mixed $line): float
    {
        return self::taxAmount(self::numeric($line, 'Fee'), $line);
    }

    public static function receiptPriceTax(mixed $line): float
    {
        return self::taxAmount(self::numeric($line, 'Price'), $line);
    }

    /**
     * @param  array<int|string, float|int|string|null>  $feesByItemId
     * @return array<int, float>
     */
    public static function applyMap(array $feesByItemId): array
    {
        $itemIds = [];

        foreach (array_keys($feesByItemId) as $itemId) {
            $itemIds[] = (int) $itemId;
        }

        self::prefetchLastReceiptLines($itemIds);

        $result = [];

        foreach ($feesByItemId as $itemId => $fee) {
            $result[(int) $itemId] = self::applyForItemId($fee, (int) $itemId);
        }

        return $result;
    }

    public static function sqlAmount(
        string $amountExpression,
        string $taxColumn = 'ri.[Tax]',
        string $quantityColumn = 'ri.[Quantity]',
        string $priceColumn = 'ri.[Price]',
        string $feeColumn = 'ri.[Fee]',
    ): string {
        return '(CASE'
            .' WHEN ISNULL('.$taxColumn.', 0) <= 0 THEN ('.$amountExpression.')'
            .' WHEN ISNULL('.$quantityColumn.', 0) > 0 AND ABS(('.$amountExpression.') - ISNULL('.$feeColumn.', 0)) < 0.0001'
            .' THEN ('.$amountExpression.') + (ISNULL('.$taxColumn.', 0) / '.$quantityColumn.')'
            .' WHEN ISNULL('.$priceColumn.', 0) > 0 AND ABS(('.$amountExpression.') - ISNULL('.$priceColumn.', 0)) < 0.0001'
            .' THEN ('.$amountExpression.') + ISNULL('.$taxColumn.', 0)'
            .' WHEN ISNULL('.$priceColumn.', 0) > 0'
            .' THEN ('.$amountExpression.') * (1 + (ISNULL('.$taxColumn.', 0) / '.$priceColumn.'))'
            .' ELSE ('.$amountExpression.')'
            .' END)';
    }

    public static function sqlLastPurchaseCrmFee(string $itemIdExpression = '[INV].[Item].[ItemID]', bool $excludeReturns = true): string
    {
        $returnJoin = $excludeReturns
            ? ' INNER JOIN [INV].[InventoryReceipt] AS rec ON rec.[InventoryReceiptID] = ri.[InventoryReceiptRef] AND rec.[IsReturn] = 0'
            : '';

        $crmFee = self::sqlAmount('ri.[Fee]');

        return '(SELECT TOP 1 '.$crmFee
            .' FROM [INV].[InventoryReceiptItem] AS ri'
            .$returnJoin
            .' WHERE ri.[ItemRef] = '.$itemIdExpression
            .' ORDER BY ri.[InventoryReceiptItemID] DESC)';
    }

    public static function forget(?int $itemId = null): void
    {
        if ($itemId !== null) {
            Cache::forget(self::cacheKey($itemId));
        }
    }

    public static function lineHasVat(mixed $line): bool
    {
        return self::numeric($line, 'Tax') > 0;
    }

    /**
     * @param  list<int>  $itemIds
     */
    public static function prefetchLastReceiptLines(array $itemIds): void
    {
        $missing = [];

        foreach (array_unique(array_filter($itemIds, fn (int $id): bool => $id > 0)) as $itemId) {
            if (! Cache::has(self::cacheKey($itemId))) {
                $missing[] = $itemId;
            }
        }

        if ($missing === []) {
            return;
        }

        $latestIds = InventoryReceiptItem::query()
            ->selectRaw('MAX([InventoryReceiptItemID]) as id')
            ->whereIn('ItemRef', $missing)
            ->whereHas('receipt')
            ->groupBy('ItemRef')
            ->pluck('id');

        $lines = $latestIds->isEmpty()
            ? collect()
            : InventoryReceiptItem::query()
                ->whereIn('InventoryReceiptItemID', $latestIds)
                ->get(['InventoryReceiptItemID', 'ItemRef', 'Fee', 'Price', 'Quantity', 'Tax'])
                ->keyBy(fn (InventoryReceiptItem $line): int => (int) $line->ItemRef);

        foreach ($missing as $itemId) {
            $line = $lines->get($itemId);
            Cache::put(
                self::cacheKey($itemId),
                $line === null ? self::emptyLine() : self::lineToArray($line),
                now()->addMinutes(self::CACHE_TTL_MINUTES)
            );
        }
    }

    private static function resolveReceiptLine(mixed $item): mixed
    {
        if ($item instanceof InventoryReceiptItem) {
            return $item;
        }

        if (is_array($item) && array_key_exists('Tax', $item)) {
            return $item;
        }

        if (is_object($item) && ! $item instanceof Item && array_key_exists('Tax', get_object_vars($item))) {
            return $item;
        }

        $itemId = null;

        if ($item instanceof Item) {
            $itemId = (int) $item->ItemID;
        } elseif (is_numeric($item)) {
            $itemId = (int) $item;
        } elseif (is_array($item) && isset($item['ItemID'])) {
            $itemId = (int) $item['ItemID'];
        } elseif (is_object($item) && isset($item->ItemID)) {
            $itemId = (int) $item->ItemID;
        }

        if ($itemId === null || $itemId <= 0) {
            return null;
        }

        return self::lastReceiptLine($itemId);
    }

    /**
     * @return array{Fee: float, Price: float, Quantity: float, Tax: float}|null
     */
    private static function lastReceiptLine(int $itemId): ?array
    {
        $cached = Cache::remember(
            self::cacheKey($itemId),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            function () use ($itemId): array {
                $line = InventoryReceiptItem::query()
                    ->where('ItemRef', $itemId)
                    ->whereHas('receipt')
                    ->latest('InventoryReceiptItemID')
                    ->first(['InventoryReceiptItemID', 'ItemRef', 'Fee', 'Price', 'Quantity', 'Tax']);

                return $line === null ? self::emptyLine() : self::lineToArray($line);
            }
        );

        if (! is_array($cached) || ($cached['missing'] ?? false) === true) {
            return null;
        }

        return $cached;
    }

    private static function taxForAmount(float $amount, mixed $line): float
    {
        $tax = self::numeric($line, 'Tax');
        $quantity = self::numeric($line, 'Quantity');
        $fee = self::numeric($line, 'Fee');
        $price = self::numeric($line, 'Price');

        if ($tax <= 0) {
            return 0.0;
        }

        if ($quantity > 0 && abs($amount - $fee) < 0.0001) {
            return round($tax / $quantity, 4);
        }

        if ($price > 0 && abs($amount - $price) < 0.0001) {
            return round($tax, 4);
        }

        if ($price > 0) {
            return round($amount * ($tax / $price), 4);
        }

        if ($fee > 0 && $quantity > 0) {
            return round($amount * ($tax / ($fee * $quantity)), 4);
        }

        return round($amount * (self::percent() / 100), 4);
    }

    private static function numeric(mixed $line, string $key): float
    {
        if (is_array($line)) {
            return (float) ($line[$key] ?? 0);
        }

        if (is_object($line)) {
            return (float) ($line->{$key} ?? 0);
        }

        return 0.0;
    }

    /**
     * @return array{Fee: float, Price: float, Quantity: float, Tax: float}
     */
    private static function lineToArray(InventoryReceiptItem $line): array
    {
        return [
            'Fee' => (float) ($line->Fee ?? 0),
            'Price' => (float) ($line->Price ?? 0),
            'Quantity' => (float) ($line->Quantity ?? 0),
            'Tax' => (float) ($line->Tax ?? 0),
            'missing' => false,
        ];
    }

    /**
     * @return array{Fee: float, Price: float, Quantity: float, Tax: float, missing: true}
     */
    private static function emptyLine(): array
    {
        return [
            'Fee' => 0.0,
            'Price' => 0.0,
            'Quantity' => 0.0,
            'Tax' => 0.0,
            'missing' => true,
        ];
    }

    private static function cacheKey(int $itemId): string
    {
        return 'item-purchase-vat-receipt-'.$itemId;
    }
}
