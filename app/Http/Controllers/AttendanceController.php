<?php

namespace App\Http\Controllers;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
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

    public function list(Request $request): View
    {
        $user = $this->generalUser($request);
        $date = $this->resolveTargetMonth($request);

        $recordsByDate = $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->get()
            ->keyBy(fn (AttendanceRecord $record) => $record->date->toDateString());

        $period = CarbonPeriod::create($date->copy(), $date->copy()->endOfMonth());

        $formattedAttendanceRecords = collect($period)->map(
            fn (Carbon $day) => $this->formatDayRow($day, $recordsByDate->get($day->toDateString()))
        );

        return view('user.user-attendance-list', [
            'date' => $date,
            'previousMonth' => $date->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $date->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    private function resolveTargetMonth(Request $request): Carbon
    {
        $date = $request->query('date');

        if (! is_string($date) || $date === '') {
            return Carbon::today()->startOfMonth();
        }

        try {
            return Carbon::parse($date)->startOfMonth();
        } catch (\Throwable) {
            return Carbon::today()->startOfMonth();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDayRow(Carbon $day, ?AttendanceRecord $record): array
    {
        $breakSeconds = $record ? $this->totalBreakSeconds($record) : 0;

        $totalTime = null;
        if ($record && $record->clock_in && $record->clock_out) {
            $clockIn = Carbon::parse($record->clock_in);
            $clockOut = Carbon::parse($record->clock_out);
            $workSeconds = $clockOut->greaterThan($clockIn)
                ? $clockIn->diffInSeconds($clockOut) - $breakSeconds
                : 0;
            $totalTime = $this->formatDuration(max($workSeconds, 0));
        }

        return [
            'id' => $record?->id,
            'date' => $day->translatedFormat('n/j(D)'),
            'clock_in' => $record?->clock_in ? Carbon::parse($record->clock_in)->format('H:i') : '',
            'clock_out' => $record?->clock_out ? Carbon::parse($record->clock_out)->format('H:i') : '',
            'total_break_time' => $record ? $this->formatDuration($breakSeconds) : null,
            'total_time' => $totalTime,
        ];
    }

    private function totalBreakSeconds(AttendanceRecord $record): int
    {
        return $record->attendanceBreaks->sum(
            fn (AttendanceBreak $break) => $break->break_out
                ? Carbon::parse($break->break_in)->diffInSeconds(Carbon::parse($break->break_out))
                : 0
        );
    }

    private function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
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
