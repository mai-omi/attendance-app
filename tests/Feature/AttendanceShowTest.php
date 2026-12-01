<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AttendanceShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);

        $response = $this->get("/attendance/{$record->id}");

        $response->assertRedirect('/login');
    }

    public function test_redirects_the_owning_general_user_to_the_detail_screen(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);

        $response = $this->actingAs($user)->get("/attendance/{$record->id}");

        $response->assertRedirect("/attendance/detail/{$record->id}");
    }

    public function test_admin_only_authenticated_on_the_admin_guard_sees_the_admin_detail_view(): void
    {
        // A real admin session only logs into the 'admin' guard (see
        // Admin\AuthenticatedSessionController@store), never 'web'. The route's
        // 'prefer-admin-guard' middleware makes Auth::check()/$request->user() (both
        // guard-less, defaulting to 'web') resolve to the admin in that case, so the
        // request reaches the controller's admin branch (Issue #7) — rather than
        // being redirected to /login by 'auth' for appearing unauthenticated on
        // 'web'. actingAs($admin) alone would not reproduce a real admin session (it
        // logs into the default guard directly), so the admin guard is used
        // explicitly. See Admin\AttendanceDetailTest for full coverage of this
        // branch's behavior.
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);
        Auth::guard('admin')->login($admin);

        $response = $this->get("/attendance/{$record->id}");

        $response->assertOk();
        $response->assertViewIs('admin.admin-detail');
    }

    public function test_another_users_record_is_not_accessible(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $record = $other->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);

        $response = $this->actingAs($user)->get("/attendance/{$record->id}");

        $response->assertNotFound();
    }

    public function test_unknown_attendance_id_is_not_found(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/attendance/999999');

        $response->assertNotFound();
    }
}
