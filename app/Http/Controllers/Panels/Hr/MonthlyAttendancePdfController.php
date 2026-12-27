<?php

namespace App\Http\Controllers\Panels\Hr;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Hr\AttendanceCalculator;
use App\Support\PersianPdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Morilog\Jalali\Jalalian;

class MonthlyAttendancePdfController extends Controller
{
    public function forUser(Request $request, User $user, AttendanceCalculator $calculator): Response
    {
        Gate::authorize('hr_check_index');

        return $this->download($user, $request, $calculator);
    }

    public function mine(Request $request, AttendanceCalculator $calculator): Response
    {
        return $this->download($request->user(), $request, $calculator);
    }

    public function forAdmin(Request $request, User $user, AttendanceCalculator $calculator): Response
    {
        Gate::authorize('administrator_user_management_hr');

        return $this->download($user, $request, $calculator);
    }

    private function download(User $user, Request $request, AttendanceCalculator $calculator): Response
    {
        [$year, $month] = $this->resolveMonth($request);
        $jalali = new Jalalian($year, $month, 1);
        $from = $jalali->getFirstDayOfMonth()->toCarbon()->startOfDay();
        $to = $jalali->getEndDayOfMonth()->toCarbon()->endOfDay();

        $report = $calculator->rangeForUser($user->id, $from, $to, live: false);
        $filename = sprintf('attendance-%s-%04d-%02d.pdf', $user->id, $year, $month);

        return PersianPdf::downloadFromView('pdf.hr.monthly-attendance', [
            'user' => $user,
            'year' => $year,
            'month' => $month,
            'monthLabel' => $jalali->format('F Y'),
            'fromLabel' => Jalalian::fromCarbon($from)->format('Y/m/d'),
            'toLabel' => Jalalian::fromCarbon($to)->format('Y/m/d'),
            'generatedAt' => Jalalian::now()->format('Y/m/d H:i'),
            'workStart' => config('hr.work_start', '09:00'),
            'workEnd' => config('hr.work_end', '18:00'),
            'thursdayEnd' => config('hr.thursday_end', '14:00'),
            'report' => $report,
            'format' => fn (int $minutes) => AttendanceCalculator::format($minutes),
        ], $filename, [
            'format' => 'A4-L',
        ]);
    }

    /**
     * @return array{0: int, 1: int}
     */
    private function resolveMonth(Request $request): array
    {
        $now = Jalalian::now();
        $year = (int) $request->integer('year', $now->getYear());
        $month = (int) $request->integer('month', $now->getMonth());

        if ($year < 1300 || $year > 1600 || $month < 1 || $month > 12) {
            $year = $now->getYear();
            $month = $now->getMonth();
        }

        try {
            new Jalalian($year, $month, 1);
        } catch (\Throwable) {
            $year = $now->getYear();
            $month = $now->getMonth();
        }

        return [$year, $month];
    }
}
