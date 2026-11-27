<?php

namespace App\Modules\Users\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use App\Modules\Users\Requests\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (Auth::check()) {
            return redirect()->route(Auth::user()->isKitchen() ? 'order.kitchen.index' : 'order.pos');
        }

        return view('users::auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $credentials = $request->only('username', 'password');

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            ActivityLogger::log(
                'auth.login_failed',
                'Đăng nhập thất bại với tài khoản "'.$credentials['username'].'"',
                ['meta' => ['username' => $credentials['username']]],
            );

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Tên đăng nhập hoặc mật khẩu không đúng.']);
        }

        if (! Auth::user()->is_active) {
            Auth::logout();

            return back()
                ->withInput($request->only('username'))
                ->withErrors(['username' => 'Tài khoản này đã bị khóa. Liên hệ quản lý cửa hàng.']);
        }

        $request->session()->regenerate();
        Auth::user()->forceFill(['last_login_at' => now()])->save();

        ActivityLogger::log(
            'auth.login',
            'Đăng nhập hệ thống',
            ['user' => Auth::user()],
        );

        return redirect()->intended(
            route(Auth::user()->isKitchen() ? 'order.kitchen.index' : 'order.pos')
        );
    }

    public function destroy(Request $request): RedirectResponse
    {
        $user = Auth::user();

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        if ($user) {
            ActivityLogger::log('auth.logout', 'Đăng xuất khỏi hệ thống', ['user' => $user]);
        }

        return redirect()->route('auth.login');
    }
}
