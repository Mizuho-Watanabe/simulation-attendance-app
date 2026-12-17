<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\Application;
use Carbon\Carbon;
use Database\Seeders\User1ReportSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\BreakTimeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class UserAttendanceTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            UserSeeder::class,
            User1ReportSeeder::class,
        ]);
    }

    /**
    * 勤怠一覧情報取得
    */
    public function test_自分が行った勤怠情報が全て表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        try{
        $date = Carbon::today();
        $user = User::where('id', 1)->first();
        $targetRecords = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$date->format('Y-m-01'), $date->format('Y-m-t')])
            ->get();
        $otherUser = User::factory()->create();
        $otherAttendanceRecord = AttendanceRecord::factory()->create([
            'date' => $date,
            'user_id' => $otherUser->id,
            'clock_in' => '05:30:00',
        ]);

        // Act
        $response = $this->actingAs($user)->get('/attendance/list');

        // Assert
        $response->assertStatus(200);
        foreach ($targetRecords as $record) {
            $response->assertSee(Carbon::parse($record->date)->format('Y-m-d'));
            if ($record->clock_in) {
                $response->assertSee(Carbon::parse($record->clock_in)->format('G:i'));
            }
        }
        $response->assertDontSee('05:30:00');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_勤怠一覧画面に遷移した際に現在の月が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $user = User::where('id', 1)->first();
        $expectedMonth = now()->format('Y-m');

        // Act
        $response = $this->actingAs($user)->get('/attendance/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedMonth);
        
        Carbon::setTestNow();
    }

    public function test_「前月」を押したら前月の情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        try{
        $previousDate = Carbon::today()->subMonth();
        $user = User::where('id', 1)->first();
        $targetRecords = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$previousDate->format('Y-m-01'), $previousDate->format('Y-m-t')])
            ->get();

        // Act
        $response = $this->actingAs($user)->get('/attendance/list?date=' . $previousDate->format('Y-m-1'));

        // Assert
        $response->assertStatus(200);
        foreach ($targetRecords as $record) {
            $response->assertSee(Carbon::parse($record->date)->format('Y-m-d'));
            if ($record->clock_in) {
                $response->assertSee(Carbon::parse($record->clock_in)->format('G:i'));
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_「翌月」を押したら翌月の情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        $testNow = $baseNow->copy()->subMonthsNoOverflow(2);

        Carbon::setTestNow($testNow);

        try{
        $nextDate = Carbon::today()->addMonth();
        $user = User::where('id', 1)->first();
        $targetRecords = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$nextDate->format('Y-m-01'), $nextDate->format('Y-m-t')])
            ->get();

        // Act
        $response = $this->actingAs($user)->get('/attendance/list?date=' . $nextDate->format('Y-m-1'));

        // Assert
        $response->assertStatus(200);
        foreach ($targetRecords as $record) {
            $response->assertSee(Carbon::parse($record->date)->format('Y-m-d'));
            if ($record->clock_in) {
                $response->assertSee(Carbon::parse($record->clock_in)->format('G:i'));
                }
            }
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_「詳細」を押すとその日の勤怠詳細画面に遷移する(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $expectedDate = Carbon::parse($targetRecord->date)->format('m月d日');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/list');
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedDate);
        
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
    * 勤怠詳細情報取得
    */
    public function test_勤怠詳細画面の「名前」がログインユーザーの氏名になっている(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $expectedName = $targetRecord->name;

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedName);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_勤怠詳細画面の「日付」が選択した日付になっている(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $expectedDate = Carbon::parse($targetRecord->date)->format('m月d日');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedDate);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_「出勤・退勤時間」が正しい(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $expectedClockin = Carbon::parse($targetRecord->clock_in)->format('G:i');
        $expectedClockout = Carbon::parse($targetRecord->clock_in)->format('G:i');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedClockin);
        $response->assertSee($expectedClockout);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_「休憩」が正しい(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $expectedBreakin = Carbon::parse($targetBreak->break_in)->format('G:i');
        $expectedBreakout = Carbon::parse($targetBreak->break_in)->format('G:i');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedBreakin);
        $response->assertSee($expectedBreakout);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_休憩が2件あったら2件とも表示される(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $targetBreak2 = BreakTime::create([
            'attendance_record_id' => $targetRecord->id,
            'break_in' => '15:00:00',
            'break_out' => '16:00:00',
            ]);
        $expectedBreakin = Carbon::parse($targetBreak->break_in)->format('G:i');
        $expectedBreakout = Carbon::parse($targetBreak->break_in)->format('G:i');
        $expectedBreakin2 = Carbon::parse($targetBreak2->break_in)->format('G:i');
        $expectedBreakout2 = Carbon::parse($targetBreak2->break_in)->format('G:i');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedBreakin);
        $response->assertSee($expectedBreakout);
        $response->assertSee($expectedBreakin2);
        $response->assertSee($expectedBreakout2);
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
    * 勤怠詳細情報修正
    */
    public function test_出勤時間が退勤時間より後の場合エラーが出る(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $newClockin = Carbon::parse($targetRecord->clock_out)->addhour()->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($user)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'testcomment',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'new_clock_out' => '出勤時間もしくは退勤時間が不適切な値です',
        ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_休憩開始時間が退勤時間より後の場合エラーが出る(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetRecord->clock_out)->addHour()->format('H:i:s');
        $newBreakout = Carbon::parse($targetRecord->clock_out)->addHour(2)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($user)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'testcomment',
        ]);

        // Assert
        $response->assertStatus(302);
        $response->assertSessionHasErrors([
            'new_break_in.0' => '休憩時間が不適切な値です',
        ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_休憩終了時間が退勤時間より後の場合エラーが出る(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetRecord->clock_out)->addHour()->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($user)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'testcomment',
        ]);

        // Assert
        $response->assertStatus(302);
        $response->assertSessionHasErrors([
            'new_break_out.0' => '休憩時間もしくは退勤時間が不適切な値です',
        ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_備考欄が未入力の場合エラーが出る(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($user)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => '',
        ]);

        // Assert
        $response->assertStatus(302);
        $response->assertSessionHasErrors([
            'comment' => '備考を記入してください',
        ]);
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_修正申請処理が実行される(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $user = User::where('id', 1)->first(); 
        $adminUser = User::factory()->create(['admin_status' => '1']);
        $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($user)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'testcomment',
        ]);

        $application = Application::where('attendance_record_id', $targetRecord->id)->first();

        // Assert
        $response = $this->actingAs($adminUser)->get('/stamp_correction_request/list');
        $this->assertDatabaseHas('applications', ['comment' => 'testcomment']);

        $response = $this->actingAs($adminUser)->get('/stamp_correction_request/approve/' . $application->id);
        $response->assertSee('testcomment');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_「承認待ち」にログインユーザーが行った申請がすべて表示される(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $date = Carbon::today();

        $user = User::where('id', 1)->first(); 
        $targetRecords = AttendanceRecord::where('user_id', $user->id)
            ->whereBetween('date', [$date->format('Y-m-01'), $date->format('Y-m-t')])
            ->get();

        foreach($targetRecords as $targetRecord) {
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');
        $newDate = $targetRecord->date;

        // Act
        $response = $this->actingAs($user)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($user)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'testcomment',
        ]);

        // Assert
        $response = $this->actingAs($user)->get('/stamp_correction_request/list');
        $this->assertDatabaseHas('applications', ['new_date' => $newDate]);
        }
        Carbon::setTestNow();
    }

    public function test_他ユーザーの修正申請は表示されない(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $targetUser = User::where('id', 1)->first(); 
        $otherUser = User::factory()->create();
        $targetRecord = AttendanceRecord::where('user_id', $targetUser->id)
            ->first();
        $otherRecord = AttendanceRecord::factory()->create(['user_id' => $otherUser->id]);
        $otherBreak = Breaktime::factory()->create(['attendance_record_id' => $otherRecord->id]);
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();

        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $otherNewClockin = Carbon::parse($otherRecord->clock_in)->format('H:i:s');
        $otherNewClockout = Carbon::parse($otherRecord->clock_out)->format('H:i:s');
        
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');
        $othernewBreakin = Carbon::parse($otherBreak->break_in)->format('H:i:s');
        $othernewBreakout = Carbon::parse($otherBreak->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($otherUser)->post('/attendance/detail/' . $otherRecord->id , [
            'new_clock_in' => $otherNewClockin,
            'new_clock_out' => $otherNewClockout,
            'new_break_in' => [$othernewBreakin],
            'new_break_out' => [$othernewBreakout],
            'comment' => 'nottarget',
        ]);

        $response = $this->actingAs($targetUser)->get('/attendance/detail/' . $targetRecord->id);
        $response = $this->actingAs($targetUser)->post('/attendance/detail/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'target',
        ]);

        // Assert
        $response = $this->actingAs($targetUser)->get('/stamp_correction_request/list');
        $response->assertSee('target');
        $response->assertDontSee('nottarget');

        } finally {
            Carbon::setTestNow();
        }
    }
}
