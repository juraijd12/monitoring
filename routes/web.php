<?php

use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\LocationController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Display\ProbeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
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
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::resource('categories', CategoryController::class)->except(['show']);
    });

require __DIR__.'/settings.php';

/*
|--------------------------------------------------------------------------
| TV display routes
|--------------------------------------------------------------------------
|
| Read-only pages for televisions. Never place management routes here.
| The probe page only reports browser capabilities for hardware testing.
|
*/

Route::get('display/probe', ProbeController::class)->name('display.probe');
