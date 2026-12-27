<?php

namespace App\Services\Hr;

use Illuminate\Support\Collection;

class AttendanceRangeReport
{
    /**
     * @param  Collection<string, AttendanceDaySummary>  $days
     */
    public function __construct(
        public Collection $days,
        public int $expectedMinutes,
        public int $workMinutes,
        public int $hourlyLeaveMinutes,
        public int $hourlyMissionMinutes,
        public int $dailyLeaveMinutes,
        public int $dailyMissionMinutes,
        public int $presenceMinutes,
        public int $deficitMinutes,
    ) {}

    public function format(int $minutes): string
    {
        return AttendanceCalculator::format($minutes);
    }

    /**
     * @return Collection<string, object>
     */
    public function daysAsObjects(): Collection
    {
        return $this->days->map(fn (AttendanceDaySummary $day) => $day->toObject());
    }
}
