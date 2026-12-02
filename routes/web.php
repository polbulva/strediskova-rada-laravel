<?php

use App\Http\Controllers\DeployMigrationController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ReleaseNotesController;
use Illuminate\Support\Facades\Route;

Route::get('/', LandingController::class)->name('home');

// skautIS vrací přihlášení POSTem na adresu nastavenou u aplikace (CSRF je pro tyto adresy vypnuto).
Route::post('/', [LoginController::class, 'skautis']);
Route::post('/login', [LoginController::class, 'skautis'])->name('login');
Route::get('/login', fn () => redirect()->route('home'));
Route::post('/login/demo', [LoginController::class, 'demo'])->name('login.demo');
Route::get('/logout', [LoginController::class, 'logout'])->name('logout');

// Spuštění migrací na hostingu bez SSH, funguje jen s DEPLOY_TOKEN z .env.
Route::get('/_deploy/migrate', DeployMigrationController::class)->middleware('throttle:5,1')->name('deploy.migrate');

Route::middleware('auth.skautis')->group(function (): void {
    Route::get('/portal', PortalController::class)->name('portal');
    Route::post('/role', [LoginController::class, 'switchRole'])->name('role.switch');
    Route::get('/novinky', ReleaseNotesController::class)->name('release-notes');

    foreach (['minutes', 'schedule', 'plan', 'inventory', 'stocktaking', 'admin'] as $module) {
        if (file_exists(__DIR__."/modules/{$module}.php")) {
            require __DIR__."/modules/{$module}.php";
        }
    }
});
