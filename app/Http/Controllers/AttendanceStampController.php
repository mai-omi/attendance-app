<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardsGeneralUser;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceStampController extends Controller
{
    use GuardsGeneralUser;

    /**
     * Shows the general user's 勤怠登録画面 (PG03): today's clock-in/break/
     * clock-out status and the current date/time.
     *
     * @param  Request  $request  used only to resolve the authenticated general user.
     * @return View the registration screen, with `user.attendance_status` set.
     */
    public function index(Request $request): View
    {
        $user = $this->generalUser($request);
        $attendanceRecord = $this->findTodaysRecord($user);

        $userForView = (clone $user);
        $userForView->attendance_status = $this->resolveStatus($attendanceRecord);

        return view('user.attendance-register', [
            'user' => $userForView,
            'formattedDate' => now()->translatedFormat('Y年n月j日(D)'),
            'formattedTime' => now()->format('H:i'),
        ]);
    }

    /**
     * Applies a single stamp action (clock_in/break_in/break_out/clock_out)
     * to today's attendance record, ignoring the submission if it does not
     * match the user's current status (e.g. clocking in twice).
     *
     * @param  Request  $request  carries the `action` field chosen on the registration screen.
     * @return RedirectResponse back to the registration screen.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->generalUser($request);
        $attendanceRecord = $this->findTodaysRecord($user);
        $status = $this->resolveStatus($attendanceRecord);
        $action = $request->string('action')->toString();

        if ($action === 'clock_in' && $status === '勤務外') {
            $this->clockIn($user);
        } elseif ($action === 'break_in' && $status === '出勤中') {
            $this->breakIn($attendanceRecord);
        } elseif ($action === 'break_out' && $status === '休憩中') {
            $this->breakOut($attendanceRecord);
        } elseif ($action === 'clock_out' && $status === '出勤中') {
            $this->clockOut($attendanceRecord);
        }

        return redirect('/attendance');
    }

    /**
     * @param  User  $user  the logged-in general user.
     * @return AttendanceRecord|null today's record (with its breaks eager-loaded), if one exists.
     */
    private function findTodaysRecord(User $user): ?AttendanceRecord
    {
        return $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereDate('date', Carbon::today())
            ->first();
    }

    /**
     * Derives the display status (勤務外/出勤中/休憩中/退勤済) from today's record.
     *
     * @param  AttendanceRecord|null  $attendanceRecord  today's record, or null if none yet.
     * @return string one of 勤務外, 出勤中, 休憩中, 退勤済.
     */
    private function resolveStatus(?AttendanceRecord $attendanceRecord): string
    {
        if (! $attendanceRecord) {
            return '勤務外';
        }

        if ($attendanceRecord->clock_out) {
            return '退勤済';
        }

        return $this->findOpenBreak($attendanceRecord) ? '休憩中' : '出勤中';
    }

    /**
     * @param  AttendanceRecord  $attendanceRecord  the record to search.
     * @return AttendanceBreak|null the break row still missing a break_out, if any.
     */
    private function findOpenBreak(AttendanceRecord $attendanceRecord): ?AttendanceBreak
    {
        return $attendanceRecord->attendanceBreaks
            ->first(fn (AttendanceBreak $break) => is_null($break->break_out));
    }

    /**
     * Creates today's attendance record with the current time as clock_in,
     * guarding against duplicate creation via `firstOrCreate`.
     *
     * @param  User  $user  the general user clocking in.
     */
    private function clockIn(User $user): void
    {
        $user->attendanceRecords()->firstOrCreate(
            ['date' => Carbon::today()->toDateString()],
            ['clock_in' => now()->format('H:i:s')]
        );
    }

    /**
     * Opens a new break on today's record with the current time as break_in.
     *
     * @param  AttendanceRecord  $attendanceRecord  today's attendance record.
     */
    private function breakIn(AttendanceRecord $attendanceRecord): void
    {
        $attendanceRecord->attendanceBreaks()->create([
            'break_in' => now()->format('H:i:s'),
        ]);
    }

    /**
     * Closes the currently open break with the current time as break_out, if one exists.
     *
     * @param  AttendanceRecord  $attendanceRecord  today's attendance record.
     */
    private function breakOut(AttendanceRecord $attendanceRecord): void
    {
        $this->findOpenBreak($attendanceRecord)?->update(['break_out' => now()->format('H:i:s')]);
    }

    /**
     * Sets today's record's clock_out to the current time.
     *
     * @param  AttendanceRecord  $attendanceRecord  today's attendance record.
     */
    private function clockOut(AttendanceRecord $attendanceRecord): void
    {
        $attendanceRecord->update(['clock_out' => now()->format('H:i:s')]);
    }
}
