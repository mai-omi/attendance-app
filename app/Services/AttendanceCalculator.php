<?php

namespace App\Services;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Time/duration calculations shared by the attendance screens, the staff CSV
 * export, and the AttendanceRecord/Application models. Centralizing these
 * removes the near-identical private helpers that used to be duplicated
 * across AttendanceController, Admin\StaffController, and both models.
 */
class AttendanceCalculator
{
    /**
     * Parses a `?date=` query value into the first day of that month,
     * falling back to the current month on a missing/unparsable value.
     */
    public function resolveTargetMonth(mixed $value): Carbon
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
     * Parses a `?date=` query value into that calendar day, falling back to
     * today on a missing/unparsable value.
     */
    public function resolveTargetDate(mixed $value): Carbon
    {
        if (! is_string($value) || $value === '') {
            return Carbon::today();
        }

        try {
            return Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return Carbon::today();
        }
    }

    /**
     * @param  string|null  $time  an H:i:s (or similar) time-of-day string.
     * @return string the time formatted as H:i, or '' when $time is null.
     */
    public function formatTime(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('H:i') : '';
    }

    /**
     * @param  int  $seconds  a non-negative duration in seconds.
     * @return string the duration formatted as H:i:s (hours unbounded, zero-padded).
     */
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
}
