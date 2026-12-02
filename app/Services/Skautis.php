<?php

namespace App\Services;

use App\Support\Access;
use App\Support\AppSettings;
use RuntimeException;
use stdClass;

/**
 * Přihlášení přes skautIS: ověření tokenu a sestavení identity uživatele s rolemi.
 */
class Skautis
{
    private static ?SkautisClient $client = null;

    /** @var array<int, string> */
    private static array $unitCache = [];

    public static function configured(): bool
    {
        return trim((string) AppSettings::get('skautis_app_id')) !== '' && extension_loaded('soap');
    }

    public static function client(): SkautisClient
    {
        return self::$client ??= new SkautisClient(
            (string) AppSettings::get('skautis_app_id'),
            (bool) AppSettings::get('skautis_test')
        );
    }

    /** Nahradí klienta skautISu (v testech); null vrátí výchozího. */
    public static function useClient(?SkautisClient $client): void
    {
        self::$client = $client;
    }

    /** Registrační číslo jednotky ze skautISu (např. „722.10“); při chybě prázdný řetězec. */
    public static function unitRegistration(int $unitId, string $token): string
    {
        if ($unitId <= 0) {
            return '';
        }
        if (! isset(self::$unitCache[$unitId])) {
            try {
                $detail = self::client()->call('OrganizationUnit', 'UnitDetail', ['ID' => $unitId], $token);
                self::$unitCache[$unitId] = $detail instanceof stdClass ? trim((string) ($detail->RegistrationNumber ?? '')) : '';
            } catch (RuntimeException) {
                self::$unitCache[$unitId] = '';
            }
        }

        return self::$unitCache[$unitId];
    }

    /**
     * Ověří token ve skautISu a vrátí identitu přihlášeného včetně zvolené role.
     *
     * @param  array{token: string, role_id: ?int, unit_id: ?int, logout_at: ?int}  $login
     * @return array<string, mixed>
     */
    public static function identity(array $login): array
    {
        $client = self::client();
        $token = $login['token'];

        $user = $client->call('UserManagement', 'UserDetail', [], $token);
        if (! $user instanceof stdClass) {
            throw new RuntimeException('Skautis nevrátil údaje o uživateli.');
        }

        $roles = $client->call('UserManagement', 'UserRoleAll', ['ID_User' => $user->ID ?? null, 'IsActive' => true], $token);
        $roles = is_array($roles) ? $roles : [];

        $selected = null;
        foreach ($roles as $role) {
            if ($login['role_id'] !== null && (int) ($role->ID ?? 0) === $login['role_id']) {
                $selected = $role;
                break;
            }
        }
        $selected ??= $roles[0] ?? null;

        $required = trim((string) AppSettings::get('unit_number', ''));
        $ordered = $selected ? array_merge([$selected], array_filter($roles, static fn ($r): bool => $r !== $selected)) : [];
        $candidates = [];
        foreach ($ordered as $role) {
            $registration = '';
            if ($required !== '') {
                // aplikace je omezena na jednotku a její podřízené jednotky podle registračního čísla, např. 722.10
                $registration = self::unitRegistration((int) ($role->ID_Unit ?? 0), $token);
                if ($registration === '' || ! ($registration === $required || str_starts_with($registration, $required.'.'))) {
                    continue;
                }
            }
            $candidates[] = [$role, $registration];
        }
        if ($required !== '' && ! $candidates) {
            throw new RuntimeException('Aplikace je určena jen pro jednotku '.$required.'. Žádná z vašich aktivních rolí do ní nepatří.');
        }

        // má-li uživatel více vhodných rolí, vybereme tu s nejširším přístupem
        $best = -1;
        $selected = null;
        $unitNumber = '';
        foreach ($candidates as [$role, $registration]) {
            $probe = [
                'type' => 'skautis',
                'username' => (string) ($user->UserName ?? ''),
                'role_key' => (string) ($role->ID_Role ?? $role->Role ?? ''),
                'role_name' => (string) ($role->DisplayName ?? $role->Role ?? ''),
                'unit_name' => (string) ($role->Unit ?? ''),
            ];
            $score = 0;
            foreach (array_keys(Access::modules()) as $moduleKey) {
                if (Access::can($probe, $moduleKey)) {
                    $score++;
                }
            }
            if ($score > $best) {
                $best = $score;
                $selected = $role;
                $unitNumber = $registration;
            }
        }

        $available = [];
        foreach ($candidates as [$role, $registration]) {
            $available[] = [
                'role_key' => (string) ($role->ID_Role ?? $role->Role ?? ''),
                'role_name' => (string) ($role->DisplayName ?? $role->Role ?? ''),
                'unit_id' => (int) ($role->ID_Unit ?? 0) ?: null,
                'unit_name' => (string) ($role->Unit ?? ''),
                'unit_number' => $registration,
            ];
        }

        if ($selected !== null) {
            $login['unit_id'] = (int) ($selected->ID_Unit ?? 0) ?: null;
        }

        $username = (string) ($user->UserName ?? '');
        $person = trim((string) ($user->Person ?? $user->PersonDisplayName ?? ''));

        return [
            'username' => $username,
            'name' => $person !== '' ? $person : $username,
            'role_key' => $selected ? (string) ($selected->ID_Role ?? $selected->Role ?? '') : '',
            'role_name' => $selected ? (string) ($selected->DisplayName ?? $selected->Role ?? '') : '',
            'unit_id' => $login['unit_id'] ?? ($selected->ID_Unit ?? null),
            'unit_name' => $selected ? (string) ($selected->Unit ?? '') : '',
            'unit_number' => $unitNumber,
            'roles' => $available,
            'logout_at' => $login['logout_at'],
        ];
    }
}
