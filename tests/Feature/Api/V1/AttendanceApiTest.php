<?php

namespace Tests\Feature\Api\V1;

use App\Models\User;
use App\Models\AttendanceRecord;
use App\Models\BreakTime;
use App\Models\Application;
use Carbon\Carbon;
use Database\Seeders\UserSeeder;
use Database\Seeders\AttendanceRecordSeeder;
use Database\Seeders\BreakTimeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Laravel\Sanctum\Sanctum;
use Illuminate\Support\Str;

class AttendanceApiTest extends TestCase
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
     * 公開API読み取り系 index
     */
    public function test_勤怠一覧が取得できる(): void
    {
        // Arrange
        $expectedNumber = AttendanceRecord::count();

        // Act
        $response = $this->getJson('/api/v1/attendance-records');

        // Assert
        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'user' => ['id', 'name'],
                    'date',
                    'clock_in',
                    'clock_out',
                    'total_time',
                    'total_break_time',
                    'comment',
                    'breaks' => [
                        '*' => ['id', 'break_in', 'break_out'],
                    ],
                    'applications' => [
                        '*' => ['id', 'new_clock_in', 'new_clock_out', 'applicationComment'],
                    ],
                ],
            ],
            'meta' => ['current_page', 'last_page', 'per_page', 'total'],
        ]);
        $response->assertJsonPath('meta.total', $expectedNumber);
    }

    public function test_デフォルトの一覧取得では各ページに20件表示される(): void
    {
        // Arrange ・ Act
        $response = $this->getJson('/api/v1/attendance-records');

        // Assert
        $response->assertStatus(200);
        $response->assertJsonPath('meta.per_page', 20);
        $response->assertJsonCount(20, 'data');
    }

    public function test_各ページに表示する件数を変えられる(): void
    {
        // Arrange ・ Act
        $response = $this->getJson('/api/v1/attendance-records?per_page=5');

        // Assert
        $response->assertStatus(200);
        $response->assertJsonPath('meta.per_page', 5);
        $response->assertJsonCount(5, 'data');
    }

    public function test_ユーザーIDによる絞り込みができる(): void
    {
        // Arrange
        $baseNow = Carbon::now();
        Carbon::setTestNow($baseNow);
        $tomorrow = Carbon::today()->addDay()->format('Y-m-d');

        AttendanceRecord::factory()->create(['user_id' => '1', 'date' => $tomorrow, 'comment' => 'target']);
        AttendanceRecord::factory()->create(['user_id' => '2','date' => $tomorrow, 'comment' => 'other']);

        // Act
        $response = $this->getJson('/api/v1/attendance-records?user_id=1');
        $items = collect($response->json('data'));

        // Axxert
        $response->assertStatus(200);
        $this->assertTrue($items->contains('comment', 'target'));
        $this->assertFalse($items->contains('comment', 'other'));
    }

    public function test_日付による絞り込みができる(): void
    {
        // Arrange
        AttendanceRecord::factory()->create(['date' => '2025-12-01', 'comment' => 'target']);
        AttendanceRecord::factory()->create(['date' => '2025-12-02', 'comment' => 'other']);

        // Act
        $response = $this->getJson('/api/v1/attendance-records?date=2025-12-01');
        $items = collect($response->json('data'));

        // Axxert
        $response->assertStatus(200);
        $response->assertJsonCount(1, 'data');
        $this->assertTrue($items->contains('comment', 'target'));
        $this->assertFalse($items->contains('comment', 'other'));
    }

    public function test_月による絞り込みができる(): void
    {
        // Arrange
        AttendanceRecord::factory()->create(['date' => '2025-12-21', 'comment' => 'target1']);
        AttendanceRecord::factory()->create(['date' => '2025-12-11', 'comment' => 'target2']);
        AttendanceRecord::factory()->create(['date' => '2025-12-01', 'comment' => 'target3']);
        AttendanceRecord::factory()->create(['date' => '2025-11-01', 'comment' => 'other']);

        // Act
        $response = $this->getJson('/api/v1/attendance-records?month=2025-12');

        // Axxert
        $response->assertStatus(200);
        $response->assertJsonCount(3, 'data');
        $response->assertJsonPath('data.0.comment', 'target1');
        $response->assertJsonPath('data.1.comment', 'target2');
        $response->assertJsonPath('data.2.comment', 'target3');
    }

    /**
     * 公開API読み取り系 show
     */
    public function test_勤怠詳細が取得できる(): void
    {
        // Arrange
        $user = User::factory()->create([
            'name' => 'targetUser',
        ]);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'comment' => 'This is a comment of attendanceRecord.'
        ]);
        $breakTime = BreakTime::factory()->create([
            'attendance_record_id' => $attendanceRecord->id,
        ]);
        $application = Application::factory()->create([
            'attendance_record_id' => $attendanceRecord->id,
            'comment' => 'This is a comment of application.',
        ]);

        // Act
        $response = $this->getJson('/api/v1/attendance-records/' . $attendanceRecord->id);

        // Assert
        //dd($response);
        $response->assertStatus(200);
        $response->assertJsonPath('data.user.name', 'targetUser');
        $response->assertJsonPath('data.comment', 'This is a comment of attendanceRecord.');
        $response->assertJsonPath('data.breaks.0.break_in', '12:00');
        $response->assertJsonPath('data.applications.0.applicationComment', 'This is a comment of application.');
    }

    public function test_存在しないIDでは404とエラーJSONを取得する(): void
    {
        // Arrange ・Act
        $response = $this->getJson('/api/v1/attendance-records/9999');

        // Assert
        $response->assertStatus(404)
            ->assertExactJson([
                'error' => '勤怠情報が見つかりませんでした。',
            ]);
    }

    /**
     * 公開API書き込み系 post
     */
    public function test_正常なデータで勤怠記録が作成される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(201);
        $response->assertJsonPath('data.date', '2050-01-01');
        $response->assertJsonPath('data.clock_in', '09:15:00');
        $response->assertJsonPath('data.clock_out', '18:15:00');
        $response->assertJsonPath('data.comment', 'testdata20500101');

        $this->assertDatabaseHas('attendance_records', ['comment' => 'testdata20500101']);
    }

    public function test_日付が未記入でバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'date' => '勤怠日は必須です。'
        ]);
    }

    public function test_勤怠日の形式違いでバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050/01/01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'date' => '勤怠日はYYYY-MM-DD形式で指定してください。'
        ]);
    }

    public function test_勤怠日の重複でバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'date' => 'この日付の勤怠はすでに登録されています。'
        ]);
    }

    public function test_出勤時刻が未記入でバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-01',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_in' => '出勤時刻は必須です。'
        ]);
    }

    public function test_出勤時刻の形式違いでバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '9:15',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_in' => '出勤時刻はHH:MM:SS形式で指定してください。'
        ]);
    }

    public function test_退勤時刻の形式違いでバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_out' => '退勤時刻はHH:MM:SS形式で指定してください。'
        ]);
    }

    public function test_退勤時刻が出勤時刻より前でバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '08:15:00',
            'comment' => 'testdata20500101',
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。'
        ]);
    }

    public function test_備考が255文字以上でバリデーションエラーメッセージが返される(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => Str::random(256),
        ];

        // Act
        $response = $this->postJson('/api/v1/attendance-records', $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'comment' => '備考は255文字以内で入力してください。'
        ]);
    }

    /**
     * 公開API書き込み系 update
     */
    public function test_勤怠記録が更新できる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);

        // Assert
        $response->assertStatus(200);
        $response->assertJsonPath('data.date', '2050-01-02');
        $response->assertJsonPath('data.clock_in', '09:15:00');
        $response->assertJsonPath('data.clock_out', '18:15:00');
        $response->assertJsonPath('data.comment', 'testdata20500102');

        $this->assertDatabaseHas('attendance_records', ['date' => '2050-01-02']);
        $this->assertDatabaseMissing('attendance_records', ['date' => '2050-01-01']);
    }

    public function test_存在しないIDに404エラーを返す(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/9999', $payload);

        // Assert
        $response->assertStatus(404)
            ->assertExactJson([
                'error' => '勤怠情報が見つかりませんでした。',
            ]);
    }

    public function test_日付の形式違いでバリデーションエラーメッセージが返ってくる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050/01/02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'date' => '勤怠日はYYYY-MM-DD形式で指定してください。'
        ]);
    }

    public function test_日付の重複でバリデーションエラーメッセージが返ってくる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord1 = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $attendanceRecord2 = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-02',
        ]);
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord2->id, $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'date' => 'この日付の勤怠はすでに登録されています。'
        ]);
    }

    public function test_出勤時刻の形式違いでバリデーションエラーメッセージが返ってくる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '9:15',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_in' => '出勤時刻はHH:MM:SS形式で指定してください。'
        ]);
    }

    public function test_退勤時刻の形式違いでバリデーションエラーメッセージが返ってくる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_out' => '退勤時刻はHH:MM:SS形式で指定してください。'
        ]);
    }

    public function test_退勤時間が出勤時間より前でバリデーションエラーメッセージが返ってくる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '08:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'clock_out' => '退勤時刻は出勤時刻より後の時刻を指定してください。'
        ]);
    }

    public function test_備考が255文字以上でバリデーションエラーメッセージが返ってくる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => Str::random(256),
        ];

        // Act
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);

        // Assert
        $response->assertStatus(422);
        $response->assertJsonValidationErrors([
            'comment' => '備考は255文字以内で入力してください。'
        ]);
    }

    /**
     * 公開API書き込み系 delete
     */
    public function test_勤怠が削除できる(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);

        // Act
        $response = $this->deleteJson('/api/v1/attendance-records/' . $attendanceRecord->id);

        // Assert
        $response->assertStatus(204);
        $this->assertDatabaseMissing('attendance_records', ['id' => $attendanceRecord->id]);
    }

    public function test_存在しないIDに対して404エラーを返す(): void
    {
        // Arrange
        $user = User::first();
        Sanctum::actingAs($user);

        // Act
        $response = $this->deleteJson('/api/v1/attendance-records/9999');

        // Assert
        $response->assertStatus(404)
            ->assertExactJson([
                'error' => '勤怠情報が見つかりませんでした。',
            ]);
    }

    /**
     * 公開API書き込み系 delete
     */
    public function test_未認証時に401が返ってくる(): void
    {
        // Arrange
        $user = User::first();
        $payload = [
            'date' => '2050-01-01',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500101',
        ];
        $attendanceRecord = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);

        // Act・Assert post
        $response = $this->postJson('/api/v1/attendance-records', $payload);
        $response->assertStatus(401)
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);

        // Act・Assert put
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord->id, $payload);
        $response->assertStatus(401)
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);

        // Act・Assert delete
        $response = $this->deleteJson('/api/v1/attendance-records/' . $attendanceRecord->id);
        $response->assertStatus(401)
            ->assertExactJson([
                'message' => 'Unauthenticated.',
            ]);
    }

    public function test_認証一般ユーザーは自分の勤怠を更新・削除できる(): void
    {
        // Arrange
        $user = User::where('admin_status', 0)->first();
        Sanctum::actingAs($user);
        $attendanceRecord1 = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-01',
        ]);
        $attendanceRecord2 = AttendanceRecord::factory()->create([
            'user_id' => $user->id,
            'date' => '2050-01-11',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act ・Assert put
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord1->id, $payload);
        $response->assertStatus(200);
        $this->assertDatabaseHas('attendance_records', ['date' => '2050-01-02']);

        // Act ・Assert delete
        $response = $this->deleteJson('/api/v1/attendance-records/' . $attendanceRecord2->id);
        $response->assertStatus(204);
        $this->assertDatabaseMissing('attendance_records', ['date' => '2050-01-11']);
    }

    public function test_認証一般ユーザーは他人の勤怠を更新・削除できない(): void
    {
        // Arrange
        $user = User::where('admin_status', 0)->first();
        $otherUser = User::factory()->create();
        Sanctum::actingAs($user);
        $attendanceRecord1 = AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2050-01-01',
        ]);
        $attendanceRecord2 = AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2050-01-11',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act ・Assert put
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord1->id, $payload);
        $response->assertStatus(403)
            ->assertExactJson([
                'error' => 'この操作を実行する権限がありません。',
            ]);

        // Act ・Assert delete
        $response = $this->deleteJson('/api/v1/attendance-records/' . $attendanceRecord2->id);
        $response->assertStatus(403)
            ->assertExactJson([
                'error' => 'この操作を実行する権限がありません。',
            ]);
    }

    public function test_認証管理者ユーザーは他人の勤怠を更新・削除できる(): void
    {
        // Arrange
        $adminUser = User::where('admin_status', 1)->first();
        $otherUser = User::factory()->create();
        Sanctum::actingAs($adminUser);
        $attendanceRecord1 = AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2050-01-01',
        ]);
        $attendanceRecord2 = AttendanceRecord::factory()->create([
            'user_id' => $otherUser->id,
            'date' => '2050-01-11',
        ]);
        $payload = [
            'date' => '2050-01-02',
            'clock_in' => '09:15:00',
            'clock_out' => '18:15:00',
            'comment' => 'testdata20500102',
        ];

        // Act ・Assert put
        $response = $this->putJson('/api/v1/attendance-records/' . $attendanceRecord1->id, $payload);
        $response->assertStatus(200);
        $this->assertDatabaseHas('attendance_records', ['date' => '2050-01-02']);

        // Act ・Assert delete
        $response = $this->deleteJson('/api/v1/attendance-records/' . $attendanceRecord2->id);
        $response->assertStatus(204);
        $this->assertDatabaseMissing('attendance_records', ['date' => '2050-01-11']);
    }
}
