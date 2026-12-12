<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\User;
use App\Services\AttendanceCalculator;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function __construct(private readonly AttendanceCalculator $calculator) {}

    /**
     * Shows every general user's attendance for a single day (管理者の日時勤怠一覧画面).
     *
     * @param  Request  $request  may carry a `date` (Y-m-d) query param; defaults to today.
     * @return View the admin daily attendance list, with adjacent-day navigation links.
     */
    public function list(Request $request): View
    {
        $date = $this->calculator->resolveTargetDate($request->query('date'));

        $users = User::where('role', User::ROLE_GENERAL)->orderBy('id')->get();

        $attendanceRecords = AttendanceRecord::whereDate('date', $date)
            ->with('attendanceBreaks')
            ->get();

        return view('admin.admin-attendance-list', [
            'date' => $date,
            'previousDay' => $date->copy()->subDay()->format('Y-m-d'),
            'nextDay' => $date->copy()->addDay()->format('Y-m-d'),
            'users' => $users,
            'attendanceRecords' => $attendanceRecords,
        ]);
    }
}
