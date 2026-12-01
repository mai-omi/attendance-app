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
        // Admin\StampCorrectionRequestController doesn't exist yet (Issue #10), so an
        // admin is still forbidden here — but it must be forbidden *as a recognized
        // admin*, not because the 'auth' middleware failed to see them as logged in
        // at all (which would redirect to /login instead of forbidding).
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        Auth::guard('admin')->login($admin);

        $response = $this->get('/stamp_correction_request/list');

        $response->assertForbidden();
    }
}
