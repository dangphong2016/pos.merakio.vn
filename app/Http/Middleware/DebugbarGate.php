<?php

namespace App\Http\Middleware;

use Fruitcake\LaravelDebugbar\Facades\Debugbar;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cho phép Debugbar chạy trên môi trường công khai (production) nhưng chỉ với
 * request đến từ IP trong danh sách cho phép VÀ đang đăng nhập bằng tài khoản admin.
 *
 * Chỉ hoạt động khi bật DEBUGBAR_FORCE_ALLOW_ENABLE=true; ở local/dev middleware
 * không làm gì để giữ hành vi mặc định của package.
 */
class DebugbarGate
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! class_exists(Debugbar::class)) {
            return $next($request);
        }

        if (! filter_var(config('debugbar.force_allow_enable', false), FILTER_VALIDATE_BOOL)) {
            return $next($request);
        }

        $allowed = array_filter(array_map(
            'trim',
            preg_split('/[\s,]+/', (string) config('debugbar.allow_ips', '')) ?: [],
        ));

        $user = $request->user();
        $allowedRequest = $allowed !== []
            && in_array($request->ip(), $allowed, true)
            && $user !== null
            && $user->isAdmin();

        $allowedRequest ? Debugbar::enable() : Debugbar::disable();

        return $next($request);
    }
}
