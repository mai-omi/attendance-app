<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardsGeneralUser;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StampCorrectionRequestController extends Controller
{
    use GuardsGeneralUser;

    public function list(Request $request): View
    {
        if ($request->user()->isAdmin()) {
            return view('admin.admin-application-list', [
                'applications' => Application::with(['user', 'attendanceRecord'])->latest()->get(),
            ]);
        }

        $user = $this->generalUser($request);

        $applications = $user->applications()
            ->with('attendanceRecord')
            ->latest()
            ->get();

        $formattedApplications = $applications->map(fn (Application $application) => [
            'id' => $application->id,
            'approval_status' => $application->status === Application::STATUS_APPROVED ? '承認済み' : '承認待ち',
            'date' => $application->attendanceRecord->date->translatedFormat('Y年n月j日(D)'),
            'comment' => $application->requested_comment,
            'application_date' => $application->created_at->format('Y年n月j日 H:i'),
        ]);

        return view('user.user-application-list', [
            'user' => $user,
            'formattedApplications' => $formattedApplications,
        ]);
    }

    public function show(Request $request, Application $application): RedirectResponse
    {
        $this->generalUserOwning($request, $application);

        return redirect("/attendance/detail/{$application->attendance_record_id}");
    }
}
