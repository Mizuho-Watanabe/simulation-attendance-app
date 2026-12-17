<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AttendanceRecord;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AttendanceReportTest extends TestCase
{
    use RefreshDatabase;

    /**
     * マイ勤怠レポート機能
     */
    public function test_gゲストはレポートページにアクセスできない(): void
    {
        // Arrange ・　Act
        $response = $this->get('/attendance/report');

        // Assert
        $response->assertRedirect('/login');
    }

    public function test_認証ユーザーの統計情報が正しく計算される(): void
    {
        // Arrange
        $baseNow = Carbon::parse('2026-12-10 07:00:00');
        Carbon::setTestNow($baseNow);
        $user = User::factory()->create();

        $normalRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
        ]); //9:00-18:00　ノーマル
        $latenessRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today()->subDay(),
            'clock_in' => '10:00',
            'total_time' => '07:00:00',
        ]); //10:00-18:00 遅刻
        $leaveEarlyRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today()->subDay(2),
            'clock_out' => '15:00',
            'total_time' => '05:00:00',
        ]); //9:00-15:00 早退
        $overTimeRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today()->subDay(3),
            'clock_out' => '22:00',
            'total_time' => '12:00:00',
        ]); //9:00-22:00　長時間労働

        // Act
        $response = $this->actingAs($user)->get('/attendance/report');

        // Assert
        $response->assertStatus(200);
        $response->assertSee([
            '32h 0m', //総労働時間
            '4h 0m', //総残業時間
            '4h 0m', //平均労働時間
        ]);
        $response->assertSeeInOrder([
            '12', '32h 0m', '4h 0m', //月次推移
            '遅刻回数', '1', '早退回数', '1', '長時間労働日数', '1', //異常検知
        ]);

        Carbon::setTestNow();
    }

    public function test_勤怠記録がないユーザーで安全に処理される(): void
    {
        // Arrange
        $baseNow = Carbon::parse('2026-12-10 07:00:00');
        Carbon::setTestNow($baseNow);
        $user = User::factory()->create();

        // Act
        $response = $this->actingAs($user)->get('/attendance/report');

        // Assert
        $response->assertStatus(200);
        $response->assertSeeInOrder([
            '総労働時間', '0h 0m', '総残業時間', '0h 0m', '平均労働時間 / 日', '0h 0m', //基本サマリー
            '遅刻回数', '0 回', '早退回数', '0 回', '長時間労働日数', '0 日', //異常検知
        ]);

        Carbon::setTestNow();
    }
}
