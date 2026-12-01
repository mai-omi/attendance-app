<?php

namespace App\Models;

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function attendanceRecord(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class);
    }

    public function proposalBreaks(): HasMany
    {
        return $this->hasMany(ApplicationBreak::class);
    }

    public function getApprovalStatusAttribute(): string
    {
        return $this->status === self::STATUS_APPROVED ? '承認済み' : '承認待ち';
    }

    public function getCommentAttribute(): ?string
    {
        return $this->requested_comment;
    }

    public function getApplicationDateAttribute(): Carbon
    {
        return $this->created_at;
    }

    public function getNewDateAttribute(): Carbon
    {
        return $this->attendanceRecord->date;
    }

    public function getNewClockInAttribute(): string
    {
        return $this->formatTime($this->requested_clock_in);
    }

    public function getNewClockOutAttribute(): string
    {
        return $this->formatTime($this->requested_clock_out);
    }

    private function formatTime(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('H:i') : '';
    }
}
