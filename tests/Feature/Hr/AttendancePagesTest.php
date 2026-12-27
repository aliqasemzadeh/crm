<?php

namespace Tests\Feature\Hr;

use App\Models\User;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\UsesHrSqliteDatabase;
use Tests\TestCase;

class AttendancePagesTest extends TestCase
{
    use UsesHrSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHrSqliteDatabase();
    }

    public function test_history_page_shows_monthly_totals_and_pdf_button(): void
    {
        $user = $this->makeUser('09120000021', 'history@example.test');

        Livewire::actingAs($user)
            ->test('pages::panels.hr.history.index')
            ->assertOk()
            ->assertSee(__('app.hr_presence_total'))
            ->assertSee(__('app.hr_work_deficit'))
            ->assertSee(__('app.hr_hourly_leave'))
            ->assertSee(__('app.hr_daily_leave'))
            ->assertSee(__('app.hr_daily_mission'))
            ->assertSee(__('app.hr_monthly_pdf'));
    }

    public function test_dashboard_page_shows_presence_total_label(): void
    {
        $user = $this->makeUser('09120000022', 'dash@example.test');

        Livewire::actingAs($user)
            ->test('pages::panels.hr.dashboard.index')
            ->assertOk()
            ->assertSee(__('app.hr_presence_total'));
    }

    public function test_check_page_shows_totals_after_selecting_user(): void
    {
        $reviewer = $this->makeUser('09120000023', 'checker@example.test');
        $employee = $this->makeUser('09120000024', 'checked@example.test');

        Permission::findOrCreate('hr_check_index', 'web');
        $reviewer->givePermissionTo('hr_check_index');

        Livewire::actingAs($reviewer)
            ->test('pages::panels.hr.check.index')
            ->assertOk()
            ->set('userId', $employee->id)
            ->assertSee(__('app.hr_presence_total'))
            ->assertSee(__('app.hr_monthly_pdf'))
            ->assertSee(__('app.hr_daily_mission'));
    }

    private function makeUser(string $mobile, string $email): User
    {
        return User::query()->create([
            'first_name' => 'Test',
            'last_name' => 'User',
            'mobile' => $mobile,
            'email' => $email,
            'password' => 'password',
        ]);
    }
}
