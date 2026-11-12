<?php

use App\Http\Controllers\PlanController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:plan')->group(function (): void {
    Route::get('/plan', [PlanController::class, 'index'])->name('plan.index');
    Route::get('/plan/pdf', [PlanController::class, 'pdf'])->name('plan.pdf');
});

Route::middleware('module:plan_edit')->group(function (): void {
    Route::post('/plan/events', [PlanController::class, 'storeEvent'])->name('plan.events.store');
    Route::post('/plan/events/delete', [PlanController::class, 'destroyEvents'])->name('plan.events.destroyMany');
    Route::put('/plan/events/{event}', [PlanController::class, 'updateEvent'])->whereNumber('event')->name('plan.events.update');
    Route::delete('/plan/events/{event}', [PlanController::class, 'destroyEvent'])->whereNumber('event')->name('plan.events.destroy');
    Route::post('/plan/breaks', [PlanController::class, 'storeBreak'])->name('plan.breaks.store');
    Route::delete('/plan/breaks/{break}', [PlanController::class, 'destroyBreak'])->whereNumber('break')->name('plan.breaks.destroy');
    Route::post('/plan/sync', [PlanController::class, 'sync'])->name('plan.sync');
});
