<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AttendanceRecordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_request_returns_401(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);

        $response = $this->putJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
        ]);

        $response->assertStatus(401);
        $response->assertExactJson(['message' => 'Unauthenticated.']);
    }

    public function test_owner_can_update_their_own_record(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->putJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-01',
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'clock_in' => '10:00:00',
            'clock_out' => '19:00:00',
        ]);
    }

    public function test_updating_without_changing_the_date_does_not_trigger_a_unique_violation(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->putJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-01',
            'clock_in' => '10:00:00',
        ]);

        $response->assertOk();
    }

    public function test_another_users_record_cannot_be_updated(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $record = $owner->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($other, ['*']);

        $response = $this->putJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-01',
            'clock_in' => '10:00:00',
        ]);

        $response->assertStatus(403);
        $response->assertExactJson(['error' => 'この操作を実行する権限がありません。']);
        $this->assertDatabaseHas('attendance_records', ['id' => $record->id, 'clock_in' => '09:00:00']);
    }

    public function test_unknown_id_returns_404(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user, ['*']);

        $response = $this->putJson('/api/v1/attendance-records/999999', [
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
        ]);

        $response->assertStatus(404);
        $response->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }

    public function test_admin_can_update_another_users_record(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $record = $owner->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($admin, ['*']);

        $response = $this->putJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-01',
            'clock_in' => '10:00:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $record->id, 'clock_in' => '10:00:00']);
    }

    public function test_the_unique_date_check_is_scoped_to_the_records_owner_not_the_admin(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        // The admin happens to have their own record on the target date — this
        // must not block the owner's record from being moved to that date.
        $admin->attendanceRecords()->create(['date' => '2026-05-02', 'clock_in' => '09:00:00']);
        $record = $owner->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($admin, ['*']);

        $response = $this->putJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-02',
            'clock_in' => '09:00:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $record->id, 'date' => '2026-05-02']);
    }

    public function test_patch_is_also_accepted(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->patchJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '2026-05-01',
            'clock_in' => '11:00:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', ['id' => $record->id, 'clock_in' => '11:00:00']);
    }

    public function test_partial_update_with_only_clock_out_keeps_the_existing_date_and_clock_in(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create([
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => null,
        ]);
        Sanctum::actingAs($user, ['*']);

        $response = $this->patchJson("/api/v1/attendance-records/{$record->id}", [
            'clock_out' => '18:00:00',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
    }

    public function test_partial_update_with_only_comment_keeps_the_existing_times(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create([
            'date' => '2026-05-01',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        Sanctum::actingAs($user, ['*']);

        $response = $this->patchJson("/api/v1/attendance-records/{$record->id}", [
            'comment' => '電車遅延のため',
        ]);

        $response->assertOk();
        $this->assertDatabaseHas('attendance_records', [
            'id' => $record->id,
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
        ]);
    }

    public function test_omitted_date_and_clock_in_do_not_cause_a_422(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->patchJson("/api/v1/attendance-records/{$record->id}", [
            'comment' => 'メモのみ更新',
        ]);

        $response->assertOk();
    }

    public function test_sent_but_empty_date_still_triggers_the_required_message(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create(['date' => '2026-05-01', 'clock_in' => '09:00:00']);
        Sanctum::actingAs($user, ['*']);

        $response = $this->patchJson("/api/v1/attendance-records/{$record->id}", [
            'date' => '',
        ]);

        $response->assertStatus(422);
        $response->assertJsonPath('errors.date.0', '勤怠日は必須です。');
    }
}
