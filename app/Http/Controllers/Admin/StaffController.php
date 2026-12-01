<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffController extends Controller
{
    public function list(): View
    {
        return view('admin.staff-list', [
            'users' => User::where('role', User::ROLE_GENERAL)->orderBy('id')->get(),
        ]);
    }

    public function attendanceList(Request $request, User $user): View
    {
        $date = $this->resolveTargetMonth($request->query('date'));

        $formattedAttendanceRecords = $this->buildFormattedRows($user, $date);

        return view('admin.staff-attendance-list', [
            'user' => $user,
            'date' => $date,
            'previousMonth' => $date->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $date->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        $user = User::find($request->input('user_id'));

        if (! $user) {
            abort(404);
        }

        $date = $this->resolveTargetMonth($request->input('year_month'));
        $rows = $this->buildFormattedRows($user, $date);

        $filename = "attendance_{$user->id}_{$date->format('Y-m')}.csv";

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['日付', '出勤', '退勤', '休憩', '合計']);

            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['date'],
                    $row['clock_in'],
                    $row['clock_out'],
                    $this->toHoursAndMinutes($row['total_break_time']),
                    $this->toHoursAndMinutes($row['total_time']),
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function buildFormattedRows(User $user, Carbon $date): Collection
    {
        $recordsByDate = $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->get()
            ->keyBy(fn (AttendanceRecord $record) => $record->date->toDateString());

        $period = CarbonPeriod::create($date->copy(), $date->copy()->endOfMonth());

        return collect($period)->map(
            fn (Carbon $day) => $this->formatDayRow($day, $recordsByDate->get($day->toDateString()))
        );
    }

    private function resolveTargetMonth(mixed $value): Carbon
    {
        if (! is_string($value) || $value === '') {
            return Carbon::today()->startOfMonth();
        }

        try {
            return Carbon::parse($value)->startOfMonth();
        } catch (\Throwable) {
            return Carbon::today()->startOfMonth();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDayRow(Carbon $day, ?AttendanceRecord $record): array
    {
        $breakSeconds = $record ? $this->totalBreakSeconds($record) : 0;

        $totalTime = null;
        if ($record && $record->clock_in && $record->clock_out) {
            [$clockIn, $clockOut] = $this->resolveInterval($record->clock_in, $record->clock_out);
            $workSeconds = max($clockIn->diffInSeconds($clockOut) - $breakSeconds, 0);
            $totalTime = $this->formatDuration($workSeconds);
        }

        return [
            'id' => $record?->id,
            'date' => $day->translatedFormat('n/j(D)'),
            'clock_in' => $this->formatTime($record?->clock_in),
            'clock_out' => $this->formatTime($record?->clock_out),
            'total_break_time' => ($record && $record->attendanceBreaks->isNotEmpty())
                ? $this->formatDuration($breakSeconds)
                : null,
            'total_time' => $totalTime,
        ];
    }

    private function totalBreakSeconds(AttendanceRecord $record): int
    {
        return $record->attendanceBreaks->sum(function (AttendanceBreak $break) {
            if (! $break->break_out) {
                return 0;
            }

            [$breakIn, $breakOut] = $this->resolveInterval($break->break_in, $break->break_out);

            return $breakIn->diffInSeconds($breakOut);
        });
    }

    /**
     * Anchors two bare time-of-day strings to the same date, rolling the end
     * time to the next day when it is earlier than the start time (an
     * overnight shift or break).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveInterval(string $start, string $end): array
    {
        $startAt = Carbon::parse($start);
        $endAt = Carbon::parse($end);

        if ($endAt->lessThan($startAt)) {
            $endAt->addDay();
        }

        return [$startAt, $endAt];
    }

    private function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Matches the blade's `Carbon::parse($duration)->format('G:i')` display
     * (no leading zero on the hour, seconds dropped) without re-parsing a
     * string that `formatDuration()` already built from known-good parts.
     */
    private function toHoursAndMinutes(?string $duration): string
    {
        if (! $duration) {
            return '';
        }

        [$hours, $minutes] = explode(':', $duration);

        return ((int) $hours).':'.$minutes;
    }

    private function formatTime(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('H:i') : '';
    }
}
