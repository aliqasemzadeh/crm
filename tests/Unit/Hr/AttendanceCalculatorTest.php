<?php

namespace Tests\Unit\Hr;

use App\Models\Calender\Day;
use App\Models\Hr\DayRecord;
use App\Models\Hr\Record;
use App\Models\User;
use App\Services\Hr\AttendanceCalculator;
use Carbon\Carbon;
use Tests\Concerns\UsesHrSqliteDatabase;
use Tests\TestCase;

class AttendanceCalculatorTest extends TestCase
{
    use UsesHrSqliteDatabase;

    private AttendanceCalculator $calculator;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpHrSqliteDatabase();

        Carbon::setTestNow(Carbon::parse('2026-12-26 19:00:00'));
        config([
            'hr.work_start' => '09:00',
            'hr.work_end' => '18:00',
            'hr.thursday_end' => '14:00',
        ]);
        $this->calculator = app(AttendanceCalculator::class);
        $this->user = $this->makeUser();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_full_work_day_has_presence_and_no_deficit(): void
    {
        $this->punch('2026-12-26 09:00:00', Record::TYPE_CLOCK_IN);
        $this->punch('2026-12-26 18:00:00', Record::TYPE_CLOCK_OUT);

        $summary = $this->day('2026-12-26');

        $this->assertSame(540, $summary->expectedMinutes);
        $this->assertSame(540, $summary->workMinutes);
        $this->assertSame(540, $summary->presenceMinutes);
        $this->assertSame(0, $summary->deficitMinutes);
    }

    public function test_late_arrival_and_early_leave_create_deficit(): void
    {
        $this->punch('2026-12-26 10:00:00', Record::TYPE_CLOCK_IN);
        $this->punch('2026-12-26 17:00:00', Record::TYPE_CLOCK_OUT);

        $summary = $this->day('2026-12-26');

        $this->assertSame(420, $summary->workMinutes);
        $this->assertSame(420, $summary->presenceMinutes);
        $this->assertSame(120, $summary->deficitMinutes);
    }

