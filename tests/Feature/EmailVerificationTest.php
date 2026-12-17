<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;
use Illuminate\Support\Facades\URL;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;
    
    /**
     * メール認証
     */
    public function test_会員登録後、認証メールが送信される():void
    {
        // Arrange ・　Act
        Notification::fake();
        $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $user = User::where('email', 'test1@example.com')->firstOrFail();

        // Assert
        Notification::assertSentTo(
            $user,
            VerifyEmail::class,
        );
    }

    public function test_メール認証誘導画面からメール認証サイトに遷移できる():void
    {
        // Arrange
        Notification::fake();
        $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $user = User::where('email', 'test1@example.com')->firstOrFail();

        //Act
        $response = $this->actingAs($user)->get('/email/verify');

        // Assert
        $response->assertStatus(200);
        $response->assertSee('http://localhost:8025');
    }

    public function test_メール認証が完了すると、勤怠登録画面に遷移する():void
    {
        // Arrange
        Notification::fake();
        $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $user = User::where('email', 'test1@example.com')->firstOrFail();

        $verificationUrl = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(60),
            [
                'id' => $user->id,
                'hash' => sha1($user->getEmailForVerification()),
            ]
        );

        //Act
        $response = $this->actingAs($user)->get($verificationUrl);

        // Assert
        $response->assertRedirect('/attendance');
    }
}
