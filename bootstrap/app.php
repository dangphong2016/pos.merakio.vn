<?php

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
