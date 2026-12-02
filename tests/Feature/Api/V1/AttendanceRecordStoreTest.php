<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceRecordStoreTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
        ]);

        $response->assertStatus(401);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_valid_data_creates_a_record_for_the_authenticated_user(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);

        $response->assertCreated();
        $response->assertJsonPath('data.date', '2026-05-01');
        $response->assertJsonPath('data.user.id', $user->id);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '通常勤務',
        ]);
    }

    public function test_missing_date_returns_422(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', [
            'clock_in' => '09:00:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.date.0', '勤怠日は必須です。');
    }

    public function test_missing_clock_in_returns_422(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-05-01',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.clock_in.0', '出勤時刻は必須です。');
    }

    public function test_duplicate_date_for_the_same_user_returns_422(): void
    {
        $user = User::factory()->create();
        $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.date.0', 'この日付の勤怠は既に登録されています。');
    }

    public function test_clock_out_before_clock_in_returns_422(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->postJson('/api/v1/attendance-records', [
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '08:00:00',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.clock_out.0', '退勤時刻は出勤時刻より後の時刻を指定してください。');
    }
}
