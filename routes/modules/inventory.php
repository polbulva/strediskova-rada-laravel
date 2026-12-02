<?php

use App\Http\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:inventory')->group(function (): void {
    // krátká adresa v QR kódu na štítku položky nebo místa
    Route::get('/k/{code}', [InventoryController::class, 'code'])->where('code', '[A-Za-z0-9 _.-]{1,100}')->name('inventory.code');
});

Route::middleware('module:inventory')->prefix('inventar')->name('inventory.')->group(function (): void {
    Route::get('/', [InventoryController::class, 'index'])->name('index');
    Route::get('/stitky.csv', [InventoryController::class, 'labels'])->name('labels');
    Route::get('/{id}', [InventoryController::class, 'show'])->whereNumber('id')->name('show');
    Route::get('/misto/{id}', [InventoryController::class, 'location'])->whereNumber('id')->name('location');

    Route::middleware('module:inventory_edit')->group(function (): void {
        Route::post('/', [InventoryController::class, 'store'])->name('store');
        Route::post('/{id}', [InventoryController::class, 'update'])->whereNumber('id')->name('update');
        Route::post('/{id}/vyradit', [InventoryController::class, 'dispose'])->whereNumber('id')->name('dispose');
        Route::post('/{id}/vratit', [InventoryController::class, 'restore'])->whereNumber('id')->name('restore');
    });
});
