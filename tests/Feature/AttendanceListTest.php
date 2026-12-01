<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/attendance/list');

        $response->assertRedirect('/login');
    }

    public function test_admin_role_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get('/attendance/list');

        $response->assertForbidden();
    }

    public function test_shows_all_days_of_current_month_with_blanks_for_missing_records(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();
        $daysInMonth = $today->daysInMonth;

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertOk();
        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($daysInMonth) {
            return $rows->count() === $daysInMonth
                && $rows->every(fn (array $row) => $row['id'] === null && $row['clock_in'] === '' && $row['clock_out'] === '');
        });
    }

    public function test_shows_recorded_attendance_with_calculated_totals(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();
        $record = $user->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record, $today) {
            $row = $rows->firstWhere('id', $record->id);

            return $row
                && $row['clock_in'] === '09:00'
                && $row['clock_out'] === '18:00'
                && $row['total_break_time'] === '01:00:00'
                && $row['total_time'] === '08:00:00';
        });
    }

    public function test_current_month_is_displayed_by_default(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameMonth(Carbon::today()));
    }

    public function test_previous_and_next_month_links_show_the_right_data(): void
    {
        $user = User::factory()->create();
        $thisMonth = Carbon::today()->startOfMonth();
        $lastMonth = $thisMonth->copy()->subMonth();

        $user->attendanceRecords()->create([
            'date' => $lastMonth->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list?date=' . $thisMonth->format('Y-m'));
        $response->assertViewHas('previousMonth', $lastMonth->format('Y-m'));
        $response->assertViewHas('nextMonth', $thisMonth->copy()->addMonth()->format('Y-m'));

        $previousMonthResponse = $this->actingAs($user)->get('/attendance/list?date=' . $lastMonth->format('Y-m'));
        $previousMonthResponse->assertViewHas('formattedAttendanceRecords', function ($rows) {
            $row = $rows->first(fn (array $row) => $row['clock_in'] !== '');

            return $row && $row['clock_in'] === '09:00';
        });

        $nextMonth = $thisMonth->copy()->addMonth();
        $user->attendanceRecords()->create([
            'date' => $nextMonth->toDateString(),
            'clock_in' => '10:00:00',
        ]);

        $nextMonthResponse = $this->actingAs($user)->get('/attendance/list?date=' . $nextMonth->format('Y-m'));
        $nextMonthResponse->assertViewHas('formattedAttendanceRecords', function ($rows) {
            $row = $rows->first(fn (array $row) => $row['clock_in'] !== '');

            return $row && $row['clock_in'] === '10:00';
        });
    }

    public function test_detail_link_only_appears_for_days_with_a_record(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();
        $record = $user->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertSee('/attendance/' . $record->id, false);
    }

    public function test_another_users_records_are_not_shown(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $today = Carbon::today();
        $other->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '09:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', fn ($rows) => $rows->every(fn (array $row) => $row['id'] === null));
    }

    public function test_invalid_date_query_falls_back_to_current_month(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/attendance/list?date=not-a-date');

        $response->assertOk();
        $response->assertViewHas('date', fn (Carbon $date) => $date->isSameMonth(Carbon::today()));
    }

    public function test_overnight_shift_is_treated_as_crossing_into_the_next_day(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();
        $record = $user->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '23:50:00',
            'clock_out' => '00:10:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            return $row && $row['total_time'] === '00:20:00';
        });
    }

    public function test_overnight_break_is_treated_as_crossing_into_the_next_day(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();
        $record = $user->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '22:00:00',
            'clock_out' => '02:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '23:30:00',
            'break_out' => '00:30:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            // 22:00 -> next day 02:00 is 4h, minus a 1h overnight break = 3h.
            return $row && $row['total_break_time'] === '01:00:00' && $row['total_time'] === '03:00:00';
        });
    }

    public function test_total_break_time_is_null_when_the_record_has_no_breaks(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();
        $record = $user->attendanceRecords()->create([
            'date' => $today->toDateString(),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        $response->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            return $row && $row['total_break_time'] === null && $row['total_time'] === '09:00:00';
        });
    }
}
