<?php

namespace App\Services;

use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;

/**
 * Aggregates for the my-attendance-report screen (basic summary, monthly
 * trend, anomaly detection). Split out from AttendanceCalculator since
 * these three methods are only used by AttendanceReportController, unlike
 * the per-record time calculations the rest of the app shares.
 */
class AttendanceReportCalculator
{
    private const STANDARD_CLOCK_IN = '09:00:00';

    private const STANDARD_CLOCK_OUT = '18:00:00';

    private const STANDARD_WORK_MINUTES = 8 * 60;

    private const LONG_WORK_THRESHOLD_MINUTES = 10 * 60;

    public function __construct(private readonly AttendanceCalculator $calculator) {}

    /**
     * @param  Collection<int, AttendanceRecord>  $completed
     * @return array<string, int>
     */
    public function buildReportSummary(Collection $completed): array
    {
        $totalWorkMinutes = $completed->sum(fn (AttendanceRecord $r) => $this->calculator->workMinutes($r));
        $totalOvertimeMinutes = $completed->sum(
            fn (AttendanceRecord $r) => max($this->calculator->workMinutes($r) - self::STANDARD_WORK_MINUTES, 0)
        );

        return [
            'total_work_minutes' => $totalWorkMinutes,
            'total_overtime_minutes' => $totalOvertimeMinutes,
            'avg_work_minutes' => $completed->isNotEmpty() ? intdiv($totalWorkMinutes, $completed->count()) : 0,
        ];
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $completed
     * @return Collection<int, array<string, int|string>>
     */
    public function buildMonthlyTrend(Collection $completed, Carbon $start): Collection
    {
        $byMonth = $completed->groupBy(fn (AttendanceRecord $r) => $r->date->format('Y-m'));

        return collect(CarbonPeriod::create($start, '1 month', $start->copy()->addMonths(5)))
            ->map(function (Carbon $month) use ($byMonth) {
                $monthRecords = $byMonth->get($month->format('Y-m'), collect());

                return [
                    'month' => $month->format('Y/m'),
                    'work_minutes' => $monthRecords->sum(fn (AttendanceRecord $r) => $this->calculator->workMinutes($r)),
                    'overtime_minutes' => $monthRecords->sum(
                        fn (AttendanceRecord $r) => max($this->calculator->workMinutes($r) - self::STANDARD_WORK_MINUTES, 0)
                    ),
                ];
            });
    }

    /**
     * @param  Collection<int, AttendanceRecord>  $currentMonthRecords
     * @return array<string, int>
     */
    public function buildAnomalies(Collection $currentMonthRecords): array
    {
        return [
            'late_count' => $currentMonthRecords
                ->filter(fn (AttendanceRecord $r) => $r->clock_in > self::STANDARD_CLOCK_IN)
                ->count(),
            'early_leave_count' => $currentMonthRecords->filter(
                fn (AttendanceRecord $r) => $r->clock_out !== null && $r->clock_out < self::STANDARD_CLOCK_OUT
            )->count(),
            'long_work_count' => $currentMonthRecords->filter(
                fn (AttendanceRecord $r) => $this->calculator->workMinutes($r) !== null
                    && $this->calculator->workMinutes($r) > self::LONG_WORK_THRESHOLD_MINUTES
            )->count(),
        ];
    }
}
