<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\Application;
use App\Models\NewBreakTime;
use Carbon\Carbon;
use Database\Seeders\User1ReportSeeder;
use Database\Seeders\UserSeeder;
use Database\Seeders\AttendanceRecordSeeder;
use Database\Seeders\BreakTimeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AdminAttendanceTest extends TestCase
{
    use RefreshDatabase;
    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            UserSeeder::class,
            AttendanceRecordSeeder::class,
            BreakTimeSeeder::class,
        ]);
    }

    /**
     * 管理者用勤怠一覧
     */
    public function test_その日なされた全ユーザーの勤怠情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $date = Carbon::today();
        $adminUser = User::where('admin_status', 1)->first();
        $users = User::all();
        $targetRecords = [];
        foreach($users as $user) {
            $targetRecord = AttendanceRecord::where('user_id', $user->id)
            ->where('date', $date)
            ->first();
        if ($targetRecord) { $targetRecords[] = $targetRecord; }
        }

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/list');

        // Assert
        $response->assertStatus(200);
        foreach($targetRecords as $record) {
            $response->assertSeeInOrder([
                $record->name,
                $record->clock_in,
                $record->clock_out,
                $record->total_break_time,
                $record->total_time,
            ]);
        }

        Carbon::setTestNow();
    }

    public function test_勤怠一覧画面に遷移した際に現在の日付が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $adminUser = User::where('admin_status', 1)->first();
        $expectedDate = now()->format('Y/m/d');

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedDate);
        
        Carbon::setTestNow();
    }

    public function test_「前日」を押したら前日の情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        try{
        $previousDate = Carbon::today()->subDay();
        $adminUser = User::where('admin_status', 1)->first();
        $targetRecords = AttendanceRecord::where('date', $previousDate)
            ->get();

        // Act
        $response = $this->actingAs($adminUser)->get('/attendance/list?date=' . $previousDate->format('Y-m-1'));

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

    public function test_「翌日」を押したら翌日の情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        $testNow = $baseNow->copy()->subWeek();

        Carbon::setTestNow($testNow);

        try{
        $nextDate = Carbon::today()->addDay();
        $adminUser = User::where('admin_status', 1)->first();
        $targetRecords = AttendanceRecord::where('date', $nextDate)
            ->get();

        // Act
        $response = $this->actingAs($adminUser)->get('/attendance/list?date=' . $nextDate->format('Y-m-1'));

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

    /**
     * 管理者用勤怠詳細取得・修正
     */
    public function test_勤怠詳細画面に表示されるデータが選択したものである(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $adminUser = User::where('admin_status', 1)->first(); 
        $targetRecord = AttendanceRecord::inRandomOrder()->first();
        $expectedDate = Carbon::parse($targetRecord->date)->format('m月d日');

        try{
        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSee($expectedDate);
        
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_出勤時間が退勤時間より後の場合エラーが出る(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $adminUser = User::where('admin_status', 1)->first(); 
        $targetRecord = AttendanceRecord::inRandomOrder()->first();
        $newClockin = Carbon::parse($targetRecord->clock_out)->addhour()->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);
        $response = $this->actingAs($adminUser)->post('/attendance/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakin],
            'new_break_out' => [$newBreakout],
            'comment' => 'testcomment',
        ]);

        // Assert
        $response->assertStatus(302);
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

        $adminUser = User::where('admin_status', 1)->first(); 
        $targetRecord = AttendanceRecord::inRandomOrder()->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetRecord->clock_out)->addHour()->format('H:i:s');
        $newBreakout = Carbon::parse($targetRecord->clock_out)->addHour(2)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);
        $response = $this->actingAs($adminUser)->post('/attendance/' . $targetRecord->id , [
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

        $adminUser = User::where('admin_status', 1)->first(); 
        $targetRecord = AttendanceRecord::inRandomOrder()->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetRecord->clock_out)->addHour()->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);
        $response = $this->actingAs($adminUser)->post('/attendance/' . $targetRecord->id , [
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

        $adminUser = User::where('admin_status', 1)->first(); 
        $targetRecord = AttendanceRecord::inRandomOrder()->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreak = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakin = Carbon::parse($targetBreak->break_in)->format('H:i:s');
        $newBreakout = Carbon::parse($targetBreak->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);
        $response = $this->actingAs($adminUser)->post('/attendance/' . $targetRecord->id , [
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

    public function test_修正処理が実行される(): void
    {
        // Arrange
        $this->seed(BreakTimeSeeder::class);
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $adminUser = User::where('admin_status', 1)->first(); 
        $targetRecord = AttendanceRecord::inRandomOrder()->first();
        $newClockin = Carbon::parse($targetRecord->clock_in)->format('H:i:s');
        $newClockout = Carbon::parse($targetRecord->clock_out)->format('H:i:s');
        $targetBreaks = BreakTime::where('attendance_record_id', $targetRecord->id)
            ->first();
        $newBreakins = Carbon::parse($targetBreaks->break_in)->format('H:i:s');
        $newBreakouts = Carbon::parse($targetBreaks->break_out)->format('H:i:s');

        try{
        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);
        $response = $this->actingAs($adminUser)->post('/attendance/' . $targetRecord->id , [
            'new_clock_in' => $newClockin,
            'new_clock_out' => $newClockout,
            'new_break_in' => [$newBreakins],
            'new_break_out' => [$newBreakouts],
            'comment' => 'testcomment',
        ]);

        $application = Application::where('attendance_record_id', $targetRecord->id)->first();

        // Assert
        $response = $this->actingAs($adminUser)->get('/stamp_correction_request/list');
        $this->assertDatabaseHas('applications', ['comment' => 'testcomment']);
        $this->assertDatabaseHas('attendance_records',[
            'id' => $targetRecord->id,
            'user_id' =>$targetRecord->user_id,
            'date' => $targetRecord->date,
            'clock_in' => $newClockin,
            'clock_out' => $newClockout,
        ]);

        //Act 2
        $breakIns = [];
        $breakOuts = [];
        foreach($targetBreaks as $targetBreak) {
            $breakIns[] = $newBreakins;
            $breakOuts[] = $newBreakouts;
        }

        //Assert 2
        foreach ($breakIns as $index => $breakIn) {
        $this->assertDatabaseHas('break_times', [
            'attendance_record_id' => $targetRecord->id,
            'break_in' => $breakIn,
            'break_out' => $breakOuts[$index],
                ]);
            }
        } finally {
        Carbon::setTestNow();
        }
    }

    /**
     * 管理者用勤怠詳細取得・修正
     */
    public function test_全ユーザーの情報が取得できる(): void
    {
        // Arrange
        $adminUser = User::where('admin_status', 1)->first();
        $users = User::all();

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/staff/list');

        // Assert
        $response->assertStatus(200);
        foreach ($users as $user) {
            $response->assertSee($user->name);
            $response->assertSee($user->email);
        }
    }

    public function test_ユーザーの勤怠情報が正確に表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $date = Carbon::today();
        $adminUser = User::where('admin_status', 1)->first();
        $targetUser = User::where('id', 1)->first();
        $targetRecords = AttendanceRecord::where('user_id', $targetUser)
            ->whereBetween('date', [$date->format('Y-m-01'), $date->format('Y-m-t')])
            ->get();

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/staff/' . $targetUser->id);

        // Assert
        $response->assertStatus(200);
        foreach($targetRecords as $record) {
            $response->assertSeeInOrder([
                $record->name,
                $record->clock_in,
                $record->clock_out,
                $record->total_break_time,
                $record->total_time,
            ]);
        }

        Carbon::setTestNow();
    }

    public function test_前月を押したら表示月の前月の情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);

        $previousMonthFirstDate = Carbon::today()->subMonth()->format('Y-m-01');
        $previousMonthEndDate = Carbon::today()->subMonth()->format('Y-m-t');
        $adminUser = User::where('admin_status', 1)->first();
        $targetUser = User::where('id', 1)->first();
        $targetRecords = AttendanceRecord::where('user_id', $targetUser)
            ->whereBetween('date', [$previousMonthFirstDate, $previousMonthEndDate])
            ->get();

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/list');
        $response = $this->actingAs($adminUser)->get('/admin/attendance/staff/' . $targetUser->id . '?date=' . $previousMonthFirstDate);

        // Assert
        $response->assertStatus(200);
        foreach($targetRecords as $record) {
            $response->assertSeeInOrder([
                $record->name,
                $record->clock_in,
                $record->clock_out,
                $record->total_break_time,
                $record->total_time,
            ]);
        }

        Carbon::setTestNow();
    }

    public function test_翌月を押したら表示月の翌月の情報が表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        $testNow = $baseNow->copy()->subMonth(2);
        Carbon::setTestNow($baseNow);

        $nextMonthFirstDate = Carbon::today()->addMonth()->format('Y-m-01');
        $nextMonthEndDate = Carbon::today()->addMonth()->format('Y-m-t');
        $adminUser = User::where('admin_status', 1)->first();
        $targetUser = User::where('id', 1)->first();
        $targetRecords = AttendanceRecord::where('user_id', $targetUser)
            ->whereBetween('date', [$nextMonthFirstDate, $nextMonthEndDate])
            ->get();

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/list');
        $response = $this->actingAs($adminUser)->get('/admin/attendance/staff/' . $targetUser->id . '?date=' . $nextMonthFirstDate);

        // Assert
        $response->assertStatus(200);
        foreach($targetRecords as $record) {
            $response->assertSeeInOrder([
                $record->name,
                $record->clock_in,
                $record->clock_out,
                $record->total_break_time,
                $record->total_time,
            ]);
        }

        Carbon::setTestNow();
    }

    public function test_詳細を押すとその日の勤怠詳細画面に遷移する(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $adminUser = User::where('admin_status', 1)->first();

        $user = User::factory()->create([
            'id' => 10,
        ]);
        $targetRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => Carbon::today(),
        ]);

        // Act
        $response = $this->actingAs($adminUser)->get('/admin/attendance/list');
        $response = $this->actingAs($adminUser)->get('/admin/attendance/' . $targetRecord->id);

        // Assert
        $response->assertStatus(200);
        
        Carbon::setTestNow();
    }

    /**
     * 管理者用勤怠情報修正機能(承認処理)
     */
    public function test_承認待ちの修正申請がすべて表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $adminUser = User::where('admin_status', 1)->first();

        $user = User::where('id', 2)->first();
        $record = AttendanceRecord::where('id', $user->id)->first();
        $targetApplication = Application::factory()->create([
            'attendance_record_id' => $record->id,
            'new_date' => $record->date,
            'comment' => '承認待ちの申請',
            'created_at' => Carbon::now()
        ]);

        // Act
        $response = $this->actingAs($adminUser)->get('/stamp_correction_request/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSeeInOrder([
            '承認待ち',
            'user2',
            Carbon::parse($record->date)->format('Y/m/d'),
            '承認待ちの申請',
            Carbon::today()->format('Y/m/d'),
        ]);

        Carbon::setTestNow();
    }

    public function test_承認済みの修正申請がすべて表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $adminUser = User::where('admin_status', 1)->first();

        $user = User::where('id', 2)->first();
        $record = AttendanceRecord::where('id', $user->id)->first();
        $targetApplication = Application::factory()->create([
            'attendance_record_id' => $record->id,
            'new_date' => $record->date,
            'approval_status' => 1,
            'comment' => '承認済みの申請',
            'created_at' => Carbon::now()
        ]);

        // Act
        $response = $this->actingAs($adminUser)->get('/stamp_correction_request/list');

        // Assert
        $response->assertStatus(200);
        $response->assertSeeInOrder([
            '承認済み',
            'user2',
            Carbon::parse($record->date)->format('Y/m/d'),
            '承認済みの申請',
            Carbon::today()->format('Y/m/d'),
        ]);

        Carbon::setTestNow();
    }

    public function test_修正申請の詳細内容が正しく表示される(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $adminUser = User::where('admin_status', 1)->first();

        $user = User::where('id', 2)->first();
        $record = AttendanceRecord::where('id', $user->id)->first();
        $targetApplication = Application::factory()->create([
            'attendance_record_id' => $record->id,
            'new_date' => $record->date,
            'new_clock_in' => '10:00',
            'new_clock_out' => '19:30',
            'comment' => '詳細内容のテスト',
            'created_at' => Carbon::now()
        ]);
        $targetBreak1 = NewBreakTime::create([
            'application_id' => $targetApplication->id,
            'new_break_in' => '12:00',
            'new_break_out' => '13:15',
        ]);
        $targetBreak2 = NewBreakTime::create([
            'application_id' => $targetApplication->id,
            'new_break_in' => '17:00',
            'new_break_out' => '17:30',
        ]);

        // Act
        $response = $this->actingAs($adminUser)->get('/stamp_correction_request/approve/' . $targetApplication->id);

        // Assert
        $response->assertStatus(200);
        $response->assertSeeInOrder([
            'user2',
            Carbon::parse($record->date)->format('n月d日'),
            '10:00', '19:30', '12:00', '13:15', '17:00', '17:30',
            '詳細内容のテスト'
        ]);

        Carbon::setTestNow();
    }

    public function test_修正申請の承認処理が正しく行われる(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $adminUser = User::where('admin_status', 1)->first();

        $user = User::where('id', 2)->first();
        $record = AttendanceRecord::where('id', $user->id)->first();
        $targetApplication = Application::factory()->create([
            'attendance_record_id' => $record->id,
            'new_date' => $record->date,
            'new_clock_in' => '10:00',
            'new_clock_out' => '19:30',
            'comment' => '承認処理のテスト',
            'created_at' => Carbon::now()
        ]);
        // 10:00~19:30勤務、休憩1→12:00~13:15、休憩2→17:00~17:30として修正申請を出したとします

        // Act
        $response = $this->actingAs($adminUser)->post('/stamp_correction_request/approve/' . $targetApplication->id , [
            'new_break_in' => ['12:00', '17:00'],
            'new_break_out' => ['13:15', '17:30'],
        ]);

        // Assert
        $this->assertDatabaseHas('applications', [
            'attendance_record_id' => $record->id,
            'new_date' => $record->date,
            'new_clock_in' => '10:00',
            'new_clock_out' => '19:30',
            'approval_status' => 1,
            'comment' => '承認処理のテスト',
            'created_at' => Carbon::now()
        ]);
        $this->assertDatabaseHas('attendance_records', [
            'user_id' => $user->id,
            'date' => $record->date,
            'clock_in' => '10:00',
            'clock_out' => '19:30',
            'total_break_time' => '01:45:00',
            'total_time' => '07:45:00',
        ]);
        $this->assertDatabaseHas('break_times', [
            'attendance_record_id' => $record->id,
            'break_in' => '12:00',
            'break_out' => '13:15',
        ]);
        $this->assertDatabaseHas('break_times', [
            'attendance_record_id' => $record->id,
            'break_in' => '17:00',
            'break_out' => '17:30',
        ]);

        Carbon::setTestNow();
    }
}
