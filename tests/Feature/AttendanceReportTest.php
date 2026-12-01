<?php

namespace Tests\Feature;

use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/attendance/report');

        $response->assertRedirect('/login');
    }

    public function test_admin_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get('/attendance/report');

        $response->assertForbidden();
    }

    public function test_user_with_no_attendance_records_sees_all_zeros(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $response->assertViewHas('summary', [
            'total_work_minutes' => 0,
            'total_overtime_minutes' => 0,
            'avg_work_minutes' => 0,
        ]);
        $response->assertViewHas('monthlyTrend', function ($monthlyTrend) {
            return $monthlyTrend->count() === 6
                && $monthlyTrend->every(fn (array $row) => $row['work_minutes'] === 0 && $row['overtime_minutes'] === 0);
        });
        $response->assertViewHas('anomalies', [
            'late_count' => 0,
            'early_leave_count' => 0,
            'long_work_count' => 0,
        ]);
    }

    /**
     * Reproduces the worked example from the requirements sheet's dummy-data
     * section: 75 normal days over the past 5 months, plus 17 days this
     * month split into normal/overtime/late/early-leave/long-work, all with
     * a fixed 12:00-13:00 break. Expected: 744h total, 10h overtime,
     * 8h05m average, 2 late, 1 early leave, 1 long-work day.
     */
    public function test_matches_the_requirements_sheets_worked_example(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();

        for ($monthsAgo = 1; $monthsAgo <= 5; $monthsAgo++) {
            $month = $today->copy()->subMonths($monthsAgo);

            for ($day = 1; $day <= 15; $day++) {
                $this->createRecord($user, $month->copy()->day($day), '09:00:00', '18:00:00');
            }
        }

        $day = 1;
        foreach ([
            [10, '09:00:00', '18:00:00'], // normal
            [3, '09:00:00', '20:00:00'],  // overtime
            [2, '09:30:00', '18:00:00'],  // late
            [1, '09:00:00', '17:00:00'],  // early leave
            [1, '08:00:00', '21:00:00'],  // long work
        ] as [$count, $clockIn, $clockOut]) {
            for ($i = 0; $i < $count; $i++) {
                $this->createRecord($user, $today->copy()->day($day), $clockIn, $clockOut);
                $day++;
            }
        }

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertOk();
        $response->assertViewHas('summary', [
            'total_work_minutes' => 744 * 60,
            'total_overtime_minutes' => 10 * 60,
            'avg_work_minutes' => 485,
        ]);
        $response->assertViewHas('anomalies', [
            'late_count' => 2,
            'early_leave_count' => 1,
            'long_work_count' => 1,
        ]);
    }

    public function test_monthly_trend_has_six_months_oldest_first_with_zero_for_months_without_data(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();

        $this->createRecord($user, $today->copy()->subMonths(5)->day(1), '09:00:00', '18:00:00');
        $this->createRecord($user, $today->copy()->day(1), '09:00:00', '18:00:00');

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertViewHas('monthlyTrend', function ($monthlyTrend) use ($today) {
            $months = $monthlyTrend->pluck('month')->values()->all();

            $expectedMonths = collect(range(5, 0))
                ->map(fn (int $monthsAgo) => $today->copy()->subMonths($monthsAgo)->format('Y/m'))
                ->all();

            return $monthlyTrend->count() === 6
                && $months === $expectedMonths
                && $monthlyTrend->first()['work_minutes'] === 480
                && $monthlyTrend->last()['work_minutes'] === 480
                && $monthlyTrend->slice(1, 4)->every(fn (array $row) => $row['work_minutes'] === 0);
        });
    }

    public function test_records_older_than_six_months_are_excluded(): void
    {
        $user = User::factory()->create();
        $today = Carbon::today();

        $this->createRecord($user, $today->copy()->subMonths(6)->startOfMonth(), '09:00:00', '18:00:00');

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertViewHas('summary', fn (array $summary) => $summary['total_work_minutes'] === 0);
    }

    public function test_an_unfinished_shift_is_excluded_from_the_summary_but_still_counts_as_late(): void
    {
        $user = User::factory()->create();

        $user->attendanceRecords()->create([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '09:30:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance/report');

        $response->assertViewHas('summary', [
            'total_work_minutes' => 0,
            'total_overtime_minutes' => 0,
            'avg_work_minutes' => 0,
        ]);
        $response->assertViewHas('anomalies', fn (array $anomalies) => $anomalies['late_count'] === 1);
    }

    private function createRecord(User $user, Carbon $date, string $clockIn, string $clockOut): AttendanceRecord
    {
        $record = $user->attendanceRecords()->create([
            'date' => $date->toDateString(),
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        return $record;
    }
}
