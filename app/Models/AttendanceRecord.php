<?php

namespace App\Models;

use App\Services\AttendanceCalculator;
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

    /**
     * @return BelongsTo<User, AttendanceRecord> the user this record belongs to.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<AttendanceBreak> every break taken during this day's shift.
     */
    public function attendanceBreaks(): HasMany
    {
        return $this->hasMany(AttendanceBreak::class);
    }

    /**
     * @return HasMany<Application> every correction request filed against this record.
     */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /**
     * @return Application|null the not-yet-approved correction request for this record, if any, with its proposed breaks eager-loaded.
     */
    public function pendingApplication(): ?Application
    {
        return $this->applications()
            ->where('status', Application::STATUS_PENDING)
            ->with('proposalBreaks')
            ->first();
    }

    /**
     * @return string|null total break duration formatted as H:i:s, or null when there are no breaks.
     */
    public function getTotalBreakTimeAttribute(): ?string
    {
        if ($this->attendanceBreaks->isEmpty()) {
            return null;
        }

        $calculator = app(AttendanceCalculator::class);

        return $calculator->formatDuration($calculator->totalBreakSeconds($this->attendanceBreaks));
    }

    /**
     * @return string|null total worked duration (clock_in to clock_out minus breaks) formatted as H:i:s, or null while the shift is still open.
     */
    public function getTotalTimeAttribute(): ?string
    {
        $seconds = app(AttendanceCalculator::class)->workSeconds($this);

        return $seconds === null ? null : app(AttendanceCalculator::class)->formatDuration($seconds);
    }

    /**
     * Worked minutes for the day, or null if the shift isn't complete yet
     * (no clock_out). Same calculation as total_time, without formatting it
     * as a string first, for callers that need to sum/average it.
     */
    public function workMinutes(): ?int
    {
        return app(AttendanceCalculator::class)->workMinutes($this);
    }
}
