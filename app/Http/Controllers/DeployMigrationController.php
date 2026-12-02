<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Artisan;
use Throwable;

/**
 * Spustí databázové migrace přes web, protože hosting nemá SSH.
 *
 * Adresa funguje jen tehdy, když je v .env vyplněný DEPLOY_TOKEN a požadavek nese stejný token;
 * jinak se tváří jako neexistující stránka.
 */
class DeployMigrationController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $expectedToken = (string) config('strediskova.deploy_token');

        abort_if($expectedToken === '' || ! hash_equals($expectedToken, (string) $request->query('token')), 404);

        try {
            $exitCode = Artisan::call('migrate', ['--force' => true]);
            $output = Artisan::output();
        } catch (Throwable $exception) {
            report($exception);
            $exitCode = 1;
            $output = 'Migrace selhala: '.$exception->getMessage();
        }

        return response($output, $exitCode === 0 ? 200 : 500)
            ->header('Content-Type', 'text/plain; charset=UTF-8');
    }
}
