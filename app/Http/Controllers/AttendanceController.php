<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardsGeneralUser;
use App\Http\Requests\StampCorrectionRequest;
use App\Models\Application;
use App\Models\ApplicationBreak;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    use GuardsGeneralUser;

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

    public function report(Request $request): View
    {
        $user = $this->generalUser($request);

        $start = Carbon::today()->subMonths(5)->startOfMonth();
        $end = Carbon::today()->endOfMonth();

        $records = $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get();

        $completed = $records->filter(fn (AttendanceRecord $r) => $r->workMinutes() !== null);
        $currentMonthKey = Carbon::today()->format('Y-m');
        $currentMonthRecords = $records->filter(
            fn (AttendanceRecord $r) => $r->date->format('Y-m') === $currentMonthKey
        );

        return view('reports.index', [
            'summary' => $this->buildReportSummary($completed),
            'monthlyTrend' => $this->buildMonthlyTrend($completed, $start),
            'anomalies' => $this->buildAnomalies($currentMonthRecords),
        ]);
    }

    public function show(Request $request, AttendanceRecord $attendanceRecord): View|RedirectResponse
    {
        if ($request->user()->isAdmin()) {
            return view('admin.admin-detail', [
                'user' => $attendanceRecord->user,
                'attendanceRecord' => $this->detailData($attendanceRecord, null),
            ]);
        }

        $this->generalUserOwning($request, $attendanceRecord);

        return redirect("/attendance/detail/{$attendanceRecord->id}");
    }

    public function detail(Request $request, AttendanceRecord $attendanceRecord): View
    {
        $this->generalUserOwning($request, $attendanceRecord);

        $application = $attendanceRecord->pendingApplication();

        return view('user.user-detail', [
            'user' => $request->user(),
            'data' => $this->detailData($attendanceRecord, $application),
        ]);
    }

    public function update(StampCorrectionRequest $request, AttendanceRecord $attendanceRecord): RedirectResponse
    {
        if ($request->user()->isAdmin()) {
            if ($attendanceRecord->pendingApplication()) {
                return back()->withErrors([
                    'new_clock_in' => '既に修正申請が保留中のため、直接修正はできません',
                ]);
            }

            $this->applyDirectEdit($request, $attendanceRecord);

            return redirect("/attendance/{$attendanceRecord->id}");
        }

        $user = $this->generalUserOwning($request, $attendanceRecord);

        if (! $attendanceRecord->pendingApplication()) {
            $application = $attendanceRecord->applications()->create([
                'user_id' => $user->id,
                'status' => Application::STATUS_PENDING,
                'requested_clock_in' => $request->input('new_clock_in') ?: null,
                'requested_clock_out' => $request->input('new_clock_out') ?: null,
                'requested_comment' => $request->input('comment'),
            ]);

            if ($breaks = array_values($request->submittedBreaks())) {
                $now = now();
                ApplicationBreak::insert(array_map(
                    fn (array $break) => $break + ['application_id' => $application->id, 'created_at' => $now, 'updated_at' => $now],
                    $breaks
                ));
            }
        }

        return redirect("/attendance/detail/{$attendanceRecord->id}");
    }

    private function applyDirectEdit(StampCorrectionRequest $request, AttendanceRecord $attendanceRecord): void
    {
        DB::transaction(function () use ($request, $attendanceRecord) {
            $attendanceRecord->update([
                'clock_in' => $request->input('new_clock_in') ?: null,
                'clock_out' => $request->input('new_clock_out') ?: null,
                'comment' => $request->input('comment'),
            ]);

            $attendanceRecord->attendanceBreaks()->delete();

            if ($breaks = array_values($request->submittedBreaks())) {
                $now = now();
                AttendanceBreak::insert(array_map(
                    fn (array $break) => $break + ['attendance_record_id' => $attendanceRecord->id, 'created_at' => $now, 'updated_at' => $now],
                    $breaks
                ));
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function detailData(AttendanceRecord $attendanceRecord, ?Application $application): array
    {
        $clockIn = $application ? $application->requested_clock_in : $attendanceRecord->clock_in;
        $clockOut = $application ? $application->requested_clock_out : $attendanceRecord->clock_out;
        $breaks = $application ? $application->proposalBreaks : $attendanceRecord->attendanceBreaks;
        $comment = $application ? $application->requested_comment : $attendanceRecord->comment;

        return [
            'id' => $attendanceRecord->id,
            'year' => $attendanceRecord->date->format('Y年'),
            'date' => $attendanceRecord->date->translatedFormat('n月j日(D)'),
            'clock_in' => $this->formatTime($clockIn),
            'clock_out' => $this->formatTime($clockOut),
            'breaks' => $breaks
                ->map(fn ($break) => $this->formatBreak($break->break_in, $break->break_out))
                ->values()
                ->all(),
            'comment' => $comment ?? '',
            'application' => $application,
        ];
    }

    /**
     * @return array{break_in: string, break_out: string}
     */
    private function formatBreak(?string $breakIn, ?string $breakOut): array
    {
        return [
            'break_in' => $this->formatTime($breakIn),
            'break_out' => $this->formatTime($breakOut),
        ];
    }

    private function formatTime(?string $time): string
    {
        return $time ? Carbon::parse($time)->format('H:i') : '';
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
     * @return array<string, int>
     */
    private function buildReportSummary(Collection $completed): array
    {
        $totalWorkMinutes = $completed->sum(fn (AttendanceRecord $r) => $r->workMinutes());
        $totalOvertimeMinutes = $completed->sum(fn (AttendanceRecord $r) => max($r->workMinutes() - 8 * 60, 0));

        return [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $totalOvertimeMinutes,
            'avg_work_minutes' => $completed->isNotEmpty() ? intdiv($totalWorkMinutes, $completed->count()) : 0,
        ];
    }

    /**
     * @return Collection<int, array<string, int|string>>
     */
    private function buildMonthlyTrend(Collection $completed, Carbon $start): Collection
    {
        $byMonth = $completed->groupBy(fn (AttendanceRecord $r) => $r->date->format('Y-m'));

        return collect(CarbonPeriod::create($start, '1 month', $start->copy()->addMonths(5)))
            ->map(function (Carbon $month) use ($byMonth) {
                $monthRecords = $byMonth->get($month->format('Y-m'), collect());

                return [
                    'month' => $month->format('Y/m'),
                    'work_minutes' => $monthRecords->sum(fn (AttendanceRecord $r) => $r->workMinutes()),
                    'overtime_minutes' => $monthRecords->sum(fn (AttendanceRecord $r) => max($r->workMinutes() - 8 * 60, 0)),
                ];
            });
    }

    /**
     * @return array<string, int>
     */
    private function buildAnomalies(Collection $currentMonthRecords): array
    {
        return [
            'late_count' => $currentMonthRecords->filter(fn (AttendanceRecord $r) => $r->clock_in > '09:00:00')->count(),
            'early_leave_count' => $currentMonthRecords->filter(
                fn (AttendanceRecord $r) => $r->clock_out !== null && $r->clock_out < '18:00:00'
            )->count(),
            'long_work_count' => $currentMonthRecords->filter(
                fn (AttendanceRecord $r) => $r->workMinutes() !== null && $r->workMinutes() > 10 * 60
            )->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatDayRow(Carbon $day, ?AttendanceRecord $record): array
    {
        $breakSeconds = $record ? $this->totalBreakSeconds($record) : 0;

        $totalTime = null;
        if ($record && $record->clock_in && $record->clock_out) {
            [$clockIn, $clockOut] = $this->resolveInterval($record->clock_in, $record->clock_out);
            $workSeconds = max($clockIn->diffInSeconds($clockOut) - $breakSeconds, 0);
            $totalTime = $this->formatDuration($workSeconds);
        }

        return [
            'id' => $record?->id,
            'date' => $day->translatedFormat('n/j(D)'),
            'clock_in' => $this->formatTime($record?->clock_in),
            'clock_out' => $this->formatTime($record?->clock_out),
            'total_break_time' => ($record && $record->attendanceBreaks->isNotEmpty())
                ? $this->formatDuration($breakSeconds)
                : null,
            'total_time' => $totalTime,
        ];
    }

    private function totalBreakSeconds(AttendanceRecord $record): int
    {
        return $record->attendanceBreaks->sum(function (AttendanceBreak $break) {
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

    private function formatDuration(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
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
