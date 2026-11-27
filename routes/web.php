<?php

use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect()->route(
    auth()->user()?->isKitchen() ? 'order.kitchen.index' : 'order.pos'
));
