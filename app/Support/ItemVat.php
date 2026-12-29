<?php

namespace App\Support;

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
        if ($item instanceof Item) {
            if (array_key_exists('TaxExemptPurchase', $item->getAttributes()) || isset($item->TaxExemptPurchase)) {
                return ! self::isExempt($item->TaxExemptPurchase);
            }

            return self::isPurchaseTaxableById((int) $item->ItemID);
        }

        if (is_array($item) && array_key_exists('TaxExemptPurchase', $item)) {
            return ! self::isExempt($item['TaxExemptPurchase']);
        }

        if (is_object($item) && array_key_exists('TaxExemptPurchase', get_object_vars($item))) {
            return ! self::isExempt($item->TaxExemptPurchase);
        }

        if (is_numeric($item)) {
            return self::isPurchaseTaxableById((int) $item);
        }

        return false;
    }

    public static function isPurchaseTaxableById(?int $itemId): bool
    {
        if ($itemId === null || $itemId <= 0) {
            return false;
        }

        return (bool) Cache::remember(
            self::cacheKey($itemId),
            now()->addMinutes(self::CACHE_TTL_MINUTES),
            function () use ($itemId): bool {
                $exempt = Item::query()->where('ItemID', $itemId)->value('TaxExemptPurchase');

                return $exempt !== null && ! self::isExempt($exempt);
            }
        );
    }

    public static function apply(float|int|string|null $amount, mixed $item): float
    {
        $value = (float) ($amount ?? 0);

        if ($value == 0.0 || ! self::isPurchaseTaxable($item)) {
            return $value;
        }

        return round($value * self::multiplier(), 4);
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
        $total = self::apply($base, $item);

        return [
            'base' => $base,
            'tax' => round($total - $base, 4),
            'total' => $total,
            'taxable' => self::isPurchaseTaxable($item),
        ];
    }

    /**
     * @param  array<int|string, float|int|string|null>  $feesByItemId
     * @return array<int, float>
     */
    public static function applyMap(array $feesByItemId): array
    {
        $result = [];

        foreach ($feesByItemId as $itemId => $fee) {
            $result[(int) $itemId] = self::applyForItemId($fee, (int) $itemId);
        }

        return $result;
    }

    public static function sqlAmount(string $amountExpression, string $exemptColumn = '[INV].[Item].[TaxExemptPurchase]'): string
    {
        $multiplier = self::multiplier();

        return "(CASE WHEN ISNULL({$exemptColumn}, 0) = 0 THEN ({$amountExpression}) * {$multiplier} ELSE ({$amountExpression}) END)";
    }

    public static function forget(?int $itemId = null): void
    {
        if ($itemId !== null) {
            Cache::forget(self::cacheKey($itemId));
        }
    }

    private static function isExempt(mixed $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private static function cacheKey(int $itemId): string
    {
        return 'item-purchase-vat-'.$itemId;
    }
}
