<?php

namespace App\Http\Controllers;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceController extends Controller
{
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

    private function generalUser(Request $request): User
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            throw new HttpException(403, 'この操作を実行する権限がありません。');
        }

        return $user;
    }

    private function findTodaysRecord(User $user): ?AttendanceRecord
    {
        return $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereDate('date', Carbon::today())
            ->first();
    }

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

    private function findOpenBreak(AttendanceRecord $attendanceRecord): ?AttendanceBreak
    {
        return $attendanceRecord->attendanceBreaks
            ->first(fn (AttendanceBreak $break) => is_null($break->break_out));
    }

    private function clockIn(User $user): void
    {
        $user->attendanceRecords()->firstOrCreate(
            ['date' => Carbon::today()->toDateString()],
            ['clock_in' => now()->format('H:i:s')]
        );
    }

    private function breakIn(AttendanceRecord $attendanceRecord): void
    {
        $attendanceRecord->attendanceBreaks()->create([
            'break_in' => now()->format('H:i:s'),
        ]);
    }

    private function breakOut(AttendanceRecord $attendanceRecord): void
    {
        $this->findOpenBreak($attendanceRecord)?->update(['break_out' => now()->format('H:i:s')]);
    }

    private function clockOut(AttendanceRecord $attendanceRecord): void
    {
        $attendanceRecord->update(['clock_out' => now()->format('H:i:s')]);
    }
}
