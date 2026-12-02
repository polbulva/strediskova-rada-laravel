<?php

namespace App\Providers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /**
         * Zpráva pro uživatele po přesměrování (zobrazí ji partials/flash): redirect()->route(...)->withFlash('Uloženo.').
         * Typ je 'success' nebo 'error'.
         */
        RedirectResponse::macro('withFlash', function (string $message, string $type = 'success'): RedirectResponse {
            /** @var RedirectResponse $this */
            return $this->with('flash', ['message' => $message, 'type' => $type]);
        });
    }
}
