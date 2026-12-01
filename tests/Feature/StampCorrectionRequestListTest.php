<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StampCorrectionRequestListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/stamp_correction_request/list');

        $response->assertRedirect('/login');
    }

    public function test_admin_sees_the_admin_application_list_view(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewIs('admin.admin-application-list');
    }

    public function test_pending_application_is_shown_with_pending_status(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
            'requested_comment' => '電車遅延のため',
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewHas('formattedApplications', function ($rows) use ($application) {
            $row = $rows->firstWhere('id', $application->id);

            return $row && $row['approval_status'] === '承認待ち';
        });
    }

    public function test_approved_application_is_shown_with_approved_status(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_APPROVED,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertViewHas('formattedApplications', function ($rows) use ($application) {
            $row = $rows->firstWhere('id', $application->id);

            return $row && $row['approval_status'] === '承認済み';
        });
    }

    public function test_formatted_fields_match_the_underlying_data(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-15', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
            'requested_comment' => '電車遅延のため',
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertViewHas('formattedApplications', function ($rows) use ($application) {
            $row = $rows->firstWhere('id', $application->id);

            return $row
                && $row['date'] === '2026年11月15日(日)'
                && $row['comment'] === '電車遅延のため'
                && $row['application_date'] === $application->created_at->format('Y年n月j日 H:i');
        });
    }

    public function test_comment_can_be_null(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertViewHas('formattedApplications', function ($rows) use ($application) {
            $row = $rows->firstWhere('id', $application->id);

            return $row && $row['comment'] === null;
        });
    }

    public function test_another_users_applications_are_not_shown(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $record = $other->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $record->applications()->create([
            'user_id' => $other->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/stamp_correction_request/list');

        $response->assertViewHas('formattedApplications', fn ($rows) => $rows->isEmpty());
    }
}
