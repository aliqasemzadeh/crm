<?php

namespace App\Services\Hr;

use App\Models\Hr\Record;
use Illuminate\Support\Collection;

class AttendanceHoursCalculator
{
    /**
     * دقایق حضور کاری از جفت‌های ورود/خروج تأییدشده.
     *
     * @param  Collection<int, Record>  $records
     */
    public function workMinutes(Collection $records): int
    {
        if ($records->isEmpty()) {
            return 0;
        }

        $date = $records->first()->recorded_at;

        return app(AttendanceCalculator::class)
            ->summarizeDay($date, $records, null, live: false)
            ->workMinutes;
    }

    public function format(int $totalMinutes): string
    {
        return AttendanceCalculator::format($totalMinutes);
    }
}
