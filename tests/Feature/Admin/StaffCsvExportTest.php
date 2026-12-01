<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StaffCsvExportTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_admin_login(): void
    {
        $response = $this->post('/export', ['user_id' => 1, 'year_month' => '2026-12']);

        $response->assertRedirect('/admin/login');
    }

    public function test_general_user_logged_in_via_web_guard_is_redirected_to_admin_login(): void
    {
        $user = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($user)->post('/export', ['user_id' => $user->id, 'year_month' => '2026-12']);

        $response->assertRedirect('/admin/login');
    }

    public function test_unknown_user_id_is_not_found(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $response = $this->actingAs($admin, 'admin')->post('/export', ['user_id' => 999999, 'year_month' => '2026-12']);

        $response->assertNotFound();
    }

    public function test_invalid_year_month_falls_back_to_the_current_month_instead_of_erroring(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->post('/export', [
            'user_id' => $staff->id,
            'year_month' => 'not-a-date',
        ]);

        $response->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('content-type'));

        $today = Carbon::today();
        $this->assertStringContainsString(
            "attendance_{$staff->id}_{$today->format('Y-m')}.csv",
            $response->headers->get('content-disposition')
        );
    }

    public function test_missing_year_month_falls_back_to_the_current_month(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->post('/export', ['user_id' => $staff->id]);

        $response->assertOk();
    }

    public function test_csv_has_one_row_per_day_of_the_target_month(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->post('/export', [
            'user_id' => $staff->id,
            'year_month' => '2026-02',
        ]);

        $response->assertOk();
        $csv = $response->streamedContent();
        $rows = array_values(array_filter(explode("\n", $csv)));

        // 1 header row + 28 days in February 2026 (not a leap year).
        $this->assertCount(29, $rows);
    }

    public function test_csv_content_matches_the_screens_formatted_values(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $record = $staff->attendanceRecords()->create([
            'date' => '2026-05-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $record->attendanceBreaks()->create([
            'break_in' => '12:00:00',
            'break_out' => '13:00:00',
        ]);

        $response = $this->actingAs($admin, 'admin')->post('/export', [
            'user_id' => $staff->id,
            'year_month' => '2026-05',
        ]);

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('5/10(日),09:00,18:00,1:00,8:00', $csv);
    }

    public function test_days_without_a_record_are_blank_in_the_csv(): void
    {
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL]);

        $response = $this->actingAs($admin, 'admin')->post('/export', [
            'user_id' => $staff->id,
            'year_month' => '2026-05',
        ]);

        $response->assertOk();
        $csv = $response->streamedContent();
        $this->assertStringContainsString('5/1(金),,,,', $csv);
    }
}
