<?php

namespace Tests\Feature;

use App\Models\AttendanceBreak;
use App\Models\AttendanceRecord;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/attendance');

        $response->assertRedirect('/login');
    }

    public function test_current_date_and_time_are_displayed_on_the_registration_screen(): void
    {
        $frozenNow = Carbon::create(2027, 3, 10, 14, 5, 0);
        Carbon::setTestNow($frozenNow);

        $user = User::factory()->create();
        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee($frozenNow->translatedFormat('Y年n月j日(D)'), false);
        $response->assertSee($frozenNow->format('H:i'), false);
        $response->assertViewHas('formattedDate', fn (string $value) => (bool) preg_match('/^\d{4}年\d{1,2}月\d{1,2}日\([月火水木金土日]\)$/u', $value));
        $response->assertViewHas('formattedTime', fn (string $value) => (bool) preg_match('/^\d{2}:\d{2}$/', $value));

        Carbon::setTestNow();
    }

    public function test_status_is_off_duty_when_no_record_exists_today(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertOk();
        $response->assertSee('勤務外');
        $response->assertSee('出勤');
        $response->assertDontSee('休憩入');
        $response->assertDontSee('休憩戻');
        $response->assertDontSee('お疲れ様でした。');
    }

    public function test_status_is_working_after_clock_in(): void
    {
        $user = User::factory()->create();
        $this->createTodayRecord($user, ['clock_in' => '09:00:00']);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee('出勤中');
        $response->assertSee('退勤');
        $response->assertSee('休憩入');
        $response->assertDontSee('休憩戻');
    }

    public function test_status_is_on_break_while_break_is_open(): void
    {
        $user = User::factory()->create();
        $record = $this->createTodayRecord($user, ['clock_in' => '09:00:00']);
        $record->attendanceBreaks()->create(['break_in' => '12:00:00']);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee('休憩中');
        $response->assertSee('休憩戻');
        $response->assertDontSee('休憩入');
        $response->assertDontSee('退勤');
    }

    public function test_status_is_finished_after_clock_out(): void
    {
        $user = User::factory()->create();
        $this->createTodayRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee('退勤済');
        $response->assertSee('お疲れ様でした。');
    }

    public function test_clock_in_creates_attendance_record(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post('/attendance', ['action' => 'clock_in']);

        $response->assertRedirect('/attendance');
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => Carbon::today()->toDateString(),
        ]);
    }

    public function test_clock_in_is_ignored_when_already_working(): void
    {
        $user = User::factory()->create();
        $this->createTodayRecord($user, ['clock_in' => '09:00:00']);

        $this->actingAs($user)->post('/attendance', ['action' => 'clock_in']);

        $this->assertDatabaseCount('attendance_records', 1);
    }

    public function test_break_in_creates_an_open_break(): void
    {
        $user = User::factory()->create();
        $record = $this->createTodayRecord($user, ['clock_in' => '09:00:00']);

        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);

        $this->assertDatabaseCount('attendance_breaks', 1);
        $this->assertDatabaseHas('attendance_breaks', [
            'attendance_record_id' => $record->id,
            'break_out' => null,
        ]);
    }

    public function test_break_in_is_ignored_when_not_working(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);

        $this->assertDatabaseCount('attendance_breaks', 0);
    }

    public function test_break_can_be_taken_multiple_times_a_day(): void
    {
        $user = User::factory()->create();
        $this->createTodayRecord($user, ['clock_in' => '09:00:00']);

        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);
        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);
        $this->actingAs($user)->post('/attendance', ['action' => 'break_in']);
        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);

        $this->assertDatabaseCount('attendance_breaks', 2);
        $this->assertSame(0, AttendanceBreak::whereNull('break_out')->count());
    }

    public function test_break_out_closes_the_open_break(): void
    {
        $user = User::factory()->create();
        $record = $this->createTodayRecord($user, ['clock_in' => '09:00:00']);
        $break = $record->attendanceBreaks()->create(['break_in' => '12:00:00']);

        $this->actingAs($user)->post('/attendance', ['action' => 'break_out']);

        $this->assertNotNull($break->fresh()->break_out);
    }

    public function test_clock_out_sets_clock_out_time(): void
    {
        $user = User::factory()->create();
        $record = $this->createTodayRecord($user, ['clock_in' => '09:00:00']);

        $this->actingAs($user)->post('/attendance', ['action' => 'clock_out']);

        $this->assertNotNull($record->fresh()->clock_out);
    }

    public function test_clock_out_is_ignored_when_already_finished(): void
    {
        $user = User::factory()->create();
        $record = $this->createTodayRecord($user, ['clock_in' => '09:00:00', 'clock_out' => '18:00:00']);

        $this->actingAs($user)->post('/attendance', ['action' => 'clock_out']);

        $this->assertSame('18:00:00', $record->fresh()->clock_out);
    }

    public function test_previous_days_record_does_not_affect_todays_status(): void
    {
        $user = User::factory()->create();
        $user->attendanceRecords()->create([
            'date' => Carbon::yesterday()->toDateString(),
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAs($user)->get('/attendance');

        $response->assertSee('勤務外');
    }

    private function createTodayRecord(User $user, array $attributes = []): AttendanceRecord
    {
        return $user->attendanceRecords()->create(array_merge([
            'date' => Carbon::today()->toDateString(),
        ], $attributes));
    }
}
