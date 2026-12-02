<?php

namespace App\Http\Controllers;

use App\Services\Skautis;
use App\Services\SkautisClient;
use App\Support\Access;
use App\Support\AppSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use RuntimeException;

class LoginController extends Controller
{
    /** Návrat ze skautISu: token se vždy ověří přímo ve skautISu. */
    public function skautis(Request $request): RedirectResponse
    {
        try {
            $login = SkautisClient::parseLoginData($request->post());
            $identity = Skautis::identity($login);
            $user = $identity + ['type' => 'skautis', 'token' => $login['token']];

            $this->loginUser($request, $user);

            return $this->afterLogin($request);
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

        return $this->afterLogin($request);
    }

    /** Cesta, kam se po přihlášení vrátit; jen adresa v této aplikaci (začíná jedním lomítkem). */
    public static function safeReturnPath(mixed $path): ?string
    {
        $path = is_string($path) ? trim($path) : '';
        if ($path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//') || str_contains($path, '\\') || preg_match('/[\x00-\x1F]/', $path)) {
            return null;
        }

        return $path;
    }

    private function afterLogin(Request $request): RedirectResponse
    {
        $next = self::safeReturnPath($request->query('next', $request->input('next')));

        return $next !== null ? redirect($next) : redirect()->route('portal');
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
        }

        // akce dané rolí nemusí být dostupné, proto se vždy vracíme na rozcestník
        return redirect()->route('portal');
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect()->route('home')->withFlash($message, 'error');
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
