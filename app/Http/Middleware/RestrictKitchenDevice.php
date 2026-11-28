<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kitchen devices only see the kitchen screen.
 *
 * The `kitchen` role exists for a tablet standing at the bar: it may open the
 * KDS, print tickets/labels and change its own profile, and nothing else.
 * Fail-closed: a route that is not explicitly whitelisted is refused, so a new
 * POS screen added later cannot leak prices or revenue to the kitchen.
 */
class RestrictKitchenDevice
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isKitchen()) {
            return $next($request);
        }

        $name = (string) ($request->route()?->getName() ?? '');

        if ($this->allowed($name)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->ajax()) {
            abort(403, 'Tài khoản bếp chỉ được dùng màn hình pha chế.');
        }

        return redirect()
            ->route('order.kitchen.index')
            ->with('kitchen_restricted', true);
    }

    private function allowed(string $name): bool
    {
        if ($name === '') {
            return false;
        }

        if ($name === 'auth.logout' || $name === 'auth.login' || $name === 'auth.login.store') {
            return true;
        }

        return str_starts_with($name, 'profile.')
            || str_starts_with($name, 'order.kitchen.')
            // Trang tồn kho nhanh chỉ đọc, không có giá/doanh thu: cho bếp xem
            // để biết còn nguyên liệu hay không. Trang quản trị kho vẫn khóa admin.
            || $name === 'stock.overview';
    }
}
