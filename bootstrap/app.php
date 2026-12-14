<?php

use App\Http\Middleware\DebugbarGate;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureStoreManager;
use App\Http\Middleware\IdempotentRequest;
use App\Http\Middleware\LogStaffActivity;
use App\Http\Middleware\RestrictKitchenDevice;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Production is behind Cloudflare (proxied): trust the Cloudflare
        // edge ranges so $request->ip() returns the real client IP from
        // X-Forwarded-For / CF-Connecting-IP instead of the edge IP.
        // Local dev (no proxy) is unaffected: REMOTE_ADDR is never in
        // these ranges, so forwarded headers from clients are ignored.
        // Override with TRUSTED_PROXIES in .env (comma-separated) if the
        // deployment topology ever changes.
        // NOTE: config() is not bound yet while this callback runs during
        // bootstrap, so the range list is loaded straight from the file.
        $cloudflareRanges = require __DIR__.'/../config/cloudflare.php';
        $trustedProxies = env('TRUSTED_PROXIES') ?: ($cloudflareRanges['ip_ranges'] ?? []);
        if (is_string($trustedProxies)) {
            $trustedProxies = explode(',', $trustedProxies);
        }

        $middleware->trustProxies(
            at: array_values(array_filter(array_map('trim', $trustedProxies))),
            // Cloudflare sends the client IP in both X-Forwarded-For and
            // CF-Connecting-IP; Symfony has no CF-Connecting-IP bit, and
            // X-Forwarded-For carries the same client IP, so trust that.
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO
                | Request::HEADER_X_FORWARDED_PREFIX,
        );

        $middleware->redirectGuestsTo(fn () => route('auth.login'));
        $middleware->redirectUsersTo(
            fn (Request $request) => route(
                $request->user()?->isKitchen() ? 'order.kitchen.index' : 'order.pos'
            ),
        );

        // Safety net for the staff activity journal: catches any mutating
        // request that a controller did not instrument explicitly.
        $middleware->web(append: [
            // Phải đứng trước LogStaffActivity: replay trong hàng đợi offline
            // trả cache ngay, không ghi nhật ký hoạt động lần hai.
            IdempotentRequest::class,
            RestrictKitchenDevice::class,
            LogStaffActivity::class,
            // Bật Debugbar trên production chỉ cho IP + admin được cấu hình
            // (DEBUGBAR_FORCE_ALLOW_ENABLE + DEBUGBAR_ALLOW_IPS).
            DebugbarGate::class,
        ]);

        $middleware->alias([
            'store.manager' => EnsureStoreManager::class,
            'admin.only' => EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
