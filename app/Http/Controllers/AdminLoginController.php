<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdminLoginController extends Controller
{
    //管理者用ログインページの表示
    public function showLoginForm(){
        return view('admin.admin-login');
        }

    //管理者用ログインページのログイン機能
    public function login(Request $request)
    {
        //認証
        $credentials = $request->validate([
        'email' => ['required', 'email'],
        'password' => ['required'],
    ], [
        'email.required' => 'メールアドレスを入力してください',
        'password.required' => 'パスワードを入力してください',
    ]);

        if (Auth::attempt($credentials)) {
            if (Auth::user()->admin_status === '管理者') {
                $request->session()->regenerate();
                return redirect('/admin/attendance/list');
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors([
                    'email' => 'ログイン情報が登録されていません',
                ]);
        }

        return back()
        ->withInput($request->only('email'))
        ->withErrors([
            'email' => 'ログイン情報が登録されていません',
        ]);
    }

    public function logout(Request $request)
    {
        Auth::logout();

        // セッションの再生成
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        // ログアウト後の行き先を指定してリダイレクト
        return redirect('/admin/login');
    }
}
