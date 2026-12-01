<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $response = $this->get('/admin/attendance/list');

        $response->assertRedirect('/admin/login');
    }

    public function test_general_user_logged_in_via_web_guard_is_redirected_to_admin_login(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($user)->get('/admin/attendance/list');

        $response->assertRedirect('/admin/login');
    }

    public function test_current_date_is_displayed_by_default(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameDay(Carbon::today()));
    }

    public function test_users_without_a_record_for_the_day_are_not_listed(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertViewHas('attendanceRecords', fn ($records) => $records->isEmpty());
    }

    public function test_shows_recorded_attendance_with_calculated_totals(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $today = Carbon::today();
        $record = $staff->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSee($staff->name);
        $response->assertSee('09:00');
        $response->assertSee('18:00');
        $response->assertSee('/attendance/'.$record->id, false);
        $response->assertViewHas('attendanceRecords', function ($records) use ($record) {
            $found = $records->firstWhere('id', $record->id);

            return $found && $found->total_break_time === '01:00:00' && $found->total_time === '08:00:00';
        });
    }

    public function test_staff_with_no_breaks_or_clock_out_shows_blank_cells(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertViewHas('attendanceRecords', function ($records) use ($record) {
            $found = $records->firstWhere('id', $record->id);

            return $found && $found->total_break_time === null && $found->total_time === null;
        });
    }

    public function test_overnight_shift_is_treated_as_crossing_into_the_next_day(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '23:50:00',
            'clock_out' => '00:10:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertViewHas('attendanceRecords', function ($records) use ($record) {
            $found = $records->firstWhere('id', $record->id);

            return $found && $found->total_time === '00:20:00';
        });
    }

    public function test_overnight_break_is_treated_as_crossing_into_the_next_day(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '22:00:00',
            'clock_out' => '02:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '23:30:00',
            'break_out' => '00:30:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertViewHas('attendanceRecords', function ($records) use ($record) {
            $found = $records->firstWhere('id', $record->id);

            // 22:00 -> next day 02:00 is 4h, minus a 1h overnight break = 3h.
            return $found && $found->total_break_time === '01:00:00' && $found->total_time === '03:00:00';
        });
    }

    public function test_another_days_record_is_not_shown(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $staff->attendanceRecords()->create([
            'date' => Carbon::yesterday()->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertViewHas('attendanceRecords', fn ($records) => $records->isEmpty());
    }

    public function test_previous_and_next_day_links_point_to_the_right_dates(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $today = Carbon::today();

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertViewHas('previousDay', $today->copy()->subDay()->format('Y-m-d'));
        $response->assertViewHas('nextDay', $today->copy()->addDay()->format('Y-m-d'));
    }

    public function test_requesting_a_specific_date_shows_that_days_attendance(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $targetDate = Carbon::today()->subDays(3);
        $record = $staff->attendanceRecords()->create([
            'date' => $targetDate->toDateString(),
            'clock_in' => '10:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get('/admin/attendance/list?date='.$targetDate->format('Y-m-d'));

        $response->assertOk();
        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameDay($targetDate));
        $response->assertViewHas('attendanceRecords', fn ($records) => $records->firstWhere('id', $record->id) !== null);
    }

    public function test_invalid_date_query_falls_back_to_today(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list?date=not-a-date');

        $response->assertOk();
        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameDay(Carbon::today()));
    }

    public function test_other_admins_are_not_listed_as_staff(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $otherAdmin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertViewHas('users', fn ($users) => $users->firstWhere('id', $otherAdmin->id) === null);
    }
}
