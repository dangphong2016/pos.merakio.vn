<?php

namespace App\Modules\Users\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'username' => mb_strtolower(trim((string) $this->input('username'))),
            'email' => $this->filled('email') ? mb_strtolower(trim((string) $this->input('email'))) : null,
            'is_active' => $this->boolean('is_active'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $account = $this->route('user');
        $accountId = $account instanceof User ? (int) $account->getKey() : (int) ($account ?: 0);

        return [
            'name' => ['required', 'string', 'max:100'],
            // Username chỉ khai báo lúc tạo; khi sửa (update) không validate/không ghi đè —
            // controller luôn giữ nguyên username gốc kể cả khi bị gửi tay.
            'username' => $accountId > 0
                ? ['nullable', 'string']
                : [
                    'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9._-]+$/',
                    // Tài khoản đã lưu trữ vẫn giữ chỗ username để không trùng danh tính.
                    Rule::unique('users', 'username')->ignore($accountId),
                ],
            'email' => [
                'nullable', 'string', 'email:filter', 'max:150',
                Rule::unique('users', 'email')->ignore($accountId),
            ],
            'role' => ['required', 'string', Rule::in(array_keys(User::ROLES))],
            'is_active' => ['boolean'],
            'password' => [
                $accountId > 0 ? 'nullable' : 'required',
                'string',
                'confirmed',
                Password::min(6)->max(72),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Vui lòng nhập tên hiển thị.',
            'name.max' => 'Tên hiển thị tối đa 100 ký tự.',
            'username.required' => 'Vui lòng nhập tên đăng nhập.',
            'username.min' => 'Tên đăng nhập phải có ít nhất 3 ký tự.',
            'username.max' => 'Tên đăng nhập tối đa 50 ký tự.',
            'username.regex' => 'Tên đăng nhập chỉ gồm chữ thường không dấu, số và các ký tự . _ -',
            'username.unique' => 'Tên đăng nhập này đã có tài khoản dùng (kể cả tài khoản đã lưu trữ).',
            'email.email' => 'Email không hợp lệ.',
            'email.unique' => 'Email này đã được dùng cho tài khoản khác.',
            'role.required' => 'Vui lòng chọn vai trò.',
            'role.in' => 'Vai trò không hợp lệ.',
            'password.required' => 'Vui lòng đặt mật khẩu cho tài khoản mới.',
            'password.confirmed' => 'Xác nhận mật khẩu không khớp.',
            'password.min' => 'Mật khẩu phải có ít nhất 6 ký tự.',
            'password.max' => 'Mật khẩu tối đa 72 ký tự.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'tên hiển thị',
            'username' => 'tên đăng nhập',
            'email' => 'email',
            'role' => 'vai trò',
            'password' => 'mật khẩu',
        ];
    }
}
