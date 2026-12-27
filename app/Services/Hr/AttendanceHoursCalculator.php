<?php

namespace App\Services\Hr;

use App\Models\Hr\Record;
use Illuminate\Support\Collection;

class AttendanceHoursCalculator
{
    /**
     * دقایق حضور کاری از جفت‌های ورود/خروج.
     * دسته بازه از روی رکورد ورود تعیین می‌شود تا خروج با دسته متفاوت (مثلاً مرخصی) ساعت کار را صفر نکند.
     *
     * @param  Collection<int, Record>  $records
     */
    public function workMinutes(Collection $records): int
    {
        $counted = $records
            ->filter(fn (Record $record) => ($record->status ?? Record::STATUS_APPROVED) !== Record::STATUS_REJECTED)
            ->sortBy([
                ['recorded_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        $totalMinutes = 0;
        $openIn = null;

        foreach ($counted as $record) {
            if ($record->type === 'clock_in') {
                $openIn ??= $record;

                continue;
            }

            if ($record->type === 'clock_out' && $openIn !== null) {
                if (($openIn->category ?? Record::CATEGORY_WORK) === Record::CATEGORY_WORK) {
                    $totalMinutes += (int) $openIn->recorded_at->diffInMinutes($record->recorded_at);
                }

                $openIn = null;
            }
        }

        return $totalMinutes;
    }

    public function format(int $totalMinutes): string
    {
        return sprintf('%d:%02d', intdiv($totalMinutes, 60), $totalMinutes % 60);
    }
}
