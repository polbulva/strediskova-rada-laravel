<?php

use App\Http\Controllers\StocktakingController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:stocktaking')->prefix('inventarizace')->name('stocktaking.')->group(function (): void {
    Route::get('/', [StocktakingController::class, 'index'])->name('index');
    Route::post('/', [StocktakingController::class, 'store'])->name('store');
    Route::get('/{id}', [StocktakingController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/{id}/vysledky', [StocktakingController::class, 'results'])->whereNumber('id')->name('results');
    Route::post('/{id}/sken', [StocktakingController::class, 'scan'])->whereNumber('id')->name('scan');
    Route::post('/{id}/sken/{scan}/presunout', [StocktakingController::class, 'move'])->whereNumber(['id', 'scan'])->name('move');
    Route::get('/{id}/stitky.csv', [StocktakingController::class, 'labels'])->whereNumber('id')->name('labels');
    Route::post('/{id}/potvrdit', [StocktakingController::class, 'confirm'])->whereNumber('id')->name('confirm');
    Route::post('/{id}/uzavrit', [StocktakingController::class, 'close'])->whereNumber('id')->name('close');
});
