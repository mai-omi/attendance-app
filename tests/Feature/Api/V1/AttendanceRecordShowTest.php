<?php

namespace Tests\Feature\Api\V1;

use App\Models\Application;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceRecordShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_accessible_without_authentication_and_includes_user_breaks_and_applications(): void
    {
        $user = User::factory()->create(['name' => '山田太郎']);
        $record = $user->attendanceRecords()->create([
            'date' => '2026-05-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
        $record->applications()->create([
            'user_id' => $user->id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '09:00:00',
            'requested_clock_out' => '19:00:00',
        ]);

        $response = $this->getJson("/api/v1/attendance-records/{$record->id}");

        $response->assertOk();
        $response->assertJsonPath('data.id', $record->id);
        $response->assertJsonPath('data.user.id', $user->id);
        $response->assertJsonPath('data.user.name', '山田太郎');
        $response->assertJsonPath('data.clock_in', '09:00:00');
        $response->assertJsonPath('data.clock_out', '18:00:00');
        $response->assertJsonPath('data.total_time', '08:00');
        $response->assertJsonPath('data.total_break_time', '01:00');
        $response->assertJsonCount(1, 'data.breaks');
        $response->assertJsonPath('data.breaks.0.break_in', '12:00:00');
        $response->assertJsonCount(1, 'data.applications');
        $response->assertJsonPath('data.applications.0.requested_clock_out', '19:00:00');
    }

    public function test_breaks_and_applications_are_empty_arrays_when_there_are_none(): void
    {
        $user = User::factory()->create();
        $record = $user->attendanceRecords()->create([
            'date' => '2026-05-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->getJson("/api/v1/attendance-records/{$record->id}");

        $response->assertOk();
        $response->assertJsonPath('data.breaks', []);
        $response->assertJsonPath('data.applications', []);
    }

    public function test_unknown_id_returns_a_json_404(): void
    {
        $response = $this->getJson('/api/v1/attendance-records/999999');

        $response->assertStatus(404);
        $response->assertExactJson(['error' => '勤怠情報が見つかりませんでした。']);
    }
}
