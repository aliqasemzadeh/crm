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
 * محاسبه کسر کار: هر بخشی از ساعت رسمی (پیش‌فرض ۰۹:۰۰ تا ۱۸:۰۰، پنجشنبه تا ۱۴:۰۰؛ از config/hr.php)
 * که با حضور، مرخصی یا مأموریت پوشش داده نشده باشد کسر کار است.
 */
class WorkDeficitCalculator
{
    public static function officialStart(): string
    {
        return (string) config('hr.work_start', '09:00');
    }

    public static function officialEnd(): string
    {
        return (string) config('hr.work_end', '18:00');
    }

    public static function thursdayEnd(): string
    {
        return (string) config('hr.thursday_end', '14:00');
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public function officialWindow(CarbonInterface $date): ?array
    {
        $day = Carbon::parse($date->toDateString());

        if (Day::isNonWorkingDay($day)) {
            return null;
        }

        $start = $day->copy()->setTimeFromTimeString(self::officialStart());
        $end = $day->copy()->setTimeFromTimeString($day->isThursday() ? self::thursdayEnd() : self::officialEnd());

        return [$start, $end];
    }

    /**
     * کسر کار یک روز (دقیقه).
     *
     * @param  Collection<int, Record>  $records  ترددهای همان روز
     */
    public function dayDeficitMinutes(CarbonInterface $date, Collection $records, ?DayRecord $dayRecord = null): int
    {
        $window = $this->officialWindow($date);
        if ($window === null) {
            return 0;
        }

        // مرخصی/مأموریت روزانه تأییدشده کل روز را پوشش می‌دهد.
        if ($dayRecord && $dayRecord->status === DayRecord::STATUS_APPROVED) {
            return 0;
        }

        [$windowStart, $windowEnd] = $window;
        $now = now();

        if ($windowStart->greaterThanOrEqualTo($now)) {
            return 0;
        }
        if ($windowEnd->greaterThan($now)) {
            $windowEnd = $now->copy();
        }

        $expected = (int) $windowStart->diffInMinutes($windowEnd);
        $covered = $this->coveredMinutes($records, $windowStart, $windowEnd, $date->isToday());

        return max(0, $expected - $covered);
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
        if ($from->greaterThan($to)) {
            return 0;
        }

        $records = Record::query()
            ->where('user_id', $userId)
            ->whereBetween('recorded_at', [$from, $to])
            ->get()
            ->groupBy(fn (Record $r) => $r->recorded_at->toDateString());

        $dayRecords = DayRecord::query()
            ->where('user_id', $userId)
            ->where('status', DayRecord::STATUS_APPROVED)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->get()
            ->keyBy(fn (DayRecord $r) => $r->date->toDateString());

        $total = 0;
        for ($day = $from->copy(); $day->lessThanOrEqualTo($to); $day->addDay()) {
            $key = $day->toDateString();
            $total += $this->dayDeficitMinutes($day, $records->get($key, collect()), $dayRecords->get($key));
        }

        return $total;
    }

    public static function format(int $minutes): string
    {
        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * دقایق پوشش‌داده‌شده در بازه رسمی توسط جفت‌های ورود/خروج (کار، مرخصی ساعتی، مأموریت ساعتی).
     */
    private function coveredMinutes(Collection $records, Carbon $windowStart, Carbon $windowEnd, bool $isToday): int
    {
        // فقط ترددهای تأییدشده پوشش می‌دهند؛ «در انتظار تأیید» و «ردشده» کسر کار را کم نمی‌کنند.
        $counted = $records
            ->filter(fn ($r) => ($r->status ?? Record::STATUS_APPROVED) === Record::STATUS_APPROVED)
            ->sortBy('recorded_at')
            ->values();

        $intervals = [];
        $openIn = null;
        foreach ($counted as $record) {
            if ($record->type === 'clock_in') {
                $openIn ??= $record->recorded_at->copy();
            } elseif ($record->type === 'clock_out' && $openIn !== null) {
                $intervals[] = [$openIn, $record->recorded_at->copy()];
                $openIn = null;
            }
        }
        // ورود باز امروز تا اکنون حضور محسوب می‌شود.
        if ($openIn !== null && $isToday) {
            $intervals[] = [$openIn, now()];
        }

        $covered = 0;
        $cursor = $windowStart->copy();
        usort($intervals, fn ($a, $b) => $a[0] <=> $b[0]);
        foreach ($intervals as [$start, $end]) {
            $start = $start->max($cursor);
            $end = $end->min($windowEnd);
            if ($end->greaterThan($start)) {
                $covered += (int) $start->diffInMinutes($end);
                $cursor = $end->copy();
            }
        }

        return $covered;
    }
}
