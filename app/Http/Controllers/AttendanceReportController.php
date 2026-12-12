<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardsGeneralUser;
use App\Models\AttendanceRecord;
use App\Services\AttendanceReportCalculator;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceReportController extends Controller
{
    use GuardsGeneralUser;

    public function __construct(private readonly AttendanceReportCalculator $calculator) {}

    /**
     * Shows the logged-in user's マイ勤怠レポート画面 (PG14): a basic summary,
     * monthly trend and current-month anomaly counts over the trailing six
     * months (this month plus the previous five), delegating the actual
     * aggregation to AttendanceReportCalculator.
     *
     * @param  Request  $request  used only to resolve the authenticated general user.
     * @return View the report screen with `summary`, `monthlyTrend` and `anomalies`.
     */
    public function index(Request $request): View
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
            'summary' => $this->calculator->buildReportSummary($completed),
            'monthlyTrend' => $this->calculator->buildMonthlyTrend($completed, $start),
            'anomalies' => $this->calculator->buildAnomalies($currentMonthRecords),
        ]);
    }
}
