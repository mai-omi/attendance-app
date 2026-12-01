<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StampCorrectionRequestApproveTest extends TestCase
{
    use RefreshDatabase;

    public function test_applications_requested_clock_in_column_is_not_null(): void
    {
        $record = $this->makePendingApplication(User::factory()->create())->attendanceRecord;

        $this->expectException(QueryException::class);

        DB::table('applications')->insert([
            'attendance_record_id' => $record->id,
            'user_id' => $record->user_id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => null,
            'requested_clock_out' => '18:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_applications_requested_clock_out_column_is_not_null(): void
    {
        $record = $this->makePendingApplication(User::factory()->create())->attendanceRecord;

        $this->expectException(QueryException::class);

        DB::table('applications')->insert([
            'attendance_record_id' => $record->id,
            'user_id' => $record->user_id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_application_breaks_break_in_column_is_not_null(): void
    {
        $application = $this->makePendingApplication(User::factory()->create());

        $this->expectException(QueryException::class);

        DB::table('application_breaks')->insert([
            'application_id' => $application->id,
            'break_in' => null,
            'break_out' => '13:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $application = $this->makePendingApplication(User::factory()->create());

        $response = $this->get("/stamp_correction_request/approve/{$application->id}");

        $response->assertRedirect('/login');
    }

    public function test_general_user_is_forbidden(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makePendingApplication($user);

        $response = $this->actingAs($user)->get("/stamp_correction_request/approve/{$application->id}");

        $response->assertForbidden();
    }

    public function test_unknown_application_id_is_not_found(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin)->get('/stamp_correction_request/approve/999999');

        $response->assertNotFound();
    }

    public function test_shows_the_requested_values_not_the_original_attendance_record(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL, 'name' => '山田太郎']);
        $record = $staff->attendanceRecords()->create([
            'date' => '2026-11-20',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '元のコメント',
        ]);
        $application = $record->applications()->create([
            'user_id' => $staff->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '修正後のコメント',
        ]);
        $application->proposalBreaks()->create(['break_in' => '12:30:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($admin)->get("/stamp_correction_request/approve/{$application->id}");

        $response->assertOk();
        $response->assertViewIs('admin.admin-application-detail');
        $response->assertViewHas('user', fn (User $user) => $user->id === $staff->id);
        $response->assertViewHas('application', function (Application $app) {
            return $app->new_date->toDateString() === '2026-11-20'
                && $app->new_clock_in === '10:00'
                && $app->new_clock_out === '19:00'
                && $app->comment === '修正後のコメント'
                && $app->proposalBreaks->count() === 1
                && $app->approval_status === '承認待ち';
        });
    }

    public function test_approve_updates_the_attendance_record_and_replaces_breaks(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => '2026-11-20',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '元のコメント',
        ]);
        $record->attendanceBreaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $application = $record->applications()->create([
            'user_id' => $staff->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '修正後のコメント',
        ]);
        $application->proposalBreaks()->create(['break_in' => '12:30:00', 'break_out' => '13:30:00']);

        $response = $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");

        $response->assertRedirect("/stamp_correction_request/approve/{$application->id}");
        $record->refresh();
        $this->assertSame('10:00:00', $record->clock_in);
        $this->assertSame('19:00:00', $record->clock_out);
        $this->assertSame('修正後のコメント', $record->comment);
        $this->assertCount(1, $record->attendanceBreaks);
        $this->assertSame('12:30:00', $record->attendanceBreaks->first()->break_in);
        $this->assertSame('13:30:00', $record->attendanceBreaks->first()->break_out);

        $application->refresh();
        $this->assertSame(Application::STATUS_APPROVED, $application->status);
        $this->assertNotNull($application->approved_at);
    }

    public function test_approve_shows_approved_on_the_same_screen_afterwards(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $application = $this->makePendingApplication(User::factory()->create());

        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");
        $response = $this->actingAs($admin)->get("/stamp_correction_request/approve/{$application->id}");

        $response->assertViewHas('application', fn (Application $app) => $app->approval_status === '承認済み');
    }

    public function test_approving_an_already_approved_application_does_not_change_it_again(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => '2026-11-20',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $application = $record->applications()->create([
            'user_id' => $staff->id,
            'status' => Application::STATUS_APPROVED,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '修正後のコメント',
            'approved_at' => '2026-01-01 00:00:00',
        ]);

        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");

        $record->refresh();
        $application->refresh();
        $this->assertSame('09:00:00', $record->clock_in);
        $this->assertSame('18:00:00', $record->clock_out);
        $this->assertSame('2026-01-01 00:00:00', $application->approved_at->format('Y-m-d H:i:s'));
    }

    public function test_approve_locks_the_application_row_before_checking_its_status(): void
    {
        // The pending/approved check has to happen against a row-locked read
        // inside the same transaction that applies the change, not a read taken
        // before the transaction starts — otherwise two concurrent approvals
        // can both see "pending" and both re-apply the update.
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $application = $this->makePendingApplication(User::factory()->create());

        DB::enableQueryLog();
        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");
        $log = DB::getQueryLog();
        DB::flushQueryLog();

        $lockedApplicationRead = collect($log)->contains(
            fn (array $entry) => str_contains($entry['query'], 'select * from `applications`')
                && str_contains(strtolower($entry['query']), 'for update')
        );
        $this->assertTrue($lockedApplicationRead, 'approve() should read the application with lockForUpdate()');
    }

    public function test_approve_ignores_the_posted_body(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => '2026-11-20',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $application = $record->applications()->create([
            'user_id' => $staff->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '修正後のコメント',
        ]);

        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}", [
            'comment' => '改ざんされたコメント',
            'new_break_in' => ['23:00'],
            'new_break_out' => ['23:30'],
        ]);

        $record->refresh();
        $this->assertSame('修正後のコメント', $record->comment);
        $this->assertCount(0, $record->attendanceBreaks);
    }

    public function test_approval_unlocks_the_general_users_own_detail_screen_with_the_new_values(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => '2026-11-20',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $application = $record->applications()->create([
            'user_id' => $staff->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '修正後のコメント',
        ]);

        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");

        $response = $this->actingAs($staff)->get("/attendance/detail/{$record->id}");
        $response->assertViewHas('data', fn (array $data) => $data['clock_in'] === '10:00'
            && $data['clock_out'] === '19:00'
            && $data['application'] === null);
    }

    public function test_approval_is_reflected_on_the_general_users_own_application_list(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makePendingApplication($staff);

        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");

        $response = $this->actingAs($staff)->get('/stamp_correction_request/list');
        $response->assertViewHas('formattedApplications', function ($rows) use ($application) {
            $row = $rows->firstWhere('id', $application->id);

            return $row && $row['approval_status'] === '承認済み';
        });
    }

    public function test_approval_is_reflected_on_the_admin_application_list(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $application = $this->makePendingApplication($staff);

        $this->actingAs($admin)->post("/stamp_correction_request/approve/{$application->id}");

        $response = $this->actingAs($admin)->get('/stamp_correction_request/list');
        $response->assertViewHas('applications', function ($applications) use ($application) {
            $found = $applications->firstWhere('id', $application->id);

            return $found && $found->approval_status === '承認済み';
        });
    }

    private function makePendingApplication(User $user): Application
    {
        $record = $user->attendanceRecords()->create([
            'date' => '2026-11-20',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        return $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '修正申請',
        ]);
    }
}
