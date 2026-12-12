<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardsGeneralUser;
use App\Http\Requests\StampCorrectionRequest;
use App\Models\Application;
use App\Models\ApplicationBreak;
use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Services\AttendanceCalculator;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class AttendanceController extends Controller
{
    use GuardsGeneralUser;

    public function __construct(private readonly AttendanceCalculator $calculator) {}

    /**
     * Shows the general user's 勤怠一覧画面 (PG05): every day of the target
     * month, with empty rows for days without an attendance record.
     *
     * @param  Request  $request  may carry a `date` (Y-m) query param; defaults to this month.
     * @return View the monthly attendance list, with adjacent-month navigation links.
     */
    public function list(Request $request): View
    {
        $user = $this->generalUser($request);
        $date = $this->calculator->resolveTargetMonth($request->query('date'));

        $recordsByDate = $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->get()
            ->keyBy(fn (AttendanceRecord $record) => $record->date->toDateString());

        $period = CarbonPeriod::create($date->copy(), $date->copy()->endOfMonth());

        $formattedAttendanceRecords = collect($period)->map(
            fn (Carbon $day) => $this->calculator->formatDayRow($day, $recordsByDate->get($day->toDateString()))
        );

        return view('user.user-attendance-list', [
            'date' => $date,
            'previousMonth' => $date->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $date->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    /**
     * `GET /attendance/{id}`, shared by both roles: an admin sees the
     * 勤怠詳細画面 (管理者) directly, a general user is redirected to their
     * own `/attendance/detail/{id}` route.
     *
     * @param  Request  $request  used to branch on the logged-in user's role.
     * @param  AttendanceRecord  $attendanceRecord  resolved via route-model binding.
     * @return View|RedirectResponse the admin detail view, or a redirect for a general user.
     *
     * @throws HttpException (404) when a general user does not own the record.
     */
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

    /**
     * Shows the general user's own 勤怠詳細画面 (`/attendance/detail/{id}`),
     * displaying a pending correction request's requested values instead of
     * the record's actual values, if one exists.
     *
     * @param  Request  $request  used to assert the record belongs to the logged-in user.
     * @param  AttendanceRecord  $attendanceRecord  resolved via route-model binding.
     * @return View the detail screen, editable for a new correction request.
     *
     * @throws HttpException (403/404) when the user is an admin or does not own the record.
     */
    public function detail(Request $request, AttendanceRecord $attendanceRecord): View
    {
        $this->generalUserOwning($request, $attendanceRecord);

        $application = $attendanceRecord->pendingApplication();

        return view('user.user-detail', [
            'user' => $request->user(),
            'data' => $this->detailData($attendanceRecord, $application),
        ]);
    }

    /**
     * `POST /attendance/{id}`, shared by both roles: an admin updates the
     * AttendanceRecord directly (unless a correction request is already
     * pending on it), a general user instead creates a new pending
     * Application rather than editing the record itself.
     *
     * @param  StampCorrectionRequest  $request  validated clock-in/out, breaks and comment.
     * @param  AttendanceRecord  $attendanceRecord  resolved via route-model binding.
     * @return RedirectResponse back to the admin detail page, or the general user's detail page.
     *
     * @throws HttpException (404) when a general user does not own the record.
     */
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

    /**
     * Overwrites an attendance record's clock-in/out, comment and breaks
     * with an admin's directly-submitted edit (no approval step).
     *
     * @param  StampCorrectionRequest  $request  validated clock-in/out, breaks and comment.
     * @param  AttendanceRecord  $attendanceRecord  the record being edited.
     */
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
            'clock_in' => $this->calculator->formatTime($clockIn),
            'clock_out' => $this->calculator->formatTime($clockOut),
            'breaks' => $breaks
                ->map(fn ($break) => $this->calculator->formatBreak($break->break_in, $break->break_out))
                ->values()
                ->all(),
            'comment' => $comment ?? '',
            'application' => $application,
        ];
    }
}
