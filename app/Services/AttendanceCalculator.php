<?php

namespace App\Services;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Time/duration calculations shared by the attendance screens, the staff CSV
 * export, and the AttendanceRecord/Application models. Centralizing these
 * removes the near-identical private helpers that used to be duplicated
 * across AttendanceController, Admin\StaffController, and both models.
 */
class AttendanceCalculator
{
    private const STANDARD_CLOCK_IN = '09:00:00';

    private const STANDARD_CLOCK_OUT = '18:00:00';

    private const STANDARD_WORK_MINUTES = 8 * 60;

    private const LONG_WORK_THRESHOLD_MINUTES = 10 * 60;

    public function formatTime(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('H:i') : '';
    }

    public function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }

    /**
     * Anchors two bare time-of-day strings to the same date, rolling the end
     * time to the next day when it is earlier than the start time (an
     * overnight shift or break).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function resolveInterval(string $start, string $end): array
    {
        $startAt = Carbon::parse($start);
        $endAt = Carbon::parse($end);

        if ($endAt->lessThan($startAt)) {
            $endAt->addDay();
        }

        return [$startAt, $endAt];
    }

    /**
     * @param  Collection<int, AttendanceBreak>  $breaks
     */
    public function totalBreakSeconds(Collection $breaks): int
    {
        return $breaks->sum(function (AttendanceBreak $break) {
            if (! $break->break_out) {
                return 0;
            }

            [$breakIn, $breakOut] = $this->resolveInterval($break->break_in, $break->break_out);

            return $breakIn->diffInSeconds($breakOut);
        });
    }

    /**
     * Worked seconds for a completed shift, or null if it isn't complete yet
     * (no clock_out). Second-level precision, for display formatting.
     */
    public function workSeconds(AttendanceRecord $record): ?int
    {
        if (! $record->clock_in || ! $record->clock_out) {
            return null;
        }

        [$clockIn, $clockOut] = $this->resolveInterval($record->clock_in, $record->clock_out);

        return max($clockIn->diffInSeconds($clockOut) - $this->totalBreakSeconds($record->attendanceBreaks), 0);
    }

    /**
     * Worked minutes for the day, or null if the shift isn't complete yet.
     * Floors to the minute, for callers that sum/average across many days
     * (the my-attendance-report aggregates below).
     */
    public function workMinutes(AttendanceRecord $record): ?int
    {
        $seconds = $this->workSeconds($record);

        return $seconds === null ? null : intdiv($seconds, 60);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatDayRow(Carbon $day, ?AttendanceRecord $record): array
    {
        $breakSeconds = $record ? $this->totalBreakSeconds($record->attendanceBreaks) : 0;
        $workSeconds = $record ? $this->workSeconds($record) : null;

        return [
            'id' => $record?->id,
            'date' => $day->translatedFormat('n/j(D)'),
            'clock_in' => $this->formatTime($record?->clock_in),
            'clock_out' => $this->formatTime($record?->clock_out),
            'total_break_time' => ($record && $record->attendanceBreaks->isNotEmpty())
                ? $this->formatDuration($breakSeconds)
                : null,
            'total_time' => $workSeconds !== null ? $this->formatDuration($workSeconds) : null,
        ];
    }

    /**
     * @param  array{break_in: string, break_out: string}  $break
     * @return array{break_in: string, break_out: string}
     */
    public function formatBreak(?string $breakIn, ?string $breakOut): array
    {
        return [
            'break_in' => $this->formatTime($breakIn),
            'break_out' => $this->formatTime($breakOut),
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $completed
     * @return array<string, int>
     */
    public function buildReportSummary(Collection $completed): array
    {
        $totalWorkMinutes = $completed->sum(fn (AttendanceRecord $r) => $this->workMinutes($r));
        $totalOvertimeMinutes = $completed->sum(
            fn (AttendanceRecord $r) => max($this->workMinutes($r) - self::STANDARD_WORK_MINUTES, 0)
        );

        return [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $totalOvertimeMinutes,
            'avg_work_minutes' => $completed->isNotEmpty() ? intdiv($totalWorkMinutes, $completed->count()) : 0,
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $completed
     * @return Collection<int, array<string, int|string>>
     */
    public function buildMonthlyTrend(Collection $completed, Carbon $start): Collection
    {
        $byMonth = $completed->groupBy(fn (AttendanceRecord $r) => $r->date->format('Y-m'));

        return collect(CarbonPeriod::create($start, '1 month', $start->copy()->addMonths(5)))
            ->map(function (Carbon $month) use ($byMonth) {
                $monthRecords = $byMonth->get($month->format('Y-m'), collect());

                return [
                    'month' => $month->format('Y/m'),
                    'work_minutes' => $monthRecords->sum(fn (AttendanceRecord $r) => $this->workMinutes($r)),
                    'overtime_minutes' => $monthRecords->sum(
                        fn (AttendanceRecord $r) => max($this->workMinutes($r) - self::STANDARD_WORK_MINUTES, 0)
                    ),
                ];
            });
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $currentMonthRecords
     * @return array<string, int>
     */
    public function buildAnomalies(Collection $currentMonthRecords): array
    {
        return [
            'late_count' => $currentMonthRecords
                ->filter(fn (AttendanceRecord $r) => $r->clock_in > self::STANDARD_CLOCK_IN)
                ->count(),
            'early_leave_count' => $currentMonthRecords->filter(
                fn (AttendanceRecord $r) => $r->clock_out !== null && $r->clock_out < self::STANDARD_CLOCK_OUT
            )->count(),
            'long_work_count' => $currentMonthRecords->filter(
                fn (AttendanceRecord $r) => $this->workMinutes($r) !== null
                    && $this->workMinutes($r) > self::LONG_WORK_THRESHOLD_MINUTES
            )->count(),
        ];
    }
}
