<?php

namespace App\Modules\Users\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Support\ActivityLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    /**
     * Đổi tên hiển thị của chính người đang đăng nhập.
     */
    public function updateName(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validateWithBag('profile', [
            'name' => ['required', 'string', 'max:100'],
        ], [
            'name.required' => 'Vui lòng nhập tên hiển thị.',
            'name.max' => 'Tên hiển thị tối đa 100 ký tự.',
        ]);

        $user->forceFill([
            'name' => trim($data['name']),
        ])->save();

        ActivityLogger::log(
            'auth.profile_name',
            'Cập nhật tên hiển thị thành "'.$user->name.'"',
            ['user' => $user, 'meta' => ['username' => $user->username]],
        );
        return back()->with('profile_status', 'Đã cập nhật thông tin tài khoản.');
    }

    /**
     * Đổi mật khẩu: phải nhập đúng mật khẩu hiện tại.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $user = $request->user();

        $request->validateWithBag('profile', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'min:6', 'max:255', 'confirmed'],
        ], [
            'current_password.required' => 'Vui lòng nhập mật khẩu hiện tại.',
            'current_password.current_password' => 'Mật khẩu hiện tại không đúng.',
            'password.required' => 'Vui lòng nhập mật khẩu mới.',
            'password.min' => 'Mật khẩu mới phải có ít nhất 6 ký tự.',
            'password.confirmed' => 'Xác nhận mật khẩu mới không khớp.',
        ]);

        // Model User cast 'password' => 'hashed' nên gán trực tiếp là đủ.
        $user->forceFill(['password' => $request->string('password')->toString()])->save();

        // Tạo lại session để đăng xuất các thiết bị khác đang dùng mật khẩu cũ.
        $request->session()->regenerate();

        ActivityLogger::log(
            'auth.profile_password',
            'Đổi mật khẩu đăng nhập',
            ['user' => $user],
        );

        return back()->with('profile_status', 'Đã đổi mật khẩu. Hãy dùng mật khẩu mới cho lần đăng nhập sau.');
    }
}
