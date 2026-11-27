<?php

namespace App\Providers;

use App\Modules\Order\Models\Order;
use App\Modules\Order\Policies\OrderPolicy;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        // Một kiểu phân trang duy nhất cho toàn bộ module (xem resources/views/pagination).
        Paginator::defaultView('pagination.pos');
        Paginator::defaultSimpleView('pagination.pos-simple');

        // Model Order nằm trong module nên Laravel không tự dò được policy.
        Gate::policy(Order::class, OrderPolicy::class);
    }
}
