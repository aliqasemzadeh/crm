<?php

namespace Tests\Feature\Hr;

use App\Models\User;
use Spatie\Permission\Models\Permission;
use Tests\Concerns\UsesHrSqliteDatabase;
use Tests\TestCase;

class MonthlyAttendancePdfTest extends TestCase
{
    use UsesHrSqliteDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpHrSqliteDatabase();
    }

    public function test_guest_cannot_download_monthly_pdf(): void
    {
        $this->get(route('panels.hr.history.pdf'))
            ->assertRedirect(route('login'));
    }

    public function test_employee_can_download_own_monthly_pdf(): void
    {
        $user = $this->makeUser('09120000011', 'employee@example.test');

        $response = $this->actingAs($user)->get(route('panels.hr.history.pdf', [
            'year' => 1405,
            'month' => 10,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_hr_reviewer_can_download_user_monthly_pdf(): void
    {
        $reviewer = $this->makeUser('09120000012', 'hr@example.test');
        $employee = $this->makeUser('09120000013', 'staff@example.test');

        Permission::findOrCreate('hr_check_index', 'web');
        $reviewer->givePermissionTo('hr_check_index');

        $response = $this->actingAs($reviewer)->get(route('panels.hr.check.pdf', [
            'user' => $employee->id,
            'year' => 1405,
            'month' => 10,
        ]));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_user_without_permission_cannot_download_other_user_pdf(): void
    {
        $user = $this->makeUser('09120000014', 'noperm@example.test');
        $employee = $this->makeUser('09120000015', 'other@example.test');

        $this->actingAs($user)
            ->get(route('panels.hr.check.pdf', $employee))
            ->assertForbidden();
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
