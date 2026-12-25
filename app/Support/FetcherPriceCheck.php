<?php

namespace App\Support;

final class FetcherPriceCheck
{
    public static function evaluate(?int $amount, ?string $detected, string $configured, int $floor): array
    {
        $unit = $detected ?? ($configured === 'auto' ? null : $configured);
        $toman = match ($unit) {
            'rial' => $amount === null ? null : $amount / 10,
            'toman' => $amount,
            default => null,
        };
        $status = match (true) {
            $amount === null => 'خطای دریافت',
            $amount <= 0 => 'مبلغ نامعتبر',
            $detected !== null && $configured !== 'auto' && $configured !== $detected => 'مغایرت واحد با تنظیمات',
            $toman === null => 'واحد نامشخص',
            $toman < $floor => 'زیر کف',
            default => 'قبول',
        };

        return compact('amount', 'unit', 'toman', 'floor', 'status') + [
            'basis' => $detected !== null ? 'خروجی مشخص دریافت‌کننده' : ($unit ? 'تنظیم دستی' : 'بدون شاهد'),
        ];
    }
}
