<?php

namespace App\Policies;

use App\Models\AttendanceRecord;
use App\Models\User;

class AttendanceRecordPolicy
{
    /**
     * Admins may update/delete any attendance record.
     *
     * @param  User  $user  the acting user.
     * @param  string  $ability  the ability being checked (e.g. 'update', 'delete').
     * @return bool|null true to allow unconditionally, or null to fall through to the ability method.
     */
    public function before(User $user, string $ability): ?bool
    {
        return $user->isAdmin() ? true : null;
    }

    /**
     * @param  User  $user  the acting user.
     * @param  AttendanceRecord  $attendanceRecord  the record being updated.
     * @return bool true only when $user owns $attendanceRecord.
     */
    public function update(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }

    /**
     * @param  User  $user  the acting user.
     * @param  AttendanceRecord  $attendanceRecord  the record being deleted.
     * @return bool true only when $user owns $attendanceRecord.
     */
    public function delete(User $user, AttendanceRecord $attendanceRecord): bool
    {
        return $user->id === $attendanceRecord->user_id;
    }
}
