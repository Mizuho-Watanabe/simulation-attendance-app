<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AttendanceRecordTest extends TestCase
{
    use RefreshDatabase;

    /**
    * 勤怠登録画面の日時取得およびステータス確認
    */
    public function test_日時取得ができる(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));

        $expectedDate = now()->format('Y-m-d');
        $expectedTime = now()->format('H:i');

        // Act
        $response = $this->actingAs($user)->get('/attendance');

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedDate);
        $response->assertSee($expectedTime);

        Carbon::setTestNow();
    }

    public function test_勤務外のステータスが正しく表示される(): void
    {
        // Arrange
        $user = User::factory()->create();

        // Act
        $response = $this->actingAs($user)->get('/attendance');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('勤務外');
    }

    public function test_勤務中のステータスが正しく表示される(): void
    {
        // Arrange
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        // Act
        $response = $this->actingAs($user)->get('/attendance');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('出勤中');
    }

    public function test_休憩中のステータスが正しく表示される(): void
    {
        // Arrange
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '2',
        ]);

        // Act
        $response = $this->actingAs($user)->get('/attendance');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('休憩中');
    }

    public function test_退勤済のステータスが正しく表示される(): void
    {
        // Arrange
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '3',
        ]);

        // Act
        $response = $this->actingAs($user)->get('/attendance');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('退勤済');
    }

    /**
    * 出勤機能
    */
    public function test_出勤ボタンが正しく機能する(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));

        // Act 1
        $response = $this->actingAs($user)->get('/attendance');

        // Assert 1
        $response->assertStatus(200);
        $response->assertSee('勤務外');

        //Act 2
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'clock_in',
        ]);

        // Assert 2
        $response->assertStatus(200);
        $response->assertSee('出勤中');

        Carbon::setTestNow();
    }

    public function test_出勤は一日一回のみできる(): void
    {
        // Arrange
        $user = User::factory()->create();
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '3',
        ]);

        // Act
        $response = $this->actingAs($user)->get('/attendance');

        // Assert
        $response->assertStatus(200);
        $response->assertDontSee('出勤');
    }

    public function test_出勤時刻が勤怠一覧画面で確認できる(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));
        $expectedTime = now()->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'clock_in',
        ]);
        $response = $this->actingAs($user)->get('/attendance/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedTime);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
    * 休憩機能
    */
    public function test_休憩ボタンが正しく機能する(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        // Act 1
        $response = $this->actingAs($user)->get('/attendance');

        // Assert 1
        $response->assertStatus(200);
        $response->assertSee('休憩入');

        //Act 2
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_in',
        ]);

        // Assert 2
        $response->assertStatus(200);
        $response->assertSee('休憩中');

        Carbon::setTestNow();
    }

    public function test_休憩は一日に何回でもできる(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        try{
        // Act
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_in',
        ]);
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_out',
        ]);

        // Assert
        $response->assertStatus(200);
        $response->assertSee('休憩入');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_休憩戻ボタンが正しく機能する(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        // Act 1
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_in',
        ]);

        // Assert 1
        $response->assertStatus(200);
        $response->assertSee('休憩戻');

        // Act 2
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_out',
        ]);

        // Assert 1
        $response->assertStatus(200);
        $response->assertSee('出勤中');

        Carbon::setTestNow();
    }

    public function test_休憩戻は一日に何回でもできる(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        try{
        // Act
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_in',
        ]);
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_out',
        ]);
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'break_in',
        ]);

        // Assert
        $response->assertStatus(200);
        $response->assertSee('休憩戻');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_休憩時刻が勤怠一覧画面で確認できる(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 0, 0, 0));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        try {
        // Act
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 12, 0, 0));
        $this->actingAs($user)->post('/attendance', [
            'action' => 'break_in',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 13, 0, 0));
        $this->actingAs($user)->post('/attendance', [
            'action' => 'break_out',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('1:00');
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
    * 退勤機能
    */
    public function test_退勤ボタンが正しく機能する(): void
    {
        // Arrange
        $user = User::factory()->create();
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 18, 30, 0));
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
            'attendance_status' => '1',
        ]);

        // Act 1
        $response = $this->actingAs($user)->get('/attendance');

        // Assert 1
        $response->assertStatus(200);
        $response->assertSee('退勤');

        //Act 2
        $response = $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'clock_out',
        ]);

        // Assert 2
        $response->assertStatus(200);
        $response->assertSee('退勤済');

        Carbon::setTestNow();
    }

    public function test_退勤時間が勤怠一覧画面で確認できる(): void
    {
        // Arrange
        $user = User::factory()->create();

        try{
        // Act
        Carbon::setTestNow(Carbon::create(2026, 12, 5, 9, 0, 0));
        $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'clock_in',
        ]);

        Carbon::setTestNow(Carbon::create(2026, 12, 5, 17, 0, 0));
        $this->actingAs($user)
            ->followingRedirects()
            ->post('/attendance', [
            'action' => 'clock_out',
        ]);

        $response = $this->actingAs($user)->get('/attendance/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('2026-12-05');
        $response->assertSee('8:00');
        } finally {
            Carbon::setTestNow();
        }
    }
}
