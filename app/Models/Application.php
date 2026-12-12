<?php

namespace App\Models;

use App\Services\AttendanceCalculator;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class Application extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 0;

    public const STATUS_APPROVED = 1;

    protected $fillable = [
        'attendance_record_id',
        'user_id',
        'status',
        'requested_clock_in',
        'requested_clock_out',
        'requested_comment',
        'approved_at',
    ];

    protected $casts = [
        'approved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, Application> the general user who submitted this request.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<AttendanceRecord, Application> the attendance record this request proposes to correct.
     */
    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    /**
     * @return HasMany<ApplicationBreak> the requested break times (one row per proposed break).
     */
    public function proposalBreaks(): HasMany
    {
        return $this->hasMany(ApplicationBreak::class);
    }

    /**
     * @return string 承認済み or 承認待ち, derived from `status`.
     */
    public function getApprovalStatusAttribute(): string
    {
        return $this->status === self::STATUS_APPROVED ? '承認済み' : '承認待ち';
    }

    /**
     * @return string|null the requested comment, exposed under the `comment` accessor name used by the views.
     */
    public function getCommentAttribute(): ?string
    {
        return $this->requested_comment;
    }

    /**
     * @return Carbon the timestamp the request was submitted.
     */
    public function getApplicationDateAttribute(): Carbon
    {
        return $this->created_at;
    }

    /**
     * @return Carbon the calendar date of the attendance record being corrected.
     */
    public function getNewDateAttribute(): Carbon
    {
        return $this->attendanceRecord->date;
    }

    /**
     * @return string the requested clock-in time formatted as H:i, or '' if none.
     */
    public function getNewClockInAttribute(): string
    {
        return app(AttendanceCalculator::class)->formatTime($this->requested_clock_in);
    }

    /**
     * @return string the requested clock-out time formatted as H:i, or '' if none.
     */
    public function getNewClockOutAttribute(): string
    {
        return app(AttendanceCalculator::class)->formatTime($this->requested_clock_out);
    }
}
