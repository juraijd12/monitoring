<?php

use App\Http\Controllers\Display\ProbeController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::middleware(['auth'])->group(function () {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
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
