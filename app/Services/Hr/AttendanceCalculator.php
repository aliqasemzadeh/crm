<?php

namespace App\Services\Hr;

use App\Models\Calender\Day;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Morilog\Jalali\Jalalian;

class AttendanceCalculator
{
    public static function format(int $minutes): string
    {
        $minutes = max(0, $minutes);

        return sprintf('%d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * @param  Collection<int, Record>  $records
     */
    public function summarizeDay(
        CarbonInterface $date,
        Collection $records,
        ?DayRecord $dayRecord = null,
        bool $live = true,
    ): AttendanceDaySummary {
        $day = Carbon::parse($date->toDateString())->startOfDay();
        $sortedRecords = $records->sortBy([
            ['recorded_at', 'asc'],
            ['id', 'asc'],
        ])->values();

        $isHoliday = Day::isNonWorkingDay($day);
        $expectedMinutes = Day::expectedMinutes($day);
        $isIncomplete = $sortedRecords
            ->filter(fn (Record $record) => ($record->status ?? Record::STATUS_APPROVED) !== Record::STATUS_REJECTED)
            ->count() % 2 !== 0;

        $approvedRecords = $sortedRecords
            ->filter(fn (Record $record) => ($record->status ?? Record::STATUS_PENDING) === Record::STATUS_APPROVED)
            ->values();

        $includeOpenPunch = $live && $day->isToday();
        $pairs = $this->pairs($approvedRecords, $includeOpenPunch);

        $workMinutes = 0;
        $hourlyLeaveMinutes = 0;
        $hourlyMissionMinutes = 0;
        $coverageIntervals = [];

        $window = Day::officialWindow($day);
        if ($window !== null) {
            [$windowStart, $windowEnd] = $window;
            $coverageEnd = $this->coverageEnd($day, $windowEnd);

            foreach ($pairs as [$start, $end, $category]) {
                $clipped = $this->clipInterval($start, $end, $windowStart, $coverageEnd);
                if ($clipped === null) {
                    continue;
                }

                [$clippedStart, $clippedEnd] = $clipped;
                $minutes = (int) $clippedStart->diffInMinutes($clippedEnd);
                $coverageIntervals[] = [$clippedStart, $clippedEnd];

                match ($category) {
                    Record::CATEGORY_LEAVE => $hourlyLeaveMinutes += $minutes,
                    Record::CATEGORY_MISSION => $hourlyMissionMinutes += $minutes,
                    default => $workMinutes += $minutes,
                };
            }
        }

        $dailyLeaveMinutes = 0;
        $dailyMissionMinutes = 0;
        $deficitMinutes = 0;

        if (! $isHoliday && $expectedMinutes > 0) {
            if ($dayRecord?->coversOfficialDay() && $dayRecord->isLeave()) {
                $dailyLeaveMinutes = $expectedMinutes;
            } elseif ($dayRecord?->coversOfficialDay() && $dayRecord->isMission()) {
                $dailyMissionMinutes = $expectedMinutes;
            } else {
                $deficitMinutes = $this->deficitMinutes($day, $window, $coverageIntervals);
            }
        }

        $presenceMinutes = $workMinutes + $hourlyMissionMinutes;
        if ($dailyMissionMinutes > 0) {
            $presenceMinutes = max($presenceMinutes, $dailyMissionMinutes);
        }

        if ($day->greaterThan(now()->startOfDay())) {
            $deficitMinutes = 0;
        }

        return new AttendanceDaySummary(
            date: $day->toDateString(),
            jalali: Jalalian::fromCarbon($day)->format('Y/m/d'),
            isHoliday: $isHoliday,
            isIncomplete: $isIncomplete,
            expectedMinutes: $expectedMinutes,
            workMinutes: $workMinutes,
            hourlyLeaveMinutes: $hourlyLeaveMinutes,
            hourlyMissionMinutes: $hourlyMissionMinutes,
            dailyLeaveMinutes: $dailyLeaveMinutes,
            dailyMissionMinutes: $dailyMissionMinutes,
            presenceMinutes: $presenceMinutes,
            deficitMinutes: $deficitMinutes,
            records: $sortedRecords,
            dayRecord: $dayRecord,
        );
    }

    public function rangeForUser(
        int $userId,
        ?CarbonInterface $from = null,
        ?CarbonInterface $to = null,
        bool $live = true,
        bool $includeEmptyDays = true,
    ): AttendanceRangeReport {
        $from = Carbon::parse(($from ?? Jalalian::now()->getFirstDayOfMonth()->toCarbon())->toDateString())->startOfDay();
        $to = Carbon::parse(($to ?? now())->toDateString())->endOfDay();

        if ($from->greaterThan($to)) {
            return $this->emptyReport();
        }

        $records = Record::query()
            ->where('user_id', $userId)
            ->whereBetween('recorded_at', [$from, $to])
            ->with('device')
            ->orderBy('recorded_at')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Record $record) => $record->recorded_at->toDateString());

        $dayRecords = DayRecord::query()
            ->where('user_id', $userId)
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->get()
            ->keyBy(fn (DayRecord $record) => $record->date->toDateString());

        $days = collect();

        if ($includeEmptyDays) {
            for ($day = $from->copy(); $day->lessThanOrEqualTo($to); $day->addDay()) {
                $key = $day->toDateString();
                $days[$key] = $this->summarizeDay(
                    $day,
                    $records->get($key, collect()),
                    $dayRecords->get($key),
                    $live,
                );
            }
        } else {
            $dates = $records->keys()->merge($dayRecords->keys())->unique()->sort()->values();
            foreach ($dates as $key) {
                $days[$key] = $this->summarizeDay(
                    Carbon::parse($key),
                    $records->get($key, collect()),
                    $dayRecords->get($key),
                    $live,
                );
            }
        }

        return $this->totals($days);
    }

