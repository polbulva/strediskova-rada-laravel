<?php

use App\Http\Controllers\ScheduleController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:schedule')->group(function (): void {
    Route::get('/rozpis', [ScheduleController::class, 'index'])->name('schedule.index');
    Route::post('/rozpis', [ScheduleController::class, 'store'])->name('schedule.store');
});
