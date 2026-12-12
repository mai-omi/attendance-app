<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceCalculator;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StaffController extends Controller
{
    public function __construct(private readonly AttendanceCalculator $calculator) {}

    /**
     * @return View the スタッフ一覧画面 listing every general user.
     */
    public function list(): View
    {
        return view('admin.staff-list', [
            'users' => User::where('role', User::ROLE_GENERAL)->orderBy('id')->get(),
        ]);
    }

    /**
     * Shows a single staff member's 月次勤怠一覧画面: every day of the target
     * month, with empty rows for days without an attendance record.
     *
     * @param  Request  $request  may carry a `date` (Y-m) query param; defaults to this month.
     * @param  User  $user  the staff member, resolved via route-model binding.
     * @return View the monthly attendance list, with adjacent-month navigation links.
     */
    public function attendanceList(Request $request, User $user): View
    {
        $date = $this->calculator->resolveTargetMonth($request->query('date'));

        $formattedAttendanceRecords = $this->buildFormattedRows($user, $date);

        return view('admin.staff-attendance-list', [
            'user' => $user,
            'date' => $date,
            'previousMonth' => $date->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $date->copy()->addMonth()->format('Y-m'),
            'formattedAttendanceRecords' => $formattedAttendanceRecords,
        ]);
    }

    /**
     * Streams a UTF-8-BOM CSV of one staff member's month of attendance
     * (FN045), so Excel does not mangle the Japanese header row.
     *
     * @param  Request  $request  body fields `user_id` and `year_month` (POST /export).
     * @return StreamedResponse a `text/csv` download named `attendance_{user_id}_{Y-m}.csv`.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $user = User::find($request->input('user_id'));

        if (! $user) {
            abort(404);
        }

        $date = $this->calculator->resolveTargetMonth($request->input('year_month'));
        $rows = $this->buildFormattedRows($user, $date);

        $filename = "attendance_{$user->id}_{$date->format('Y-m')}.csv";

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['日付', '出勤', '退勤', '休憩', '合計']);

            foreach ($rows as $row) {
                fputcsv($output, [
                    $row['date'],
                    $row['clock_in'],
                    $row['clock_out'],
                    $this->toHoursAndMinutes($row['total_break_time']),
                    $this->toHoursAndMinutes($row['total_time']),
                ]);
            }

            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function buildFormattedRows(User $user, Carbon $date): Collection
    {
        $recordsByDate = $user->attendanceRecords()
            ->with('attendanceBreaks')
            ->whereYear('date', $date->year)
            ->whereMonth('date', $date->month)
            ->get()
            ->keyBy(fn (AttendanceRecord $record) => $record->date->toDateString());

        $period = CarbonPeriod::create($date->copy(), $date->copy()->endOfMonth());

        return collect($period)->map(
            fn (Carbon $day) => $this->calculator->formatDayRow($day, $recordsByDate->get($day->toDateString()))
        );
    }

    /**
     * Matches the blade's `Carbon::parse($duration)->format('G:i')` display
     * (no leading zero on the hour, seconds dropped) without re-parsing a
     * string that AttendanceCalculator::formatDuration() already built from
     * known-good parts.
     */
    private function toHoursAndMinutes(?string $duration): string
    {
        if (! $duration) {
            return '';
        }

        [$hours, $minutes] = explode(':', $duration);

        return ((int) $hours).':'.$minutes;
    }
}
