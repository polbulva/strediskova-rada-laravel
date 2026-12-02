<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Registr částí aplikace a kontrola oprávnění podle role přihlášeného uživatele.
 */
class Access
{
    public const DEMO_ADMIN_ROLE = 'demo_admin';

    public const DEMO_MEMBER_ROLE = 'demo_member';

    /** @var array<string, array{policy: string, roles: array<int, string>}> */
    private static array $policyCache = [];

    /**
     * Další část aplikace přidáte sem a přístup k ní pak nastavíte v administraci.
     * policy: 'all' = každý přihlášený, 'roles' = jen vybrané role.
     *
     * @return array<string, array{title: string, description: string, icon: string, route: string, policy: string, tile?: bool}>
     */
    public static function modules(): array
    {
        return [
            'minutes' => [
                'title' => 'Zápisy z rady',
                'description' => 'Zobrazení zápisů ze střediskové rady a jejich stažení do PDF.',
                'icon' => 'description',
                'route' => 'minutes.index',
                'policy' => 'all',
            ],
            'minutes_edit' => [
                'title' => 'Úprava zápisů z rady',
                'description' => 'Vytváření, úprava a mazání zápisů ze střediskové rady.',
                'icon' => 'edit',
                'route' => 'minutes.index',
                'policy' => 'roles',
                'tile' => false,
            ],
            'schedule' => [
                'title' => 'Rozpis schůzek',
                'description' => 'Přehled schůzek družin v klubovnách během sezóny.',
                'icon' => 'calendar_month',
                'route' => 'schedule.index',
                'policy' => 'all',
            ],
            'schedule_edit' => [
                'title' => 'Úprava rozpisu schůzek',
                'description' => 'Přidávání, úprava, přesun a převzetí schůzek z minulé sezóny.',
                'icon' => 'edit',
                'route' => 'schedule.index',
                'policy' => 'roles',
                'tile' => false,
            ],
            'plan' => [
                'title' => 'Plán akcí',
                'description' => 'Plán akcí na rok (září–srpen), státní svátky a školní prázdniny.',
                'icon' => 'event',
                'route' => 'plan.index',
                'policy' => 'all',
            ],
            'plan_edit' => [
                'title' => 'Úprava plánu akcí',
                'description' => 'Přidávání, úprava a mazání akcí a školních prázdnin v plánu.',
                'icon' => 'edit',
                'route' => 'plan.index',
                'policy' => 'roles',
                'tile' => false,
            ],
            'inventory' => [
                'title' => 'Inventář',
                'description' => 'Seznam inventáře střediska.',
                'icon' => 'inventory_2',
                'route' => 'inventory.index',
                'policy' => 'roles',
            ],
            'inventory_edit' => [
                'title' => 'Úprava inventáře',
                'description' => 'Přidávání, úprava a vyřazování položek inventáře.',
                'icon' => 'edit',
                'route' => 'inventory.index',
                'policy' => 'roles',
                'tile' => false,
            ],
            'stocktaking' => [
                'title' => 'Inventarizace',
                'description' => 'Inventarizace skenováním štítků v mobilu: kontrola, že věci existují a jsou na správném místě, a jejich přesun.',
                'icon' => 'qr_code_scanner',
                'route' => 'stocktaking.index',
                'policy' => 'roles',
            ],
            'admin' => [
                'title' => 'Administrace',
                'description' => 'Nastavení, které role mají přístup do jednotlivých částí aplikace.',
                'icon' => 'settings',
                'route' => 'admin.index',
                'policy' => 'roles',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        $user = session('user');
        if (! is_array($user)) {
            return null;
        }
        if (! empty($user['logout_at']) && $user['logout_at'] < time()) {
            session()->forget('user');

            return null;
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>|null  $user
     */
    public static function isSuperAdmin(?array $user): bool
    {
        if (! $user) {
            return false;
        }
        if ($user['type'] === 'demo') {
            return $user['role_key'] === self::DEMO_ADMIN_ROLE;
        }

        $admins = array_map(mb_strtolower(...), array_map(strval(...), (array) AppSettings::get('admin_usernames', [])));
        if (($user['username'] ?? '') !== '' && in_array(mb_strtolower($user['username']), $admins, true)) {
            return true;
        }

        $adminRoles = array_map(
            static fn ($role): string => mb_strtolower(trim((string) $role)),
            (array) AppSettings::get('admin_roles', [])
        );
        $candidates = array_filter([
            mb_strtolower(trim((string) ($user['role_name'] ?? ''))),
            mb_strtolower(trim((string) ($user['role_key'] ?? ''))),
            mb_strtolower(trim((string) ($user['unit_name'] ?? '').': '.(string) ($user['role_name'] ?? ''))),
        ], static fn (string $value): bool => $value !== '' && $value !== ':');

        return (bool) array_intersect($candidates, $adminRoles);
    }

    /**
     * @return array{policy: string, roles: array<int, string>}
     */
    public static function policy(string $module): array
    {
        if (! isset(self::$policyCache[$module])) {
            $policy = DB::table('module_settings')->where('module', $module)->value('policy')
                ?: self::modules()[$module]['policy'];
            $roles = DB::table('module_access')->where('module', $module)->pluck('role_key')->all();
            self::$policyCache[$module] = ['policy' => $policy, 'roles' => $roles];
        }

        return self::$policyCache[$module];
    }

    public static function flushCache(): void
    {
        self::$policyCache = [];
    }

    /**
     * @param  array<string, mixed>|null  $user
     */
    public static function can(?array $user, string $module): bool
    {
        if (! $user || ! isset(self::modules()[$module])) {
            return false;
        }
        if (self::isSuperAdmin($user)) {
            return true;
        }

        try {
            $setting = self::policy($module);
        } catch (Throwable) {
            return false;
        }

        if ($module !== 'admin' && $setting['policy'] === 'all') {
            return true;
        }

        return $user['role_key'] !== '' && in_array($user['role_key'], $setting['roles'], true);
    }

    public static function canCurrent(string $module): bool
    {
        return self::can(self::user(), $module);
    }

    public static function rememberRole(string $roleKey, string $label): void
    {
        if ($roleKey === '') {
            return;
        }
        DB::table('known_roles')->upsert(
            [['role_key' => mb_substr($roleKey, 0, 100), 'label' => mb_substr($label, 0, 255), 'last_seen_at' => now()]],
            ['role_key'],
            ['label', 'last_seen_at']
        );
    }

    /**
     * @return array<int, object{role_key: string, label: string, last_seen_at: string, hidden: int|bool}>
     */
    public static function knownRoles(): array
    {
        return DB::table('known_roles')->orderBy('label')->orderBy('role_key')->get()->all();
    }

    /**
     * @return array<string, string>
     */
    public static function demoRoleOptions(): array
    {
        $options = [
            self::DEMO_ADMIN_ROLE => 'Administrátor (vidí a smí vše)',
            self::DEMO_MEMBER_ROLE => 'Člen bez speciální role',
        ];
        try {
            foreach (self::knownRoles() as $role) {
                $options[$role->role_key] = $role->label ?: $role->role_key;
            }
        } catch (Throwable) {
            // bez databáze nabídneme jen základní role
        }

        return $options;
    }

    /**
     * @param  array<string, string>  $options
     * @return array<string, mixed>
     */
    public static function demoUser(string $roleKey, array $options): array
    {
        return [
            'type' => 'demo',
            'username' => '',
            'name' => 'Testovací uživatel',
            'role_key' => $roleKey,
            'role_name' => $options[$roleKey] ?? $roleKey,
            'unit_id' => null,
            'unit_name' => '',
            'token' => '',
            'logout_at' => null,
        ];
    }
}
