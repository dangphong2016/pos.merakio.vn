<?php

namespace App\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Registers every folder inside app/Modules as a self-contained module:
 * views (namespace = snake_case module name) and web routes.
 */
class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $basePath = app_path('Modules');

        if (! is_dir($basePath)) {
            return;
        }

        foreach (glob($basePath.'/*', GLOB_ONLYDIR) ?: [] as $modulePath) {
            $module = basename($modulePath);

            $viewsPath = $modulePath.DIRECTORY_SEPARATOR.'Views';
            if (is_dir($viewsPath)) {
                $this->loadViewsFrom($viewsPath, Str::snake($module));
            }

            $routesPath = $modulePath.DIRECTORY_SEPARATOR.'Routes'.DIRECTORY_SEPARATOR.'web.php';
            if (is_file($routesPath)) {
                Route::middleware('web')->group($routesPath);
            }
        }

        // Cấu hình do admin lưu trong /admin/settings ghi đè config('pos.*'),
        // config('loyalty.*')… để code cũ nhận giá trị mới mà không cần sửa.
        try {
            \App\Modules\Setting\Support\Settings::applyToConfig();
        } catch (\Throwable $e) {
            // Lần cài đầu / chưa migrate: bỏ qua, dùng giá trị mặc định.
        }
    }
}
