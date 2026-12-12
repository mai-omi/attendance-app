<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\GuardsGeneralUser;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

class StampCorrectionRequestController extends Controller
{
    use GuardsGeneralUser;

    /**
     * Shows the correction-request list (`/stamp_correction_request/list`),
     * shared by both roles: admins see every user's requests split into
     * pending/approved by the view, general users see only their own.
     *
     * @param  Request  $request  used to branch on the logged-in user's role.
     * @return View the admin or general-user application list, depending on role.
     */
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

    /**
     * Resolves a correction request's detail link (`/application/{id}`) to
     * the underlying attendance record's detail page.
     *
     * @param  Request  $request  used to assert the request belongs to the logged-in user.
     * @param  Application  $application  the correction request being viewed.
     * @return RedirectResponse to `/attendance/detail/{attendance_record_id}`.
     *
     * @throws HttpException (404) when it belongs to another user.
     */
    public function show(Request $request, Application $application): RedirectResponse
    {
        $this->generalUserOwning($request, $application);

        return redirect("/attendance/detail/{$application->attendance_record_id}");
    }
}
