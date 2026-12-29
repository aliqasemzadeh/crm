<?php

namespace App\Support;

final class FetcherPriceCheck
{
    public const UNIT_MATCH_RATIO = 0.30;

    public const PRICE_GAP_PERCENT = 10.0;

    public static function outOfStock(?int $amount, ?string $detected, string $configured, int $floor, ?float $receiptFeeRial = null): array
    {
        $check = self::evaluate($amount, $detected, $configured, $floor, $receiptFeeRial);
        $check['status'] = __('app.out_of_stock');

        return $check;
    }

    public static function evaluate(?int $amount, ?string $detected, string $configured, int $floor, ?float $receiptFeeRial = null): array
    {
        $receiptToman = $receiptFeeRial !== null && $receiptFeeRial > 0 ? $receiptFeeRial / 10 : null;
        $inferred = null;

        if ($detected === null && $configured === 'auto') {
            $inferred = self::inferUnitFromReceipt($amount, $receiptFeeRial);
        }

        $unit = $detected ?? ($configured === 'auto' ? $inferred : $configured);
        $toman = match ($unit) {
            'rial' => $amount === null ? null : $amount / 10,
            'toman' => $amount,
            default => null,
        };
        $diffPercent = self::diffPercent($toman, $receiptToman);
        $status = match (true) {
            $amount === null => 'خطای دریافت',
            $amount <= 0 => 'مبلغ نامعتبر',
            $detected !== null && $configured !== 'auto' && $configured !== $detected => 'مغایرت واحد با تنظیمات',
            $toman === null => 'واحد نامشخص',
            $toman < $floor => 'زیر کف',
            default => 'قبول',
        };

        $basis = match (true) {
            $detected !== null => 'خروجی مشخص دریافت‌کننده',
            $configured !== 'auto' && $unit !== null => 'تنظیم دستی',
            $inferred !== null => 'مقایسه با ورودی انبار',
            default => 'بدون شاهد',
        };

        return compact('amount', 'unit', 'toman', 'floor', 'status') + [
            'basis' => $basis,
            'receipt_rial' => $receiptFeeRial,
            'receipt_toman' => $receiptToman,
            'diff_percent' => $diffPercent,
        ];
    }

    public static function inferUnitFromReceipt(?int $amount, ?float $receiptFeeRial): ?string
    {
        if ($amount === null || $amount <= 0 || $receiptFeeRial === null || $receiptFeeRial <= 0) {
            return null;
        }

        $receiptToman = $receiptFeeRial / 10;
        $rialDiff = abs($amount - $receiptFeeRial) / $receiptFeeRial;
        $tomanDiff = abs($amount - $receiptToman) / $receiptToman;

        if ($rialDiff <= $tomanDiff && $rialDiff <= self::UNIT_MATCH_RATIO) {
            return 'rial';
        }

        if ($tomanDiff < $rialDiff && $tomanDiff <= self::UNIT_MATCH_RATIO) {
            return 'toman';
        }

        return null;
    }

    public static function diffPercent(mixed $theirToman, mixed $ourToman): ?float
    {
        if ($theirToman === null || $ourToman === null || (float) $ourToman <= 0) {
            return null;
        }

        return round(abs((float) $theirToman - (float) $ourToman) / (float) $ourToman * 100, 1);
    }

    public static function hasPriceGap(?float $diffPercent): bool
    {
        return $diffPercent !== null && $diffPercent > self::PRICE_GAP_PERCENT;
    }

    public static function isOutOfStock(?string $message, mixed $lastTest): bool
    {
        $label = __('app.out_of_stock');
        $status = is_array($lastTest) ? ($lastTest['status'] ?? null) : null;

        return $message === $label || $status === $label;
    }

    /**
     * @return array{out_of_stock: bool, error: bool, gap: bool, toman: mixed, receipt_rial: ?float, receipt_toman: ?float, diff_percent: ?float, amount: mixed, unit: mixed, status: mixed}
     */
    public static function issueState(?string $message, mixed $price, mixed $lastTest, ?float $receiptFeeRial): array
    {
        $check = is_array($lastTest) ? $lastTest : [];
        $toman = $check['toman'] ?? null;
        $outOfStock = self::isOutOfStock($message, $lastTest);

        if ($toman === null && ! filled($message) && $price !== null && $price !== '') {
            $toman = (float) $price;
        }

        $receiptToman = $receiptFeeRial !== null && $receiptFeeRial > 0 ? $receiptFeeRial / 10 : null;
        $diffPercent = self::diffPercent($toman, $receiptToman);

        return [
            'out_of_stock' => $outOfStock,
            'error' => filled($message) && ! $outOfStock,
            'gap' => ! $outOfStock && self::hasPriceGap($diffPercent),
            'toman' => $toman,
            'receipt_rial' => $receiptFeeRial,
            'receipt_toman' => $receiptToman,
            'diff_percent' => $diffPercent,
            'amount' => $check['amount'] ?? null,
            'unit' => $check['unit'] ?? null,
            'status' => $check['status'] ?? null,
        ];
    }

    /**
     * @param  array{out_of_stock?: bool, error?: bool, gap?: bool}  $state
     */
    public static function listBucket(array $state): string
    {
        if ($state['out_of_stock'] ?? false) {
            return 'out_of_stock';
        }

        if (($state['error'] ?? false) || ($state['gap'] ?? false)) {
            return 'error';
        }

        return 'ok';
    }
}
