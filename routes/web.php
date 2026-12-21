<?php

use Alef\AlefId\Laravel\Http\Controllers\CallbackController;
use Alef\AlefId\Laravel\Http\Controllers\LoginController;
use Alef\AlefId\Laravel\Http\Controllers\LogoutController;
use Illuminate\Support\Facades\Route;

Route::middleware(config('alef-id.routes.middleware', ['web']))
    ->prefix(config('alef-id.routes.prefix', 'alef-id'))
    ->group(function (): void {
        Route::get(config('alef-id.routes.login', '/login'), LoginController::class)
            ->middleware('throttle:'.config('alef-id.routes.throttle', '6,1'))
            ->name('alef-id.login');
        Route::get(config('alef-id.routes.callback', '/callback'), CallbackController::class)
            ->middleware('throttle:'.config('alef-id.routes.throttle', '6,1'))
            ->name('alef-id.callback');
        Route::post(config('alef-id.routes.logout', '/logout'), LogoutController::class)
            ->name('alef-id.logout');
    });
