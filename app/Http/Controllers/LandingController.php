<?php

namespace App\Http\Controllers;

use App\Services\Skautis;
use App\Support\Access;
use App\Support\AppSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Throwable;

class LandingController extends Controller
{
    public function __invoke(): View|RedirectResponse
    {
        if (Access::user()) {
            return redirect()->route('portal');
        }

        $loginUrl = null;
        $loginProblem = '';
        try {
            if (Skautis::configured()) {
                $loginUrl = Skautis::client()->loginUrl(route('login'));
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
        ]);
    }
}
