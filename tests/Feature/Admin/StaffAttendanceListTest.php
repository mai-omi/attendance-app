<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffAttendanceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->get("/admin/attendance/staff/{$staff->id}");

        $response->assertRedirect('/admin/login');
    }

    public function test_general_user_logged_in_via_web_guard_is_redirected_to_admin_login(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($user)->get("/admin/attendance/staff/{$staff->id}");

        $response->assertRedirect('/admin/login');
    }

    public function test_unknown_staff_id_is_not_found(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/attendance/staff/999999');

        $response->assertNotFound();
    }

    public function test_shows_all_days_of_current_month_with_blanks_for_missing_records(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $today = Carbon::today();
        $daysInMonth = $today->daysInMonth;

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertOk();
        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($daysInMonth) {
            return $rows->count() === $daysInMonth
                && $rows->every(fn (array $row) => $row['id'] === null && $row['clock_in'] === '' && $row['clock_out'] === '');
        });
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

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertOk();
        $response->assertViewHas('user', fn (User $user) => $user->id === $staff->id);
        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            return $row
                && $row['clock_in'] === '09:00'
                && $row['clock_out'] === '18:00'
                && $row['total_break_time'] === '01:00:00'
                && $row['total_time'] === '08:00:00';
        });
    }

    public function test_overnight_shift_is_treated_as_crossing_into_the_next_day(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $today = Carbon::today();
        $record = $staff->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '23:50:00',
            'clock_out' => '00:10:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            return $row && $row['total_time'] === '00:20:00';
        });
    }

    public function test_overnight_break_is_treated_as_crossing_into_the_next_day(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $today = Carbon::today();
        $record = $staff->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '22:00:00',
            'clock_out' => '02:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '23:30:00',
            'break_out' => '00:30:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            // 22:00 -> next day 02:00 is 4h, minus a 1h overnight break = 3h.
            return $row && $row['total_break_time'] === '01:00:00' && $row['total_time'] === '03:00:00';
        });
    }

    public function test_total_break_time_is_null_when_the_record_has_no_breaks(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $today = Carbon::today();
        $record = $staff->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            return $row && $row['total_break_time'] === null && $row['total_time'] === '09:00:00';
        });
    }

    public function test_current_month_is_displayed_by_default(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameMonth(Carbon::today()));
    }

    public function test_previous_and_next_month_links_show_the_right_data(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $thisMonth = Carbon::today()->startOfMonth();
        $lastMonth = $thisMonth->copy()->subMonth();

        $staff->attendanceRecords()->create([
            'date' => $lastMonth->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->get("/admin/attendance/staff/{$staff->id}?date=".$thisMonth->format('Y-m'));
        $response->assertViewHas('previousMonth', $lastMonth->format('Y-m'));
        $response->assertViewHas('nextMonth', $thisMonth->copy()->addMonth()->format('Y-m'));

        $previousMonthResponse = $this->actingAs($admin, 'admin')
            ->get("/admin/attendance/staff/{$staff->id}?date=".$lastMonth->format('Y-m'));
        $previousMonthResponse->assertViewHas('formattedAttendanceRecords', function ($rows) {
            $row = $rows->first(fn (array $row) => $row['clock_in'] !== '');

            return $row && $row['clock_in'] === '09:00';
        });
    }

    public function test_invalid_date_query_falls_back_to_current_month(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}?date=not-a-date");

        $response->assertOk();
        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameMonth(Carbon::today()));
    }

    public function test_another_staffs_records_are_not_shown(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $other = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $other->attendanceRecords()->create([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");

        $response->assertViewHas('formattedAttendanceRecords', fn ($rows) => $rows->every(fn (array $row) => $row['id'] === null));
    }

    public function test_detail_link_navigates_to_the_admin_attendance_detail_screen(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $listResponse = $this->actingAs($admin, 'admin')->get("/admin/attendance/staff/{$staff->id}");
        $listResponse->assertSee('/attendance/'.$record->id, false);

        $detailResponse = $this->actingAs($admin, 'admin')->get("/attendance/{$record->id}");
        $detailResponse->assertOk();
        $detailResponse->assertViewIs('admin.admin-detail');
    }

    public function test_csv_export_route_does_not_exist_yet(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->post('/export', [
            'user_id' => 1,
            'year_month' => Carbon::today()->format('Y-m'),
        ]);

        $response->assertNotFound();
    }
}
