<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_admin_role_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);

        $response = $this->actingAs($admin)->get("/attendance/{$record->id}");

        $response->assertForbidden();
    }

    public function test_another_users_record_is_not_accessible(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $record = $other->attendanceRecords()->create(['date' => '2026-11-10', 'clock_in' => '09:00:00']);

        $response = $this->actingAs($user)->get("/attendance/{$record->id}");

        $response->assertNotFound();
    }
}
