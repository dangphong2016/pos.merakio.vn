<?php

namespace App\Http\Middleware;

use App\Modules\Audit\Support\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Safety net: every mutating, authenticated request that was not instrumented
 * explicitly in a controller still leaves a journal row.
 *
 * Controllers write rich, human readable entries; this middleware only fills
 * the gaps, so adding a new feature later cannot silently escape the journal.
 */
class LogStaffActivity
{
    /** Routes that already log themselves with full business context. */
    private const HANDLED_ROUTES = [
        'auth.login.store',
        'auth.logout',
        'order.table.open',
        'order.takeaway.store',
        'order.items.store',
        'order.items.update',
        'order.items.destroy',
        'order.discount',
        'order.note',
        'order.transfer',
        'order.confirm',
        'order.checkout',
        'order.cancel',
        'order.kitchen.item',
    ];

    /** Fallback labels by route name (for future routes not yet instrumented). */
    private const ROUTE_LABELS = [
        'order.takeaway.store' => 'Tạo đơn mang về',
        'order.table.open' => 'Mở bàn',
        'order.items.store' => 'Thêm món',
        'order.items.update' => 'Sửa món',
        'order.items.destroy' => 'Xóa món',
        'order.discount' => 'Áp dụng giảm giá',
        'order.note' => 'Cập nhật thông tin đơn',
        'order.transfer' => 'Chuyển bàn',
        'order.confirm' => 'Gửi bếp',
        'order.checkout' => 'Thanh toán',
        'order.cancel' => 'Hủy đơn',
        'order.kitchen.item' => 'Cập nhật trạng thái món',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        try {
            $this->recordIfNeeded($request, $response);
        } catch (Throwable $e) {
            report($e);
        }

        return $response;
    }

    private function recordIfNeeded(Request $request, Response $response): void
    {
        if ($request->isMethodSafe() || $response->getStatusCode() >= 400) {
            return;
        }

        $user = $request->user();
        if (! $user) {
            return;
        }

        $route = $request->route();
        $name = $route?->getName();

        if ($name && in_array($name, self::HANDLED_ROUTES, true)) {
            return;
        }

        if ($name && str_starts_with($name, 'admin.activity.')) {
            return;
        }

        if (ActivityLogger::loggedThisRequest()) {
            return;
        }

        $label = $name ? (self::ROUTE_LABELS[$name] ?? null) : null;

        ActivityLogger::log(
            'system.request',
            $label
                ? $label.' ('.$request->method().' '.$request->path().')'
                : $request->method().' '.$request->path(),
            [
                'meta' => array_filter([
                    'route' => $name,
                    'method' => $request->method(),
                    'path' => $request->path(),
                ]),
                'dedupe' => 2,
            ],
        );
    }
}
