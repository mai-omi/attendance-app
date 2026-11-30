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

        $clockIn = Carbon::parse($this->clock_in);
        $clockOut = Carbon::parse($this->clock_out);

        if (! $clockOut->greaterThan($clockIn)) {
            return null;
        }

        return $this->formatSecondsAsTime(max($clockIn->diffInSeconds($clockOut) - $this->totalBreakSeconds(), 0));
    }

    private function totalBreakSeconds(): int
    {
        return $this->attendanceBreaks->sum(
            fn (AttendanceBreak $break) => $break->break_out
                ? Carbon::parse($break->break_in)->diffInSeconds(Carbon::parse($break->break_out))
                : 0
        );
    }

    private function formatSecondsAsTime(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
