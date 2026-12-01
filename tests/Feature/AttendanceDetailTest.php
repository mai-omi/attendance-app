<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $record = $this->makeRecord(User::factory()->create());

        $response = $this->get("/attendance/detail/{$record->id}");

        $response->assertRedirect('/login');
    }

    public function test_admin_role_is_forbidden(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $record = $this->makeRecord(User::factory()->create());

        $response = $this->actingAs($admin)->get("/attendance/detail/{$record->id}");

        $response->assertForbidden();
    }

    public function test_shows_own_attendance_details(): void
    {
        $user = User::factory()->create(['name' => '山田太郎']);
        $record = $this->makeRecord($user, [
            'date' => '2026-11-15',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
        ]);
        $record->attendanceBreaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAs($user)->get("/attendance/detail/{$record->id}");

        $response->assertOk();
        $response->assertSee('山田太郎');
        $response->assertSee('2026年', false);
        $response->assertSee('11月15日', false);
        $response->assertSee('value="09:00"', false);
        $response->assertSee('value="18:00"', false);
        $response->assertSee('電車遅延のため');
    }

    public function test_cannot_view_another_users_record(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = $this->makeRecord($owner);

        $response = $this->actingAs($other)->get("/attendance/detail/{$record->id}");

        $response->assertNotFound();
    }

    public function test_shows_break_rows_plus_one_blank_row(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user);
        $record->attendanceBreaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $record->attendanceBreaks()->create(['break_in' => '15:00:00', 'break_out' => '15:15:00']);

        $response = $this->actingAs($user)->get("/attendance/detail/{$record->id}");

        $response->assertSee('name="new_break_in[0]"', false);
        $response->assertSee('name="new_break_in[1]"', false);
        $response->assertSee('name="new_break_in[2]"', false);
        $response->assertDontSee('name="new_break_in[3]"', false);
    }

    public function test_clock_in_after_clock_out_is_rejected(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '19:00',
            'new_clock_out' => '18:00',
            'new_break_in' => [''],
            'new_break_out' => [''],
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_break_in_before_clock_in_is_rejected(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['08:00'],
            'new_break_out' => ['08:30'],
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_break_in.0' => '休憩時間が不適切な値です']);
    }

    public function test_break_in_after_clock_out_is_rejected(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['19:00'],
            'new_break_out' => ['19:30'],
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_break_in.0' => '休憩時間が不適切な値です']);
    }

    public function test_break_out_after_clock_out_is_rejected(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['17:00'],
            'new_break_out' => ['19:00'],
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です']);
    }

    public function test_clock_in_is_required(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '',
            'new_clock_out' => '18:00',
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_clock_in' => '出勤時間を入力してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_clock_out_is_required(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '',
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_clock_out' => '退勤時間を入力してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_break_out_without_break_in_is_rejected(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => [''],
            'new_break_out' => ['13:00'],
            'comment' => '遅延',
        ]);

        $response->assertInvalid(['new_break_in.0' => '休憩開始時間を入力してください']);
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_comment_is_required(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => [''],
            'new_break_out' => [''],
            'comment' => '',
        ]);

        $response->assertInvalid(['comment' => '備考を記入してください']);
    }

    public function test_successful_submission_creates_pending_application_with_breaks(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:05',
            'new_clock_out' => '18:05',
            'new_break_in' => ['12:00', ''],
            'new_break_out' => ['13:00', ''],
            'comment' => '電車遅延のため',
        ]);

        $response->assertRedirect("/attendance/detail/{$record->id}");
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseHas('applications', [
            'attendance_record_id' => $record->id,
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:05',
            'requested_clock_out' => '18:05',
            'requested_comment' => '電車遅延のため',
        ]);
        $this->assertDatabaseCount('application_breaks', 1);

        $record->refresh();
        $this->assertSame('09:00:00', $record->clock_in);
        $this->assertSame('18:00:00', $record->clock_out);
    }

    public function test_viewing_after_submission_shows_pending_readonly(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $this->actingAs($user)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:05',
            'new_clock_out' => '18:05',
            'new_break_in' => [''],
            'new_break_out' => [''],
            'comment' => '電車遅延のため',
        ]);

        $response = $this->actingAs($user)->get("/attendance/detail/{$record->id}");

        $response->assertSee('承認待ちのため修正できません');
        $response->assertDontSee('type="submit"', false);
    }

    public function test_cannot_submit_twice_while_pending(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $payload = [
            'new_clock_in' => '09:05',
            'new_clock_out' => '18:05',
            'new_break_in' => [''],
            'new_break_out' => [''],
            'comment' => '電車遅延のため',
        ];

        $this->actingAs($user)->post("/attendance/{$record->id}", $payload);
        $this->actingAs($user)->post("/attendance/{$record->id}", $payload);

        $this->assertDatabaseCount('applications', 1);
    }

    private function makeRecord(User $user, array $attributes = []): AttendanceRecord
    {
        return $user->attendanceRecords()->create(array_merge([
            'date' => Carbon::today()->toDateString(),
            'clock_in' => '09:00:00',
        ], $attributes));
    }
}