    /**
     * @param  Collection<string, AttendanceDaySummary>  $days
     */
    public function totals(Collection $days): AttendanceRangeReport
    {
        return new AttendanceRangeReport(
            days: $days,
            expectedMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->expectedMinutes),
            workMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->workMinutes),
            hourlyLeaveMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->hourlyLeaveMinutes),
            hourlyMissionMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->hourlyMissionMinutes),
            dailyLeaveMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->dailyLeaveMinutes),
            dailyMissionMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->dailyMissionMinutes),
            presenceMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->presenceMinutes),
            deficitMinutes: (int) $days->sum(fn (AttendanceDaySummary $day) => $day->deficitMinutes),
        );
    }

    /**
     * @param  Collection<int, Record>  $records
     * @return list<array{0: Carbon, 1: Carbon, 2: string}>
     */
    private function pairs(Collection $records, bool $includeOpenPunch): array
    {
        $pairs = [];
        $openIn = null;

        foreach ($records as $record) {
            if ($record->isClockIn() || $record->type === 'clock_in') {
                $openIn ??= $record;

                continue;
            }

            if (($record->isClockOut() || $record->type === 'clock_out') && $openIn !== null) {
                $pairs[] = [
                    $openIn->recorded_at->copy(),
                    $record->recorded_at->copy(),
                    $openIn->category ?? Record::CATEGORY_WORK,
                ];
                $openIn = null;
            }
        }

        if ($openIn !== null && $includeOpenPunch) {
            $pairs[] = [
                $openIn->recorded_at->copy(),
                now(),
                $openIn->category ?? Record::CATEGORY_WORK,
            ];
        }

        return $pairs;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}|null
     */
    private function clipInterval(CarbonInterface $start, CarbonInterface $end, Carbon $windowStart, Carbon $windowEnd): ?array
    {
        $clippedStart = Carbon::parse($start)->max($windowStart);
        $clippedEnd = Carbon::parse($end)->min($windowEnd);

        if ($clippedEnd->lessThanOrEqualTo($clippedStart)) {
            return null;
        }

        return [$clippedStart, $clippedEnd];
    }

    private function coverageEnd(Carbon $day, Carbon $windowEnd): Carbon
    {
        if ($day->isToday() && $windowEnd->greaterThan(now())) {
            return now()->copy();
        }

        return $windowEnd->copy();
    }

    /**
     * @param  array{0: Carbon, 1: Carbon}|null  $window
     * @param  list<array{0: Carbon, 1: Carbon}>  $intervals
     */
    private function deficitMinutes(Carbon $day, ?array $window, array $intervals): int
    {
        if ($window === null) {
            return 0;
        }

        [$windowStart, $windowEnd] = $window;

        if ($day->greaterThan(now()->startOfDay())) {
            return 0;
        }

        if ($day->isToday()) {
            if ($windowStart->greaterThanOrEqualTo(now())) {
                return 0;
            }
            if ($windowEnd->greaterThan(now())) {
                $windowEnd = now()->copy();
            }
        }

        $expected = (int) $windowStart->diffInMinutes($windowEnd);
        $covered = $this->mergedCoverageMinutes($intervals, $windowStart, $windowEnd);

        return max(0, $expected - $covered);
    }

    /**
     * @param  list<array{0: Carbon, 1: Carbon}>  $intervals
     */
    private function mergedCoverageMinutes(array $intervals, Carbon $windowStart, Carbon $windowEnd): int
    {
        $covered = 0;
        $cursor = $windowStart->copy();

        usort($intervals, fn (array $a, array $b) => $a[0] <=> $b[0]);

        foreach ($intervals as [$start, $end]) {
            $start = $start->copy()->max($cursor);
            $end = $end->copy()->min($windowEnd);
            if ($end->greaterThan($start)) {
                $covered += (int) $start->diffInMinutes($end);
                $cursor = $end->copy();
            }
        }

        return $covered;
    }

    private function emptyReport(): AttendanceRangeReport
    {
        return new AttendanceRangeReport(
            days: collect(),
            expectedMinutes: 0,
            workMinutes: 0,
            hourlyLeaveMinutes: 0,
            hourlyMissionMinutes: 0,
            dailyLeaveMinutes: 0,
            dailyMissionMinutes: 0,
            presenceMinutes: 0,
            deficitMinutes: 0,
        );
    }
}
