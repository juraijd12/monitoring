<?php

use App\Http\Controllers\Admin\BoardTemplateController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\BoardController;
use App\Http\Controllers\Display\DisplayController;
use App\Http\Controllers\Display\ProbeController;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::redirect('/', '/dashboard')->name('home');

// The whiteboard. Permissions are checked per location in each request.
Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', [BoardController::class, 'show'])->name('dashboard');
    Route::put('boards/{location}', [BoardController::class, 'update'])->name('boards.update');
    Route::post('boards/{location}/publish', [BoardController::class, 'publish'])->name('boards.publish');
    Route::post('boards/{location}/restore', [BoardController::class, 'restore'])->name('boards.restore');
});

/*
|--------------------------------------------------------------------------
| Administration (administrators only)
|--------------------------------------------------------------------------
|
| Every route in this group is authorized server-side by the
| "manage-system" gate; editors receive HTTP 403.
|
*/

Route::middleware(['auth', 'can:manage-system'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::resource('locations', LocationController::class)->except(['show']);
        Route::post('locations/{location}/pin', [LocationController::class, 'regeneratePin'])->name('locations.pin.store');
        Route::delete('locations/{location}/pin', [LocationController::class, 'removePin'])->name('locations.pin.destroy');
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('categories', CategoryController::class)->except(['show']);
        Route::resource('templates', BoardTemplateController::class)->only(['store', 'destroy']);
    });

require __DIR__.'/settings.php';

/*
|--------------------------------------------------------------------------
| TV display routes
|--------------------------------------------------------------------------
|
| Read-only pages for televisions. Never place management routes here.
| A TV pairs once with its location's PIN; a long-lived cookie remembers it.
| The version check is polled by every TV, so it runs without a session.
| The probe page only reports browser capabilities for hardware testing.
|
*/

Route::get('display', [DisplayController::class, 'show'])->name('display.show');
// No CSRF check: a TV may sit on the PIN screen longer than a session lasts,
// and pairing a browser to a read-only screen is harmless.
Route::post('display', [DisplayController::class, 'pair'])
    ->middleware('throttle:10,1')
    ->withoutMiddleware(PreventRequestForgery::class)
    ->name('display.pair');
Route::get('display/version', [DisplayController::class, 'version'])
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, EnsureUserIsActive::class, HandleInertiaRequests::class])
    ->name('display.version');
Route::get('display/probe', ProbeController::class)->name('display.probe');