    public function test_approved_hourly_leave_reduces_deficit_but_not_presence(): void
    {
        $this->punch('2026-12-26 09:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_WORK);
        $this->punch('2026-12-26 12:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_WORK);
        $this->punch('2026-12-26 12:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_LEAVE);
        $this->punch('2026-12-26 13:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_LEAVE);
        $this->punch('2026-12-26 13:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_WORK);
        $this->punch('2026-12-26 18:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_WORK);

        $summary = $this->day('2026-12-26');

        $this->assertSame(480, $summary->workMinutes);
        $this->assertSame(60, $summary->hourlyLeaveMinutes);
        $this->assertSame(480, $summary->presenceMinutes);
        $this->assertSame(0, $summary->deficitMinutes);
    }

    public function test_approved_hourly_mission_counts_toward_presence(): void
    {
        $this->punch('2026-12-26 09:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_WORK);
        $this->punch('2026-12-26 12:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_WORK);
        $this->punch('2026-12-26 12:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_MISSION);
        $this->punch('2026-12-26 14:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_MISSION);
        $this->punch('2026-12-26 14:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_WORK);
        $this->punch('2026-12-26 18:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_WORK);

        $summary = $this->day('2026-12-26');

        $this->assertSame(420, $summary->workMinutes);
        $this->assertSame(120, $summary->hourlyMissionMinutes);
        $this->assertSame(540, $summary->presenceMinutes);
        $this->assertSame(0, $summary->deficitMinutes);
    }

    public function test_approved_daily_leave_zeros_deficit_and_presence(): void
    {
        DayRecord::query()->create([
            'user_id' => $this->user->id,
            'date' => '2026-12-26',
            'type' => DayRecord::TYPE_LEAVE,
            'status' => DayRecord::STATUS_APPROVED,
        ]);

        $summary = $this->day('2026-12-26');

        $this->assertSame(540, $summary->dailyLeaveMinutes);
        $this->assertSame(0, $summary->presenceMinutes);
        $this->assertSame(0, $summary->deficitMinutes);
    }

    public function test_approved_daily_mission_counts_official_hours_as_presence(): void
    {
        DayRecord::query()->create([
            'user_id' => $this->user->id,
            'date' => '2026-12-26',
            'type' => DayRecord::TYPE_MISSION,
            'status' => DayRecord::STATUS_APPROVED,
        ]);

        $summary = $this->day('2026-12-26');

        $this->assertSame(540, $summary->dailyMissionMinutes);
        $this->assertSame(540, $summary->presenceMinutes);
        $this->assertSame(0, $summary->deficitMinutes);
    }

    public function test_friday_and_official_holiday_have_no_deficit(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-27 19:00:00'));

        $friday = $this->day('2026-12-25');
        $this->assertTrue($friday->isHoliday);
        $this->assertSame(0, $friday->expectedMinutes);
        $this->assertSame(0, $friday->deficitMinutes);

        Day::query()->create([
            'date' => '2026-12-26',
            'title' => 'Holiday',
            'source' => 'manual',
        ]);

        $holiday = $this->day('2026-12-26');
        $this->assertTrue($holiday->isHoliday);
        $this->assertSame(0, $holiday->deficitMinutes);
    }

    public function test_pending_punches_do_not_cover_official_hours(): void
    {
        $this->punch('2026-12-26 09:00:00', Record::TYPE_CLOCK_IN, Record::CATEGORY_WORK, Record::STATUS_PENDING);
        $this->punch('2026-12-26 18:00:00', Record::TYPE_CLOCK_OUT, Record::CATEGORY_WORK, Record::STATUS_PENDING);

        $summary = $this->day('2026-12-26');

        $this->assertSame(0, $summary->workMinutes);
        $this->assertSame(0, $summary->presenceMinutes);
        $this->assertSame(540, $summary->deficitMinutes);
    }

    public function test_thursday_uses_shorter_official_window(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-24 15:00:00'));

        $this->punch('2026-12-24 09:00:00', Record::TYPE_CLOCK_IN);
        $this->punch('2026-12-24 14:00:00', Record::TYPE_CLOCK_OUT);

        $summary = $this->day('2026-12-24');

        $this->assertSame(300, $summary->expectedMinutes);
        $this->assertSame(300, $summary->presenceMinutes);
        $this->assertSame(0, $summary->deficitMinutes);
    }

    public function test_month_range_includes_working_days_without_punches(): void
    {
        $from = Carbon::parse('2026-12-26');
        $to = Carbon::parse('2026-12-26');

        $report = $this->calculator->rangeForUser($this->user->id, $from, $to, live: false);

        $this->assertTrue($report->days->has('2026-12-26'));
        $this->assertSame(540, $report->deficitMinutes);
        $this->assertSame(0, $report->presenceMinutes);
    }

    private function day(string $date)
    {
        $records = Record::query()
            ->where('user_id', $this->user->id)
            ->whereDate('recorded_at', $date)
            ->orderBy('recorded_at')
            ->get();

        $dayRecord = DayRecord::query()
            ->where('user_id', $this->user->id)
            ->whereDate('date', $date)
            ->first();

        return $this->calculator->summarizeDay(Carbon::parse($date), $records, $dayRecord, live: false);
    }

    private function punch(
        string $at,
        string $type,
        string $category = Record::CATEGORY_WORK,
        string $status = Record::STATUS_APPROVED,
    ): void {
        Record::query()->create([
            'user_id' => $this->user->id,
            'type' => $type,
            'category' => $category,
            'recorded_at' => $at,
            'status' => $status,
            'is_device_approved' => true,
        ]);
    }

    private function makeUser(): User
    {
        return User::query()->create([
            'first_name' => 'Ali',
            'last_name' => 'Test',
            'mobile' => '09120000001',
            'email' => 'ali@example.test',
            'password' => 'password',
        ]);
    }
}
