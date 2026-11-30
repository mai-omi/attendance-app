<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AttendanceController extends Controller
{
    public function list(Request $request): View
    {
        $date = $this->resolveTargetDate($request);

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

    private function resolveTargetDate(Request $request): Carbon
    {
        $date = $request->query('date');

        if (! is_string($date) || $date === '') {
            return Carbon::today();
        }

        try {
            return Carbon::parse($date)->startOfDay();
        } catch (\Throwable) {
            return Carbon::today();
        }
    }
}
