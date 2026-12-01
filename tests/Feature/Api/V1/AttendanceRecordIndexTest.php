<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceRecordIndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_is_accessible_without_authentication(): void
    {
        $user = User::factory()->create();
        $this->createRecord($user, '2026-05-10', '09:00:00', '18:00:00');

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $response->assertJsonStructure([
            'data',
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
    }

    public function test_it_filters_by_user_id(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $this->createRecord($user, '2026-05-10', '09:00:00', '18:00:00');
        $this->createRecord($other, '2026-05-10', '09:00:00', '18:00:00');

        $response = $this->getJson("/api/v1/attendance-records?user_id={$user->id}");

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.user.id', $user->id);
    }

    public function test_it_filters_by_date(): void
    {
        $user = User::factory()->create();
        $this->createRecord($user, '2026-05-10', '09:00:00', '18:00:00');
        $this->createRecord($user, '2026-05-11', '09:00:00', '18:00:00');

        $response = $this->getJson('/api/v1/attendance-records?date=2026-05-10');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.date', '2026-05-10');
    }

    public function test_it_filters_by_month(): void
    {
        $user = User::factory()->create();
        $this->createRecord($user, '2026-05-10', '09:00:00', '18:00:00');
        $this->createRecord($user, '2026-06-10', '09:00:00', '18:00:00');

        $response = $this->getJson('/api/v1/attendance-records?month=2026-05');

        $response->assertOk();
        $response->assertJsonCount(1, 'data');
        $response->assertJsonPath('data.0.date', '2026-05-10');
    }

    public function test_default_per_page_is_twenty(): void
    {
        $user = User::factory()->create();
        for ($day = 1; $day <= 25; $day++) {
            $this->createRecord($user, sprintf('2026-05-%02d', $day), '09:00:00', '18:00:00');
        }

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $response->assertJsonCount(20, 'data');
        $response->assertJsonPath('meta.per_page', 20);
        $response->assertJsonPath('meta.total', 25);
    }

    public function test_per_page_over_one_hundred_is_rejected(): void
    {
        $response = $this->getJson('/api/v1/attendance-records?per_page=101');

        $response->assertStatus(422);
    }

    public function test_index_items_do_not_include_breaks_or_applications(): void
    {
        $user = User::factory()->create();
        $this->createRecord($user, '2026-05-10', '09:00:00', '18:00:00');

        $response = $this->getJson('/api/v1/attendance-records');

        $response->assertOk();
        $response->assertJsonMissingPath('data.0.breaks');
        $response->assertJsonMissingPath('data.0.applications');
    }

    public function test_index_does_not_trigger_n_plus_one_queries(): void
    {
        $user = User::factory()->create();
        for ($day = 1; $day <= 5; $day++) {
            $this->createRecord($user, sprintf('2026-05-%02d', $day), '09:00:00', '18:00:00');
        }

        DB::enableQueryLog();
        $this->getJson('/api/v1/attendance-records?per_page=100')->assertOk();
        $queryCountForFive = count(DB::getQueryLog());
        DB::flushQueryLog();

        for ($day = 6; $day <= 15; $day++) {
            $this->createRecord($user, sprintf('2026-05-%02d', $day), '09:00:00', '18:00:00');
        }
        DB::flushQueryLog();

        $this->getJson('/api/v1/attendance-records?per_page=100')->assertOk();
        $queryCountForFifteen = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertSame($queryCountForFive, $queryCountForFifteen);
    }

    private function createRecord(User $user, string $date, string $clockIn, string $clockOut): void
    {
        $record = $user->attendanceRecords()->create([
            'date' => $date,
            'clock_in' => $clockIn,
            'clock_out' => $clockOut,
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);
    }
}
