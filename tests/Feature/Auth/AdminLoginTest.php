<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_login_screen_can_be_rendered(): void
    {
        $response = $this->get('/admin/login');

        $response->assertStatus(200);
    }

    public function test_email_is_required(): void
    {
        $response = $this->post('/admin/login', [
            'email' => '',
            'password' => 'password',
        ]);

        $response->assertInvalid(['email' => 'メールアドレスを入力してください']);
    }

    public function test_password_is_required(): void
    {
        $response = $this->post('/admin/login', [
            'email' => 'admin@example.com',
            'password' => '',
        ]);

        $response->assertInvalid(['password' => 'パスワードを入力してください']);
    }

    public function test_admin_can_authenticate_using_correct_credentials(): void
    {
        $admin = User::factory()->create([
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticatedAs($admin, 'admin');
        $response->assertRedirect('/admin/attendance/list');
    }

    public function test_general_user_cannot_authenticate_as_admin(): void
    {
        $user = User::factory()->create([
            'password' => bcrypt('password'),
            'role' => User::ROLE_GENERAL,
        ]);

        $response = $this->post('/admin/login', [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertInvalid(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest('admin');
    }

    public function test_wrong_password_shows_failure_message(): void
    {
        $admin = User::factory()->create([
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'wrong-password',
        ]);

        $response->assertInvalid(['email' => 'ログイン情報が登録されていません']);
        $this->assertGuest('admin');
    }

    public function test_repeated_failed_attempts_are_throttled(): void
    {
        $admin = User::factory()->create([
            'password' => bcrypt('password'),
            'role' => User::ROLE_ADMIN,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', [
                'email' => $admin->email,
                'password' => 'wrong-password',
            ]);
        }

        $response = $this->post('/admin/login', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest('admin');
    }

    public function test_unauthenticated_admin_logout_redirects_to_admin_login(): void
    {
        $response = $this->post('/admin/logout');

        $response->assertRedirect('/admin/login');
    }

    public function test_authenticated_admin_visiting_login_screen_is_redirected(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->get('/admin/login');

        $response->assertRedirect('/admin/attendance/list');
    }
}
