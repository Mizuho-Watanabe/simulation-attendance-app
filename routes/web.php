<?php

use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AdminLoginController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AdminController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
| 
*/

Route::get('/welcome', function () {return view('welcome'); });

/*
| メール認証機能
*/
//認証メールの送信案内
Route::get('/email/verify', function () {
    return view('auth.verify-email');
    })->middleware('auth')->name('verification.notice');
//メール内リンクにアクセス
Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
    $request->fulfill();
    return redirect('/attendance'); 
    })->middleware(['auth', 'signed'])->name('verification.verify');
// 認証メールの再送信
Route::post('/email/verification-notification', function (Request $request) {
    $request->user()->sendEmailVerificationNotification();
    return back()->with('message', '確認メールを再送信しました。');
})->middleware(['auth', 'throttle:6,1'])->name('verification.send');

/*
| 各ユーザーの操作
*/
//一般ユーザー：Laravel/Fortifyを使用した認証・AttendanceContorollerで機能実装
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/attendance', [AttendanceController::class, 'clock_in']);
    Route::post('/attendance', [AttendanceController::class, 'store']);
    Route::get('/attendance/list', [AttendanceController::class, 'index']);
    Route::get('/attendance/detail/{attendance_record}', [AttendanceController::class, 'show'])->name('show');
    Route::post('/attendance/detail/{attendance_record}', [AttendanceController::class, 'applicate']);

    //修正申請のルートは一般ユーザーと管理者ユーザーで共通
    Route::get('/stamp_correction_request/list', function () {
        $user = Auth::user();
        if ($user->admin_status === '管理者') {
            return app(AdminController::class)->applicationIndex();
        }
        return app(AttendanceController::class)->applicationList();
    });

    Route::get('/attendance/report', [AttendanceController::class, 'report']);
});

//管理者ユーザー：以下のルートとAdminLoginControllerを使用してログイン
Route::get('/admin/login', [AdminLoginController::class, 'showLoginForm']);
Route::post('/admin/login', [AdminLoginController::class, 'login']);

//管理者ユーザー：CheckAdminMiddlewareにて管理者チェックおよびAdminControllerで機能実装
Route::middleware(['check.admin', 'verified'])->group(function () {
    Route::get('/admin/attendance/list', [AdminController::class, 'index']);
    Route::get('/admin/attendance/{attendance_record}', [AdminController::class, 'show']);
    Route::post('/attendance/{attendance_record}', [AdminController::class, 'update']);
    Route::get('/admin/staff/list', [AdminController::class, 'staffIndex']);
    Route::get('/admin/attendance/staff/{user}', [AdminController::class, 'staffShow']);
    Route::get('/stamp_correction_request/approve/{application}', [AdminController::class, 'applicationShow']);
    Route::post('/stamp_correction_request/approve/{application}', [AdminController::class, 'approval']);
    Route::post('/admin/logout', [AdminLoginController::class, 'logout']);
    Route::post('/export', [AdminController::class, 'export']);
});