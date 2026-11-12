<?php

namespace App\Http\Controllers;

use App\Services\Skautis;
use App\Services\SkautisClient;
use App\Support\Access;
use App\Support\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Throwable;

class LoginController extends Controller
{
    /** Návrat ze skautISu: token se vždy ověří přímo ve skautISu. */
    public function skautis(Request $request): RedirectResponse
    {
        try {
            $login = SkautisClient::parseLoginData($request->post());
            $identity = Skautis::identity($login);
            $user = $identity + ['type' => 'skautis', 'token' => $login['token']];

            try {
                foreach ($user['roles'] ?: [$user] as $knownRole) {
                    Access::rememberRole($knownRole['role_key'], $knownRole['role_name']);
                }
            } catch (Throwable) {
                // evidence rolí je jen pomůcka pro administraci
            }

            $this->loginUser($request, $user);

            return redirect()->route('portal');
        } catch (RuntimeException $exception) {
            return $this->failed('Přihlášení přes skautIS se nezdařilo. '.$exception->getMessage());
        }
    }

    /** Testovací vstup bez skautISu (jen když je výslovně zapnut). */
    public function demo(Request $request): RedirectResponse
    {
        if (empty(AppSettings::get('demo_login'))) {
            return $this->failed('Testovací vstup není povolen.');
        }
        $options = Access::demoRoleOptions();
        $role = (string) $request->input('role', '');
        if (! isset($options[$role])) {
            return $this->failed('Neznámá testovací role.');
        }
        $this->loginUser($request, Access::demoUser($role, $options));

        return redirect()->route('portal');
    }

    public function logout(Request $request): RedirectResponse
    {
        $user = Access::user();
        $target = route('home');
        if ($user && $user['type'] === 'skautis' && $user['token'] !== '' && Skautis::configured()) {
            $target = Skautis::client()->logoutUrl($user['token']);
        }

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->away($target);
    }

    public function switchRole(Request $request): RedirectResponse
    {
        $user = Access::user();
        $roles = (array) ($user['roles'] ?? []);
        $choice = $roles[(int) $request->input('role', -1)] ?? null;
        if (is_array($choice)) {
            $request->session()->put('user', array_merge($user, [
                'role_key' => $choice['role_key'],
                'role_name' => $choice['role_name'],
                'unit_id' => $choice['unit_id'],
                'unit_name' => $choice['unit_name'],
                'unit_number' => $choice['unit_number'],
            ]));
            try {
                Access::rememberRole($choice['role_key'], $choice['role_name']);
            } catch (Throwable) {
                // evidence rolí je jen pomůcka pro administraci
            }
        }

        // akce dané rolí nemusí být dostupné, proto se vždy vracíme na rozcestník
        return redirect()->route('portal');
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('home')->with('flash', ['message' => $message, 'type' => 'error']);
    }

    /**
     * @param  array<string, mixed>  $user
     */
    private function loginUser(Request $request, array $user): void
    {
        $request->session()->regenerate();
        $request->session()->put('user', $user);
    }
}
