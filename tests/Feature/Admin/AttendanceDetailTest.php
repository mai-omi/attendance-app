<?php

namespace Tests\Feature\Admin;

use App\Models\Application;
use App\Models\AttendanceRecord;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class AttendanceDetailTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $record = $this->makeRecord(User::factory()->create());

        $response = $this->get("/attendance/{$record->id}");

        $response->assertRedirect('/login');
    }

    public function test_admin_sees_the_detail_screen_with_matching_data(): void
    {
        $admin = $this->admin();
        $staff = User::factory()->create(['role' => User::ROLE_GENERAL, 'name' => '山田太郎']);
        $record = $this->makeRecord($staff, [
            'date' => '2026-11-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '電車遅延のため',
        ]);
        $record->attendanceBreaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);

        $response = $this->actingAsAdmin($admin)->get("/attendance/{$record->id}");

        $response->assertOk();
        $response->assertViewIs('admin.admin-detail');
        $response->assertViewHas('user', fn (User $user) => $user->id === $staff->id && $user->name === '山田太郎');
        $response->assertViewHas('attendanceRecord', fn (array $data) => $data['id'] === $record->id
            && $data['date'] === '11月10日(火)'
            && $data['clock_in'] === '09:00'
            && $data['clock_out'] === '18:00'
            && $data['comment'] === '電車遅延のため'
            && count($data['breaks']) === 1
            && $data['breaks'][0]['break_in'] === '12:00'
            && $data['breaks'][0]['break_out'] === '13:00');
    }

    public function test_admin_can_view_any_staffs_record_without_an_ownership_check(): void
    {
        $admin = $this->admin();
        $staffA = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $staffB = User::factory()->create(['role' => User::ROLE_GENERAL]);
        $recordA = $this->makeRecord($staffA);
        $recordB = $this->makeRecord($staffB);

        $this->actingAsAdmin($admin)->get("/attendance/{$recordA->id}")->assertOk();
        $this->actingAsAdmin($admin)->get("/attendance/{$recordB->id}")->assertOk();
    }

    public function test_general_user_is_still_redirected_to_their_own_detail_screen(): void
    {
        $user = User::factory()->create();
        $record = $this->makeRecord($user);

        $response = $this->actingAs($user)->get("/attendance/{$record->id}");

        $response->assertRedirect("/attendance/detail/{$record->id}");
    }

    public function test_admin_direct_edit_updates_the_record_without_creating_an_application(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '10:00',
            'new_clock_out' => '19:00',
            'comment' => '管理者による修正',
        ]);

        $response->assertRedirect("/attendance/{$record->id}");
        $record->refresh();
        $this->assertSame('10:00:00', $record->clock_in);
        $this->assertSame('19:00:00', $record->clock_out);
        $this->assertSame('管理者による修正', $record->comment);
        $this->assertSame(0, $record->applications()->count());
    }

    public function test_admin_direct_edit_replaces_breaks_entirely(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);
        $record->attendanceBreaks()->create(['break_in' => '12:00:00', 'break_out' => '13:00:00']);
        $record->attendanceBreaks()->create(['break_in' => '15:00:00', 'break_out' => '15:10:00']);

        $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:30'],
            'new_break_out' => ['13:00'],
            'comment' => '休憩を1件に修正',
        ])->assertRedirect("/attendance/{$record->id}");

        $record->refresh();
        $this->assertCount(1, $record->attendanceBreaks);
        $this->assertSame('12:30:00', $record->attendanceBreaks->first()->break_in);
    }

    public function test_admin_direct_edit_can_add_breaks_where_there_were_none(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['12:00', '15:00'],
            'new_break_out' => ['12:30', '15:10'],
            'comment' => '休憩を追加',
        ])->assertRedirect("/attendance/{$record->id}");

        $this->assertCount(2, $record->refresh()->attendanceBreaks);
    }

    public function test_clock_in_after_clock_out_is_rejected(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '19:00',
            'new_clock_out' => '18:00',
            'comment' => 'テスト',
        ]);

        $response->assertSessionHasErrors(['new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です']);
        $this->assertSame('09:00:00', $record->refresh()->clock_in);
    }

    public function test_break_before_clock_in_is_rejected(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['08:00'],
            'new_break_out' => ['08:30'],
            'comment' => 'テスト',
        ]);

        $response->assertSessionHasErrors(['new_break_in.0' => '休憩時間が不適切な値です']);
    }

    public function test_break_after_clock_out_is_rejected(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => ['17:00'],
            'new_break_out' => ['19:00'],
            'comment' => 'テスト',
        ]);

        $response->assertSessionHasErrors(['new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です']);
    }

    public function test_clock_in_is_required(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create());

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '',
            'new_clock_out' => '18:00',
            'comment' => 'テスト',
        ]);

        $response->assertSessionHasErrors(['new_clock_in' => '出勤時間を入力してください']);
    }

    public function test_clock_out_is_required(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create());

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '',
            'comment' => 'テスト',
        ]);

        $response->assertSessionHasErrors(['new_clock_out' => '退勤時間を入力してください']);
    }

    public function test_break_out_without_break_in_is_rejected(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'new_break_in' => [''],
            'new_break_out' => ['13:00'],
            'comment' => 'テスト',
        ]);

        $response->assertSessionHasErrors(['new_break_in.0' => '休憩開始時間を入力してください']);
    }

    public function test_comment_is_required(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create());

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '09:00',
            'new_clock_out' => '18:00',
            'comment' => '',
        ]);

        $response->assertSessionHasErrors(['comment' => '備考を記入してください']);
    }

    public function test_admin_direct_edit_is_rejected_while_an_application_is_pending(): void
    {
        $admin = $this->admin();
        $record = $this->makeRecord(User::factory()->create(), [
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
            'comment' => '元のコメント',
        ]);
        $record->applications()->create([
            'user_id' => $record->user_id,
            'status' => Application::STATUS_PENDING,
            'requested_clock_in' => '10:00:00',
            'requested_clock_out' => '19:00:00',
            'requested_comment' => '申請中のコメント',
        ]);

        $response = $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '08:00',
            'new_clock_out' => '17:00',
            'comment' => '管理者による修正',
        ]);

        $response->assertSessionHasErrors(['new_clock_in' => '既に修正申請が保留中のため、直接修正はできません']);
        $record->refresh();
        $this->assertSame('09:00:00', $record->clock_in);
        $this->assertSame('18:00:00', $record->clock_out);
        $this->assertSame('元のコメント', $record->comment);
    }

    public function test_admin_edit_is_visible_to_the_general_user_who_owns_the_record(): void
    {
        $admin = $this->admin();
        $user = User::factory()->create();
        $record = $this->makeRecord($user, [
            'date' => '2026-11-10',
            'clock_in' => '09:00:00',
            'clock_out' => '18:00:00',
        ]);

        $this->actingAsAdmin($admin)->post("/attendance/{$record->id}", [
            'new_clock_in' => '10:00',
            'new_clock_out' => '19:00',
            'comment' => '管理者が修正',
        ]);

        $detailResponse = $this->actingAs($user)->get("/attendance/detail/{$record->id}");
        $detailResponse->assertViewHas('data', fn (array $data) => $data['clock_in'] === '10:00' && $data['clock_out'] === '19:00');

        $listResponse = $this->actingAs($user)->get('/attendance/list?date=2026-11');
        $listResponse->assertViewHas('formattedAttendanceRecords', function ($rows) use ($record) {
            $row = $rows->firstWhere('id', $record->id);

            return $row && $row['clock_in'] === '10:00' && $row['clock_out'] === '19:00';
        });
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_ADMIN]);
    }

    // actingAs($admin, 'admin') would quietly reassign Laravel's default guard
    // for the rest of the test, masking whether PreferAdminGuard is actually doing
    // its job. Logging into the real 'admin' guard exercises the real path.
    private function actingAsAdmin(User $admin): static
    {
        Auth::guard('admin')->login($admin);

        return $this;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeRecord(User $user, array $attributes = []): AttendanceRecord
    {
        return $user->attendanceRecords()->create(array_merge([
            'date' => '2026-11-10',
            'clock_in' => '09:00:00',
        ], $attributes));
    }
}
