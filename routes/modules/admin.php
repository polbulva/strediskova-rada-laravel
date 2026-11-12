<?php

use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:admin')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::post('/opravneni', [AdminController::class, 'savePermissions'])->name('permissions.save');
    Route::post('/skautis', [AdminController::class, 'saveSettings'])->name('settings.save');
    Route::post('/kalendar', [AdminController::class, 'saveCalendar'])->name('calendar.save');
    Route::post('/kalendar-planu', [AdminController::class, 'savePlanCalendar'])->name('plan-calendar.save');
    Route::post('/ciselniky', [AdminController::class, 'saveLookups'])->name('lookups.save');
    Route::post('/osnova', [AdminController::class, 'saveAgenda'])->name('agenda.save');
    Route::post('/logo', [AdminController::class, 'storeLogo'])->name('logo.store');
    Route::delete('/logo', [AdminController::class, 'destroyLogo'])->name('logo.destroy');
});
