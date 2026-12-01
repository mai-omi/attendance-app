<?php

namespace Tests\Feature\Admin;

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

    public function test_applications_from_every_user_are_shown(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $userA = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $userB = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $applicationA = $this->makeApplication($userA, ['status' => Application::STATUS_PENDING]);
        $applicationB = $this->makeApplication($userB, ['status' => Application::STATUS_APPROVED]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewHas('applications', function ($applications) use ($applicationA, $applicationB) {
            return $applications->firstWhere('id', $applicationA->id) !== null
                && $applications->firstWhere('id', $applicationB->id) !== null;
        });
    }

    public function test_pending_application_has_approval_status_pending(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makeApplication($user, ['status' => Application::STATUS_PENDING]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertViewHas('applications', function ($applications) use ($application) {
            $found = $applications->firstWhere('id', $application->id);

            return $found && $found->approval_status === '承認待ち';
        });
    }

    public function test_approved_application_has_approval_status_approved(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makeApplication($user, [
            'status' => Application::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertViewHas('applications', function ($applications) use ($application) {
            $found = $applications->firstWhere('id', $application->id);

            return $found && $found->approval_status === '承認済み';
        });
    }

    public function test_fields_match_the_underlying_data(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['role' => User::ROLE_GENERAL, 'name' => '山田太郎']);
        $application = $this->makeApplication($user, [
            'status' => Application::STATUS_PENDING,
            'requested_comment' => '電車遅延のため',
        ], ['date' => '2026-11-15']);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertViewHas('applications', function ($applications) use ($application) {
            $found = $applications->firstWhere('id', $application->id);

            return $found
                && $found->user->name === '山田太郎'
                && $found->attendanceRecord->date->toDateString() === '2026-11-15'
                && $found->comment === '電車遅延のため'
                && $found->application_date->equalTo($found->created_at);
        });
    }

    public function test_detail_link_points_to_the_approve_route(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makeApplication($user, ['status' => Application::STATUS_PENDING]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertSee('/stamp_correction_request/approve/'.$application->id, false);
    }

    public function test_detail_link_navigates_to_the_approval_screen(): void
    {
        // Implemented in Issue #11; see Admin\StampCorrectionRequestApproveTest
        // for full coverage of that screen's own behavior.
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makeApplication($user, ['status' => Application::STATUS_PENDING]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/'.$application->id);

        $response->assertOk();
        $response->assertViewIs('admin.admin-application-detail');
    }

    public function test_empty_application_list_renders_without_error(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewHas('applications', fn ($applications) => $applications->isEmpty());
    }

    /**
     * @param  array<string, mixed>  $applicationAttributes
     * @param  array<string, mixed>  $recordAttributes
     */
    private function makeApplication(User $user, array $applicationAttributes = [], array $recordAttributes = []): Application
    {
        $record = $user->attendanceRecords()->create(array_merge([
            'date' => '2026-11-10',
            'clock_in' => '09:00:00',
        ], $recordAttributes));

        return $record->applications()->create(array_merge([
            'user_id' => $user->id,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '18:00:00',
        ], $applicationAttributes));
    }
}
