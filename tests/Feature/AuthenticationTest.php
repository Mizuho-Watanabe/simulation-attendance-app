<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    /**
    * 会員登録機能
    */
    public function test_会員登録画面を表示できる(): void
    {
        // Act
        $response = $this->get(route('register'));

        // Assert
        $response->assertStatus(200);
    }

    public function test_名前が未入力の場合会員登録できない():void
    {
        // Act
        $response = $this->post(route('register'), [
            'name' => '',
            'email' => 'test1@example.com',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'name' => 'お名前を入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_メアドが未入力の場合会員登録できない():void
    {
        // Act
        $response = $this->post(route('register'), [
            'name' => 'test1',
            'email' => '',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_パスワードが8文字未満の場合会員登録できない():void
    {
        // Act
        $response = $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => 'test1',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'password' => 'パスワードは8文字以上で入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_パスワードが一致しない場合会員登録できない():void
    {
        // Act
        $response = $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password456',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'password' => 'パスワードと一致しません',
        ]);
        $this->assertGuest();
    }

    public function test_パスワードが未入力の場合会員登録できない():void
    {
        // Act
        $response = $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => '',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_フォームに内容が入力されていればデータが正常に保存される():void
    {
        // Act
        $response = $this->post(route('register'), [
            'name' => 'test1',
            'email' => 'test1@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        // Assert
        $this->assertDatabaseHas('users', [
            'name' => 'test1',
        ]);
        $response->assertRedirect('/attendance');
    }

    /**
    * 一般ユーザー用ログイン機能
    */
    public function test_ログイン画面を表示できる(): void
    {
        // Act
        $response = $this->get(route('login'));

        // Assert
        $response->assertStatus(200);
    }

    public function test_正しい認証情報でログインできる(): void
    {
        // Arrange
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        // Act
        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        // Assert
        $response->assertRedirect('/attendance');
        $this->assertAuthenticatedAs($user);
    }

    public function test_メアドが未入力の場合ログインできない(): void
    {
        // Arrange
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        // Act
        $response = $this->post(route('login'), [
            'email' => '',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_パスワードが未入力の場合ログインできない(): void
    {
        // Arrange
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
        ]);

        // Act
        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => '',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_登録内容と一致しない場合ログインできない(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'test1@example.com',
            'password' => bcrypt('password123'),
        ]);

        // Act
        $response = $this->post(route('login'), [
            'email' => 'test2@example.com',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);
        $this->assertGuest();
    }

    /**
    * 管理者用ログイン機能
    */
    public function test_管理者用ログイン画面を表示できる(): void
    {
        // Act
        $response = $this->get('/admin/login');

        // Assert
        $response->assertStatus(200);
    }

    public function test_正しい認証情報で管理者ログインできる(): void
    {
        // Arrange
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
            'admin_status' => '1',
        ]);

        // Act
        $response = $this->post('admin/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        // Assert
        $response->assertRedirect('admin/attendance/list');
        $this->assertAuthenticatedAs($user);
    }

    public function test_メアドが入力されていないと管理者ログインできない(): void
    {
        // Arrange
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
            'admin_status' => '1',
        ]);

        // Act
        $response = $this->post('admin/login', [
            'email' => '',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'email' => 'メールアドレスを入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_パスワードが入力されていないと管理者ログインできない(): void
    {
        // Arrange
        $user = User::factory()->create([
            'password' => bcrypt('password123'),
            'admin_status' => '1',
        ]);

        // Act
        $response = $this->post('admin/login', [
            'email' => $user->email,
            'password' => '',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'password' => 'パスワードを入力してください',
        ]);
        $this->assertGuest();
    }

    public function test_登録内容と一致しない場合管理者ログインできない(): void
    {
        // Arrange
        $user = User::factory()->create([
            'email' => 'test1@example.com',
            'password' => bcrypt('password123'),
            'admin_status' => '1',
        ]);

        // Act
        $response = $this->post('admin/login', [
            'email' => 'test2@example.com',
            'password' => 'password123',
        ]);

        // Assert
        $response->assertSessionHasErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);
        $this->assertGuest();
    }
}
