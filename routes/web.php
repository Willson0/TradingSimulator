<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\FastController;
use App\Http\Controllers\SimulatorController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'app')->name('login')->block(90, 15);
if (config('fast.enabled')) {
    Route::prefix('api')->controller(FastController::class)->group(function (): void {
        Route::post('validate', 'validateToken')->block(90, 15);
        Route::post('login', 'login')->middleware('throttle:10,1')->block(90, 15);
        foreach (['refresh', 'logout', 'run'] as $action) {
            Route::post($action, $action)->block(90, 15);
        }
        Route::get('depth', 'depth')->block(90, 15);
        Route::get('me', 'me')->block(90, 15);
        Route::match(['GET', 'POST'], 'market', 'market')->middleware('throttle:300,1')->block(90, 15);
        Route::match(['GET', 'POST', 'PUT', 'DELETE'], 'indicators/{id?}/{sub?}', 'indicators')->where('sub', 'versions')->block(90, 15);
        Route::get('jobs/{id}', 'job')->block(90, 15);
    });

    return;
}
Route::view('/reset/{token}', 'app')->name('password.reset');
Route::get('/yandex', [AccountController::class, 'yandex'])->middleware('guest')->name('yandex');
Route::prefix('api')->group(function (): void {
    Route::middleware('throttle:10,1')->group(function (): void {
        foreach (['login', 'forgot', 'reset'] as $action) {
            Route::post($action, [AccountController::class, $action])->middleware('guest');
        }
    });
    Route::middleware('auth')->group(function (): void {
        Route::post('logout', [AccountController::class, 'logout']);
        Route::get('market', [SimulatorController::class, 'index']);
        Route::post('market', [SimulatorController::class, 'update'])->middleware('throttle:300,1');
    });
});
