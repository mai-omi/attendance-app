<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Concerns\GuardsAdmin;
use App\Models\Application;
use App\Models\AttendanceBreak;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class StampCorrectionRequestController extends Controller
{
    use GuardsAdmin;

    public function show(Request $request, Application $application): View
    {
        $this->adminOnly($request);

        $application->load(['user', 'attendanceRecord', 'proposalBreaks']);

        return view('admin.admin-application-detail', [
            'user' => $application->user,
            'application' => $application,
        ]);
    }

    public function approve(Request $request, Application $application): RedirectResponse
    {
        $this->adminOnly($request);

        DB::transaction(function () use ($application) {
            $locked = Application::whereKey($application->id)->lockForUpdate()->first();

            if ($locked->status !== Application::STATUS_PENDING) {
                return;
            }

            $attendanceRecord = $locked->attendanceRecord;

            $attendanceRecord->update([
                'clock_in' => $locked->requested_clock_in,
                'clock_out' => $locked->requested_clock_out,
                'comment' => $locked->requested_comment,
            ]);

            $attendanceRecord->attendanceBreaks()->delete();

            $breaks = $locked->proposalBreaks;
            if ($breaks->isNotEmpty()) {
                $now = now();
                AttendanceBreak::insert($breaks->map(fn ($break) => [
                    'attendance_record_id' => $attendanceRecord->id,
                    'break_in' => $break->break_in,
                    'break_out' => $break->break_out,
                    'created_at' => $now,
                    'updated_at' => $now,
                ])->all());
            }

            $locked->update([
                'status' => Application::STATUS_APPROVED,
                'approved_at' => now(),
            ]);
        });

        return redirect("/stamp_correction_request/approve/{$application->id}");
    }
}
