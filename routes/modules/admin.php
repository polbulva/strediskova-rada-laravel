<?php

use App\Http\Controllers\AdminController;
use Illuminate\Support\Facades\Route;

Route::middleware('module:admin')->prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/', [AdminController::class, 'index'])->name('index');
    Route::post('/opravneni', [AdminController::class, 'savePermissions'])->name('permissions.save');
    Route::post('/role-skautis', [AdminController::class, 'syncRoles'])->name('roles.sync');
    Route::post('/filtr-roli', [AdminController::class, 'saveRoleFilter'])->name('roles.filter');
    Route::post('/clenove-rady/role', [AdminController::class, 'saveCouncilRoles'])->name('council-roles.save');
    Route::post('/clenove-rady', [AdminController::class, 'syncMembers'])->name('members.sync');
    Route::post('/funkce', [AdminController::class, 'syncFunctions'])->name('functions.sync');
    Route::post('/skautis', [AdminController::class, 'saveSettings'])->name('settings.save');
    Route::post('/kalendar', [AdminController::class, 'saveCalendar'])->name('calendar.save');
    Route::post('/kalendar-planu', [AdminController::class, 'savePlanCalendar'])->name('plan-calendar.save');
    Route::post('/ciselniky', [AdminController::class, 'saveLookups'])->name('lookups.save');
    Route::post('/osnova', [AdminController::class, 'saveAgenda'])->name('agenda.save');
    Route::post('/logo', [AdminController::class, 'storeLogo'])->name('logo.store');
    Route::delete('/logo', [AdminController::class, 'destroyLogo'])->name('logo.destroy');
});
