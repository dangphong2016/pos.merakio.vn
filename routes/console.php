<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tu chua lanh trang thai ban bi ket "occupied" (hoac nguoc lai) khi mot
// request tao/thanh toan/huy don bi rot giua chung. Xem
// app/Console/Commands/ReconcileTableStatuses.php.
Schedule::command('pos:reconcile-tables')
    ->everyMinute()
    ->withoutOverlapping()
    ->runInBackground();
