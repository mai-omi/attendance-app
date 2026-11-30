<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class ApplicationShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
        ]);

        $response = $this->get("/application/{$application->id}");

        $response->assertRedirect('/login');
    }

    public function test_admin_only_authenticated_on_the_admin_guard_is_redirected_to_general_login(): void
    {
        // See the equivalent test in AttendanceShowTest: this route sits behind the
        // plain 'auth' (web-guard) middleware, so a real admin session (which only
        // logs into the 'admin' guard) never reaches the controller — it is
        // redirected to /login first. actingAs($admin, 'admin') would not reproduce
        // this, since it quietly reassigns the default guard for the test.
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
        ]);
        Auth::guard('admin')->login($admin);

        $response = $this->get("/application/{$application->id}");

        $response->assertRedirect('/login');
    }

    public function test_redirects_to_the_attendance_detail_screen_for_the_linked_record(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
        ]);

        $response = $this->actingAs($user)->get("/application/{$application->id}");

        $response->assertRedirect("/attendance/detail/{$record->id}");
    }

    public function test_redirects_regardless_of_approval_status(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_APPROVED,
            'approved_at' => now(),
        ]);

        $response = $this->actingAs($user)->get("/application/{$application->id}");

        $response->assertRedirect("/attendance/detail/{$record->id}");
    }

    public function test_another_users_application_is_not_accessible(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $record = $other->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        $application = $record->applications()->create([
            'user_id' => $other->id,
            'status' => Application::STATUS_PENDING,
        ]);

        $response = $this->actingAs($user)->get("/application/{$application->id}");

        $response->assertNotFound();
    }

    public function test_unknown_application_id_is_not_found(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/application/999999');

        $response->assertNotFound();
    }
}
