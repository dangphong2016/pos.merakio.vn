<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Only admin/manager may read the staff activity journal. */
class EnsureStoreManager
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user && $user->canManageStore(), 403, 'Bạn không có quyền xem nhật ký hoạt động.');

        return $next($request);
    }
}
