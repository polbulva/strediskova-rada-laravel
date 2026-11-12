<?php

use App\Http\Controllers\MinutesController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:minutes')->prefix('zapisy')->name('minutes.')->group(function (): void {
    Route::get('/', [MinutesController::class, 'index'])->name('index');
    Route::get('/{id}/pdf', [MinutesController::class, 'pdf'])->whereNumber('id')->name('pdf');

    Route::middleware('module:minutes_edit')->group(function (): void {
        Route::post('/', [MinutesController::class, 'store'])->name('store');
        Route::post('/{id}', [MinutesController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/{id}/smazat', [MinutesController::class, 'destroy'])->whereNumber('id')->name('destroy');
    });
});
