<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffListTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $response = $this->get('/admin/staff/list');

        $response->assertRedirect('/admin/login');
    }

    public function test_general_user_logged_in_via_web_guard_is_redirected_to_admin_login(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($user)->get('/admin/staff/list');

        $response->assertRedirect('/admin/login');
    }

    public function test_shows_the_name_and_email_of_every_general_user(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staffA = User::factory()->create(['role' => User::ROLE_GENERAL, 'name' => '山田太郎', 'email' => 'yamada@example.com']);
        $staffB = User::factory()->create(['role' => User::ROLE_GENERAL, 'name' => '鈴木一郎', 'email' => 'suzuki@example.com']);

        $response = $this->actingAs($admin, 'admin')->get('/admin/staff/list');

        $response->assertOk();
        $response->assertSee('山田太郎');
        $response->assertSee('yamada@example.com');
        $response->assertSee('鈴木一郎');
        $response->assertSee('suzuki@example.com');
        $response->assertViewHas('users', fn ($users) => $users->pluck('id')->sort()->values()->all()
            === collect([$staffA->id, $staffB->id])->sort()->values()->all());
    }

    public function test_admins_are_not_listed_as_staff(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $otherAdmin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/staff/list');

        $response->assertOk();
        $response->assertViewHas('users', fn ($users) => $users->firstWhere('id', $otherAdmin->id) === null);
    }

    public function test_users_are_ordered_by_id_ascending(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $first = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $second = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $third = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/staff/list');

        $response->assertViewHas('users', fn ($users) => $users->pluck('id')->values()->all()
            === [$first->id, $second->id, $third->id]);
    }

    public function test_detail_link_points_to_the_staff_attendance_list_route(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/staff/list');

        $response->assertSee('/admin/attendance/staff/'.$staff->id, false);
    }

    public function test_empty_staff_list_renders_without_error(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/staff/list');

        $response->assertOk();
        $response->assertViewHas('users', fn ($users) => $users->isEmpty());
    }
}
