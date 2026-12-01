<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'date',
        'clock_in',
        'clock_out',
        'comment',
    ];

    protected $casts = [
        'date' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendanceBreaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class);
    }

    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    public function pendingApplication(): ?Application
    {
        return $this->applications()
            ->where('status', Application::STATUS_PENDING)
            ->with('proposalBreaks')
            ->first();
    }

    public function getTotalBreakTimeAttribute(): ?string
    {
        if ($this->attendanceBreaks->isEmpty()) {
            return null;
        }

        return $this->formatSecondsAsTime($this->totalBreakSeconds());
    }

    public function getTotalTimeAttribute(): ?string
    {
        if (! $this->clock_in || ! $this->clock_out) {
            return null;
        }

        [$clockIn, $clockOut] = $this->resolveInterval($this->clock_in, $this->clock_out);

        return $this->formatSecondsAsTime(max($clockIn->diffInSeconds($clockOut) - $this->totalBreakSeconds(), 0));
    }

    /**
     * Worked minutes for the day, or null if the shift isn't complete yet
     * (no clock_out). Same calculation as total_time, without formatting it
     * as a string first, for callers that need to sum/average it.
     */
    public function workMinutes(): ?int
    {
        if (! $this->clock_in || ! $this->clock_out) {
            return null;
        }

        [$clockIn, $clockOut] = $this->resolveInterval($this->clock_in, $this->clock_out);

        return intdiv(max($clockIn->diffInSeconds($clockOut) - $this->totalBreakSeconds(), 0), 60);
    }

    private function totalBreakSeconds(): int
    {
        return $this->attendanceBreaks->sum(function (AttendanceBreak $break) {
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

    private function formatSecondsAsTime(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
