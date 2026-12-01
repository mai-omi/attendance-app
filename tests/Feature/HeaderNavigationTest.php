<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class HeaderNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_guard_only_session_sees_the_admin_navigation_and_logout_button(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Auth::guard('admin')->login($admin);

        $response = $this->get('/admin/attendance/list');

        $response->assertOk();
        $response->assertSee('ログアウト');
        $response->assertSee('勤怠一覧');
        $response->assertSee('スタッフ一覧');
        $response->assertSee('申請一覧');
    }

    public function test_general_user_session_sees_the_general_navigation_and_logout_button(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('ログアウト');
        $response->assertSee('勤怠一覧');
        $response->assertSee('申請');
        $response->assertDontSee('スタッフ一覧');
    }

    public function test_admin_guard_only_session_is_recognized_as_admin_on_the_shared_stamp_correction_request_path(): void
    {
        // A real admin session only logs into the 'admin' guard, never 'web' (see
        // Admin\AuthenticatedSessionController@store). The 'prefer-admin-guard'
        // middleware makes the guard-less $request->user() resolve to the admin in
        // that case, so the shared route (Issue #10) renders the admin view rather
        // than redirecting to /login for appearing unauthenticated on 'web'.
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Auth::guard('admin')->login($admin);

        $response = $this->get('/stamp_correction_request/list');

        $response->assertOk();
        $response->assertViewIs('admin.admin-application-list');
    }
}
