<?php

namespace App\Support;

final class Money
{
    public static function tomanToRial(float|int|string|null $toman): float
    {
        return (float) ($toman ?? 0) * 10;
    }

    public static function rialToToman(float|int|string|null $rial): float
    {
        return (float) ($rial ?? 0) / 10;
    }

    public static function formatRial(float|int|string|null $rial, int $decimals = 0): string
    {
        return number_format((float) ($rial ?? 0), $decimals).' '.__('app.rial');
    }

    public static function fetcherStoredTomanToRial(float|int|string|null $toman): ?float
    {
        if ($toman === null || $toman === '') {
            return null;
        }

        return self::tomanToRial($toman);
    }
}
