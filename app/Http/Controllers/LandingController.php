<?php

namespace App\Http\Controllers;

use App\Services\Skautis;
use App\Support\Access;
use App\Support\AppSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Throwable;

class LandingController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $next = LoginController::safeReturnPath($request->query('next'));
        if (Access::user()) {
            return $next !== null ? redirect($next) : redirect()->route('portal');
        }

        $loginUrl = null;
        $loginProblem = '';
        try {
            if (Skautis::configured()) {
                // skautIS vrací přihlášení POSTem z jiné domény, kdy prohlížeč neposílá cookie session; cíl proto nese návratová adresa
                $loginUrl = Skautis::client()->loginUrl(route('login', $next !== null ? ['next' => $next] : []));
            } else {
                $loginProblem = 'Přihlášení přes skautIS zatím není nastaveno (chybí ID aplikace nebo PHP rozšíření SOAP).';
            }
        } catch (Throwable $exception) {
            $loginProblem = $exception->getMessage();
        }

        $demoEnabled = ! empty(AppSettings::get('demo_login'));

        return view('landing', [
            'loginUrl' => $loginUrl,
            'loginProblem' => $loginProblem,
            'demoEnabled' => $demoEnabled,
            'demoRoles' => $demoEnabled ? Access::demoRoleOptions() : [],
            'next' => $next,
        ]);
    }
}
