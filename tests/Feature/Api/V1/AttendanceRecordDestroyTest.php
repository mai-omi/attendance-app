<?php

namespace Tests\Feature\Api\V1;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceRecordDestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);

        $response = $this->deleteJson("/api/v1/attendance-records/{$record->id}");

        $response->assertStatus(401);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_owner_can_delete_their_own_record(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->deleteJson("/api/v1/attendance-records/{$record->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }

    public function test_deleting_a_record_cascades_to_its_breaks_and_applications(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00', 'clock_out' => '18:00:00']);
        $break = $record->attendanceBreaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $application = $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '19:00:00',
        ]);
        $applicationBreak = $application->proposalBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
        Sanctum::actingAs($user, ['*']);

        $response = $this->deleteJson("/api/v1/attendance-records/{$record->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('attendance_breaks', ['id' => $break->id]);
        $this->assertDatabaseMissing('applications', ['id' => $application->id]);
        $this->assertDatabaseMissing('application_breaks', ['id' => $applicationBreak->id]);
    }

    public function test_another_users_record_cannot_be_deleted(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = $owner->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($other, ['*']);

        $response = $this->deleteJson("/api/v1/attendance-records/{$record->id}");

        $response->assertStatus(403);
        $response->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
        $this->assertDatabaseHas('attendance_records', ['id' => $record->id]);
    }

    public function test_unknown_id_returns_404(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->deleteJson('/api/v1/attendance-records/999999');

        $response->assertStatus(404);
        $response->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    public function test_admin_can_delete_another_users_record(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $record = $owner->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($admin, ['*']);

        $response = $this->deleteJson("/api/v1/attendance-records/{$record->id}");

        $response->assertNoContent();
        $this->assertDatabaseMissing('attendance_records', ['id' => $record->id]);
    }
}
