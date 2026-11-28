<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Chống áp dụng trùng thao tác POS khi client gửi lại request đã xếp hàng offline.
 *
 * Client (xem public/assets/js/offline-queue.js) gắn header X-Idempotency-Key
 * cho mọi thao tác ghi trong hàng đợi IndexedDB. Nếu mất mạng giữa lúc server
 * đã xử lý nhưng chưa trả về, lần gửi lại sẽ nhận đúng response cũ thay vì
 * thêm/sửa dữ liệu lần hai.
 */
class IdempotentRequest
{
    private const TTL_MINUTES = 30;

    public function handle(Request $request, Closure $next): Response
    {
        $key = (string) $request->header('X-Idempotency-Key', '');

        if ($key === '' || ! in_array($request->method(), ['POST', 'PATCH', 'PUT', 'DELETE'], true)) {
            return $next($request);
        }

        $cacheKey = 'pos-idem:'.($request->user()?->getAuthIdentifier() ?? 'guest').':'
            .sha1($request->method().'|'.$request->path().'|'.$key);

        try {
            $cached = Cache::get($cacheKey);
        } catch (\Throwable $e) {
            $cached = null;
        }

        if (is_array($cached) && array_key_exists('status', $cached)) {
            return response()->json($cached['body'], (int) $cached['status'])
                ->header('X-Idempotent-Replay', '1');
        }

        $response = $next($request);

        $status = $response->getStatusCode();
        $contentType = (string) $response->headers->get('Content-Type', '');

        if ($status < 500
            && ! in_array($status, [419, 401], true)
            && str_contains($contentType, 'application/json')) {
            $content = $response->getContent();
            $decoded = is_string($content) ? json_decode($content, true) : null;

            if (is_array($decoded)) {
                try {
                    Cache::put($cacheKey, ['status' => $status, 'body' => $decoded], now()->addMinutes(self::TTL_MINUTES));
                } catch (\Throwable $e) {
                    // Cache loi khong duoc lam hong thao tac POS.
                }
            }
        }

        return $response;
    }
}
