<?php

namespace Database\Seeders;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\CarbonPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Seeds one attendance record per weekday for each general user, covering
 * the same 6-month window the my-attendance-report screen (PG14) queries:
 * today minus 5 months (start of month) through the end of the current
 * month. A handful of days each month are deliberately made late/early
 * /long-work so the report's anomaly counts and monthly trend are
 * non-zero and visibly different between the two seeded users, instead of
 * everyone clocking a flat 9-to-18 with no variation.
 */
class AttendanceSeeder extends Seeder
{
    public function run(): void
    {
        $users = User::where('role', User::ROLE_GENERAL)->orderBy('id')->get();

        $users->each(fn (User $user, int $index) => $this->seedForUser($user, $index));
    }

    private function seedForUser(User $user, int $userIndex): void
    {
        $start = Carbon::today()->subMonths(5)->startOfMonth();
        $end = Carbon::today()->endOfMonth();

        $workdayNumber = 0;

        foreach (CarbonPeriod::create($start, $end) as $date) {
            if ($date->isWeekend()) {
                continue;
            }

            $workdayNumber++;
            $this->seedDay($user, $date, $workdayNumber, $userIndex);
        }
    }

    private function seedDay(User $user, Carbon $date, int $workdayNumber, int $userIndex): void
    {
        [$clockIn, $clockOut, $comment] = match (true) {
            $workdayNumber % 9 === $userIndex => ['09:00:00', '20:30:00', '繁忙期対応のため残業'],
            $workdayNumber % 11 === $userIndex => ['09:20:00', '18:00:00', '電車遅延のため遅刻'],
            $workdayNumber % 13 === $userIndex => ['09:00:00', '17:30:00', '通院のため早退'],
            $workdayNumber % 4 === 0 => ['09:00:00', '19:00:00', null],
            default => ['09:00:00', '18:00:00', null],
        };

        $record = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => $date->toDateString(),
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
            'comment' => $comment,
        ]);

        // Skip the break on an occasional day to exercise the "no break
        // recorded" path (AttendanceRecord::getTotalBreakTimeAttribute()
        // returns null when there are no breaks).
        if ($workdayNumber % 25 !== 0) {
            AttendanceBreak::factory()->create([
                'attendance_record_id' => $record->id,
                'break_in' => '12:00:00',
                'break_out' => '13:00:00',
            ]);
        }
    }
}
