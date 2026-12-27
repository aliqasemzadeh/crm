<?php

namespace App\Services\Hr;

use App\Models\Calender\Day;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Morilog\Jalali\Jalalian;

/**
 * محاسبه کسر کار: هر بخشی از ساعت رسمی که با حضور، مرخصی یا مأموریت پوشش داده نشده باشد.
 */
class WorkDeficitCalculator
{
    public static function officialStart(): string
    {
        return Day::officialStart();
    }

    public static function officialEnd(): string
    {
        return Day::officialEnd();
    }

    public static function thursdayEnd(): string
    {
        return Day::thursdayEnd();
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function officialWindow(CarbonInterface $date): ?array
    {
        return Day::officialWindow($date);
    }

    /**
     * کسر کار یک روز (دقیقه).
     *
     * @param  Collection<int, Record>  $records  ترددهای همان روز
     */
    public function dayDeficitMinutes(CarbonInterface $date, Collection $records, ?DayRecord $dayRecord = null): int
    {
        return app(AttendanceCalculator::class)
            ->summarizeDay($date, $records, $dayRecord, live: true)
            ->deficitMinutes;
    }

    /**
     * کسر کار تجمعی یک کاربر در بازه (پیش‌فرض: از ابتدای ماه شمسی جاری تا امروز).
     */
    public function rangeDeficitMinutes(int $userId, ?CarbonInterface $from = null, ?CarbonInterface $to = null): int
    {
        $from = Carbon::parse(($from ?? Jalalian::now()->getFirstDayOfMonth()->toCarbon())->toDateString())->startOfDay();
        $to = Carbon::parse(($to ?? now())->toDateString())->endOfDay();
        if ($to->greaterThan(now()->endOfDay())) {
            $to = now()->endOfDay();
        }

        return app(AttendanceCalculator::class)
            ->rangeForUser($userId, $from, $to, live: true)
            ->deficitMinutes;
    }

    public static function format(int $minutes): string
    {
        return AttendanceCalculator::format($minutes);
    }
}
