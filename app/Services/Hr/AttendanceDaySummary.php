<?php

namespace App\Services\Hr;

use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use Illuminate\Support\Collection;

class AttendanceDaySummary
{
    /**
     * @param  Collection<int, Record>  $records
     */
    public function __construct(
        public string $date,
        public string $jalali,
        public bool $isHoliday,
        public bool $isIncomplete,
        public int $expectedMinutes,
        public int $workMinutes,
        public int $hourlyLeaveMinutes,
        public int $hourlyMissionMinutes,
        public int $dailyLeaveMinutes,
        public int $dailyMissionMinutes,
        public int $presenceMinutes,
        public int $deficitMinutes,
        public Collection $records,
        public ?DayRecord $dayRecord = null,
    ) {}

    public function format(int $minutes): string
    {
        return AttendanceCalculator::format($minutes);
    }

    public function presence(): string
    {
        return $this->format($this->presenceMinutes);
    }

    public function deficit(): string
    {
        return $this->format($this->deficitMinutes);
    }

    public function expected(): string
    {
        return $this->format($this->expectedMinutes);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'date' => $this->date,
            'jalali' => $this->jalali,
            'is_holiday' => $this->isHoliday,
            'is_odd' => $this->isIncomplete,
            'is_incomplete' => $this->isIncomplete,
            'expected_minutes' => $this->expectedMinutes,
            'work_minutes' => $this->workMinutes,
            'hourly_leave_minutes' => $this->hourlyLeaveMinutes,
            'hourly_mission_minutes' => $this->hourlyMissionMinutes,
            'daily_leave_minutes' => $this->dailyLeaveMinutes,
            'daily_mission_minutes' => $this->dailyMissionMinutes,
            'presence_minutes' => $this->presenceMinutes,
            'deficit_minutes' => $this->deficitMinutes,
            'total_minutes' => $this->presenceMinutes,
            'total_hours' => $this->presence(),
            'deficit' => $this->deficit(),
            'expected' => $this->expected(),
            'hourly_leave' => $this->format($this->hourlyLeaveMinutes),
            'hourly_mission' => $this->format($this->hourlyMissionMinutes),
            'daily_leave' => $this->format($this->dailyLeaveMinutes),
            'daily_mission' => $this->format($this->dailyMissionMinutes),
            'work_hours' => $this->format($this->workMinutes),
            'records' => $this->records,
            'day_record' => $this->dayRecord,
        ];
    }

    public function toObject(): object
    {
        return (object) $this->toArray();
    }
}
