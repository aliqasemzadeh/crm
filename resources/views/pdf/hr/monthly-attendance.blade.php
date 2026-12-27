<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <title>{{ __('app.hr_monthly_report_title') }} — {{ $user->name }}</title>
    <style>
        body {
            font-family: vazirmatn;
            font-size: 11px;
            color: #111;
            direction: rtl;
        }
        h1 { font-size: 18px; margin: 0 0 6px; font-weight: bold; }
        .muted { color: #555; font-size: 11px; line-height: 1.7; }
        .header { width: 100%; border-bottom: 1px solid #ccc; padding-bottom: 10px; margin-bottom: 12px; }
        .totals { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .totals td { border: 1px solid #ddd; padding: 6px 8px; width: 25%; }
        table.days { width: 100%; border-collapse: collapse; }
        table.days th, table.days td { border: 1px solid #ddd; padding: 4px 5px; text-align: center; }
        table.days th { background: #f3f4f6; font-weight: bold; }
        .sign { width: 100%; margin-top: 28px; }
        .sign td { width: 33%; text-align: center; padding-top: 18px; }
        .line { margin-top: 36px; border-top: 1px solid #999; width: 70%; margin-left: auto; margin-right: auto; }
        .footer { color: #777; font-size: 10px; margin-top: 16px; }
    </style>
</head>
<body>
    <table class="header" width="100%">
        <tr>
            <td>
                <h1>{{ __('app.hr_monthly_report_title') }}</h1>
                <div class="muted">{{ __('app.name') }}: {{ $user->name }}</div>
                <div class="muted">{{ __('app.personnel_code') }}: {{ $user->personnel_code ?: '—' }}</div>
                <div class="muted">{{ __('app.hr_monthly_report_month') }}: {{ $monthLabel }} ({{ $fromLabel }} — {{ $toLabel }})</div>
                <div class="muted">{{ __('app.hr_expected_hours') }}: {{ $workStart }} — {{ $workEnd }} / {{ __('app.hr_thursday_end') }}: {{ $thursdayEnd }}</div>
                <div class="muted">{{ __('app.hr_pdf_generated_at') }}: {{ $generatedAt }}</div>
            </td>
        </tr>
    </table>

    <table class="totals">
        <tr>
            <td>{{ __('app.hr_presence_total') }}: {{ $format($report->presenceMinutes) }}</td>
            <td>{{ __('app.hr_work_deficit') }}: {{ $format($report->deficitMinutes) }}</td>
            <td>{{ __('app.hr_hourly_leave') }}: {{ $format($report->hourlyLeaveMinutes) }}</td>
            <td>{{ __('app.hr_hourly_mission') }}: {{ $format($report->hourlyMissionMinutes) }}</td>
        </tr>
        <tr>
            <td>{{ __('app.hr_daily_leave') }}: {{ $format($report->dailyLeaveMinutes) }}</td>
            <td>{{ __('app.hr_daily_mission') }}: {{ $format($report->dailyMissionMinutes) }}</td>
            <td>{{ __('app.work_hours') }}: {{ $format($report->workMinutes) }}</td>
            <td>{{ __('app.hr_expected_hours') }}: {{ $format($report->expectedMinutes) }}</td>
        </tr>
    </table>

    <table class="days">
        <thead>
            <tr>
                <th>{{ __('app.date') }}</th>
                <th>{{ __('app.hr_day_status') }}</th>
                <th>{{ __('app.clock_in') }} / {{ __('app.clock_out') }}</th>
                <th>{{ __('app.hr_presence_total') }}</th>
                <th>{{ __('app.hr_hourly_leave') }}</th>
                <th>{{ __('app.hr_hourly_mission') }}</th>
                <th>{{ __('app.hr_daily_leave') }}</th>
                <th>{{ __('app.hr_daily_mission') }}</th>
                <th>{{ __('app.hr_work_deficit') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report->days as $day)
                <tr>
                    <td>{{ $day->jalali }}</td>
                    <td>
                        @if ($day->isHoliday)
                            {{ __('app.holiday') }}
                        @elseif ($day->dayRecord)
                            {{ $day->dayRecord->isLeave() ? __('app.hr_day_record_type_leave') : __('app.hr_day_record_type_mission') }}
                            ({{ $day->dayRecord->status === 'approved' ? __('app.approved') : ($day->dayRecord->status === 'rejected' ? __('app.rejected') : __('app.pending_approval')) }})
                        @elseif ($day->isIncomplete)
                            {{ __('app.hr_incomplete_day') }}
                        @else
                            —
                        @endif
                    </td>
                    <td>
                        @forelse ($day->records as $record)
                            {{ $record->type === 'clock_in' ? __('app.clock_in') : __('app.clock_out') }}
                            {{ \Morilog\Jalali\Jalalian::fromDateTime($record->recorded_at)->format('H:i') }}
                            @if (! $loop->last) | @endif
                        @empty
                            —
                        @endforelse
                    </td>
                    <td>{{ $day->presence() }}</td>
                    <td>{{ $day->format($day->hourlyLeaveMinutes) }}</td>
                    <td>{{ $day->format($day->hourlyMissionMinutes) }}</td>
                    <td>{{ $day->format($day->dailyLeaveMinutes) }}</td>
                    <td>{{ $day->format($day->dailyMissionMinutes) }}</td>
                    <td>{{ $day->deficit() }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="sign">
        <tr>
            <td>
                {{ __('app.hr_signature_employee') }}
                <div class="line"></div>
            </td>
            <td>
                {{ __('app.hr_signature_manager') }}
                <div class="line"></div>
            </td>
            <td>
                {{ __('app.hr_signature_hr') }}
                <div class="line"></div>
            </td>
        </tr>
    </table>

    <div class="footer">{{ __('app.website_title') }}</div>
</body>
</html>
