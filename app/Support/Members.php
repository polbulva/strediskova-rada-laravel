<?php

namespace App\Support;

use App\Services\Skautis;
use App\Services\SkautisClient;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use stdClass;
use Throwable;

/**
 * Členové střediskové rady, obsazení funkcí a katalog rolí ze skautISu.
 */
class Members
{
    public const UNIT_TYPES = ['stredisko' => 'Středisko', 'oddil' => 'Oddíl', 'druzina' => 'Družina'];

    /** Zjednoduší text pro porovnání názvů rolí (bez diakritiky, mezer a velikosti písmen). */
    public static function normalizeRoleName(string $text): string
    {
        $text = strtr(mb_strtolower(trim($text)), [
            'á' => 'a', 'č' => 'c', 'ď' => 'd', 'é' => 'e', 'ě' => 'e', 'í' => 'i', 'ň' => 'n', 'ó' => 'o',
            'ř' => 'r', 'š' => 's', 'ť' => 't', 'ú' => 'u', 'ů' => 'u', 'ý' => 'y', 'ž' => 'z',
        ]);

        return preg_replace('/[^a-z0-9]+/', '', $text) ?? '';
    }

    /**
     * Odpověď skautISu jako seznam řádků (jeden záznam vrací skautIS jako objekt).
     *
     * @return array<int, stdClass>
     */
    public static function rows(mixed $result): array
    {
        return $result instanceof stdClass ? [$result] : (is_array($result) ? array_values($result) : []);
    }

    /**
     * Lidé s některou z rolí člena rady v jednotce (UserManagement/UserRoleALLUnit).
     * Role se porovnává podle ID role z katalogu, textové názvy jsou záložní způsob.
     * Když UserRoleALLUnit aplikace nesmí volat, použije se pomalejší UserAll + UserRoleAll.
     *
     * @param  array<int, string>  $roleNames  ID rolí nebo názvy rolí
     * @return array{members: array<int, array{user_id: int, name: string, role_name: string}>, seen: array<int, string>, rows: int, fallback: string}
     */
    public static function skautisCouncilMembers(SkautisClient $client, int $unitId, string $token, array $roleNames): array
    {
        $wantedIds = array_values(array_map('strval', array_filter($roleNames, static fn ($r): bool => ctype_digit((string) $r))));
        $wanted = array_values(array_filter(
            array_map(self::normalizeRoleName(...), array_filter($roleNames, static fn ($r): bool => ! ctype_digit((string) $r))),
            static fn (string $r): bool => $r !== ''
        ));
        $matchRole = static function (string $label, int $roleId) use ($wanted, $wantedIds): bool {
            if ($roleId > 0 && in_array((string) $roleId, $wantedIds, true)) {
                return true;
            }
            $normalized = self::normalizeRoleName($label);
            foreach ($wanted as $candidate) {
                if (str_contains($normalized, $candidate)) {
                    return true;
                }
            }

            return false;
        };

        $members = [];
        $seen = [];
        $matchedRows = 0;
        $fallbackReason = '';

        try {
            foreach (self::rows($client->call('UserManagement', 'UserRoleALLUnit', ['ID_Unit' => $unitId], $token)) as $row) {
                $label = trim((string) ($row->Role ?? ''));
                $seen[$label] = $label;
                $personId = (int) ($row->ID_Person ?? 0);
                $userKey = $personId > 0 ? $personId : -((int) ($row->ID_User ?? 0));
                $name = trim((string) ($row->Person ?? ''));
                if ($userKey !== 0 && $name !== '' && $matchRole($label, (int) ($row->ID_Role ?? 0))) {
                    $matchedRows++;
                    $members[$userKey] = ['user_id' => $userKey, 'name' => $name, 'role_name' => $label];
                }
            }
        } catch (RuntimeException $exception) {
            $fallbackReason = $exception->getMessage();
            foreach (self::rows($client->call('UserManagement', 'UserAll', ['ID_Unit' => $unitId], $token)) as $userRow) {
                $userId = (int) ($userRow->ID ?? 0);
                if ($userId <= 0) {
                    continue;
                }
                $roles = self::rows($client->call('UserManagement', 'UserRoleAll', ['ID_User' => $userId, 'IsActive' => true], $token));
                foreach ($roles as $role) {
                    if ((int) ($role->ID_Unit ?? 0) !== $unitId) {
                        continue;
                    }
                    $label = trim((string) ($role->DisplayName ?? $role->Role ?? ''));
                    $seen[$label] = $label;
                    $name = trim((string) ($userRow->DisplayName ?? ''));
                    if ($name !== '' && $matchRole($label, (int) ($role->ID_Role ?? 0))) {
                        $members[$userId] = ['user_id' => $userId, 'name' => $name, 'role_name' => $label];
                    }
                }
            }
        }

        return ['members' => array_values($members), 'seen' => array_values($seen), 'rows' => $matchedRows, 'fallback' => $fallbackReason];
    }

    /**
     * Načte katalog rolí ze skautISu (UserManagement/RoleAll) podle typu jednotky; v seznamu rolí
     * pak zůstanou jen role z katalogu. Vrací počet načtených rolí.
     *
     * @param  array<string, mixed>|null  $user
     * @param  array<int, string>  $unitTypes  např. stredisko, oddil, druzina
     */
    public static function syncCatalogRoles(?array $user, array $unitTypes): int
    {
        $token = self::skautisToken($user, false, 'Role lze načíst jen při přihlášení přes skautIS.');
        $client = Skautis::client();
        $fetched = [];
        foreach ($unitTypes as $unitType) {
            foreach (self::rows($client->call('UserManagement', 'RoleAll', ['ID_UnitType' => $unitType], $token)) as $row) {
                $key = trim((string) ($row->ID ?? ''));
                if ($key === '' || ! empty($row->IsHidden)) {
                    continue;
                }
                $fetched[$key] = trim((string) ($row->DisplayName ?? ''));
            }
        }

        DB::transaction(function () use ($fetched): void {
            foreach ($fetched as $key => $label) {
                Access::rememberRole((string) $key, $label);
            }
            if ($fetched) {
                DB::table('known_roles')->whereNotIn('role_key', array_map('strval', array_keys($fetched)))->delete();
            }
        });

        return count($fetched);
    }

    /**
     * ID nebo názvy rolí, které dělají z člověka člena rady (výběr v administraci, jinak council_role z konfigurace).
     *
     * @return array<int, string>
     */
    public static function councilRoleNames(): array
    {
        try {
            $stored = json_decode((string) DB::table('app_settings')->where('setting_key', 'council_roles')->value('setting_value'), true);
            if (is_array($stored)) {
                $names = array_values(array_filter(array_map(static fn ($v): string => trim((string) $v), $stored), static fn (string $v): bool => $v !== ''));
                if ($names) {
                    return $names;
                }
            }
        } catch (Throwable) {
            // nastavení ještě není uloženo
        }

        return [(string) config('strediskova.council_role', 'Aktivní činovník')];
    }

    /**
     * @param  array<int, mixed>  $names
     */
    public static function saveCouncilRoleNames(array $names): void
    {
        $clean = array_values(array_unique(array_filter(
            array_map(static fn ($v): string => mb_substr(trim((string) $v), 0, 255), $names),
            static fn (string $v): bool => $v !== ''
        )));
        DB::table('app_settings')->upsert(
            [['setting_key' => 'council_roles', 'setting_value' => json_encode($clean, JSON_UNESCAPED_UNICODE)]],
            ['setting_key'],
            ['setting_value']
        );
    }

    /**
     * Nahradí uložený seznam členů rady aktuálními daty ze skautISu.
     *
     * @param  array<string, mixed>|null  $user
     * @return array{members: int, rows: int, fallback: string}
     */
    public static function syncCouncilMembers(?array $user): array
    {
        $token = self::skautisToken($user, true, 'Členy lze načíst jen při přihlášení přes skautIS.');
        $roleNames = self::councilRoleNames();
        $matchNames = $roleNames;
        try {
            $labels = DB::table('known_roles')->pluck('label', 'role_key')->all();
            foreach ($roleNames as $roleName) {
                if (trim((string) ($labels[$roleName] ?? '')) !== '') {
                    $matchNames[] = $labels[$roleName];
                }
            }
        } catch (Throwable) {
            // katalog rolí není k dispozici, porovnává se jen podle zadaných hodnot
        }

        $result = self::skautisCouncilMembers(Skautis::client(), (int) $user['unit_id'], $token, $matchNames);
        if (! $result['members']) {
            $seen = $result['seen'] ? ' Nalezené role: '.implode(', ', array_slice($result['seen'], 0, 15)).'.' : '';

            throw new RuntimeException('Ve skautISu nebyl nalezen žádný člen s rolí „'.implode('“, „', $roleNames).'“.'.$seen);
        }

        DB::transaction(function () use ($result): void {
            DB::table('council_members')->delete();
            foreach ($result['members'] as $member) {
                DB::table('council_members')->insert([
                    'skautis_user_id' => $member['user_id'],
                    'name' => mb_substr($member['name'], 0, 255),
                    'role_name' => mb_substr($member['role_name'], 0, 255),
                    'synced_at' => now(),
                ]);
            }
        });

        return ['members' => count($result['members']), 'rows' => max($result['rows'], count($result['members'])), 'fallback' => $result['fallback']];
    }

    /**
     * @return array<int, array{name: string, role_name: string, synced_at: string}>
     */
    public static function loadCouncilMembers(): array
    {
        try {
            return DB::table('council_members')->orderBy('name')->get(['name', 'role_name', 'synced_at'])
                ->map(fn ($row) => (array) $row)->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Jména členů rady pro výběr účasti v zápisu.
     *
     * @return array<int, string>
     */
    public static function councilNames(): array
    {
        return array_column(self::loadCouncilMembers(), 'name');
    }

    /**
     * Obsazení funkcí v jednotce ze skautISu; nahradí uložený seznam a vrátí jeho počet.
     *
     * @param  array<string, mixed>|null  $user
     */
    public static function syncUnitFunctions(?array $user): int
    {
        $token = self::skautisToken($user, true, 'Funkce lze načíst jen při přihlášení přes skautIS.');
        $rows = self::fetchUnitFunctionRows((int) $user['unit_id'], $token);
        $toDate = static fn ($value): ?string => $value ? substr((string) $value, 0, 10) : null;

        $records = [];
        foreach ($rows as $row) {
            $records[(int) ($row->ID ?? 0)] = [
                'skautis_function_id' => (int) ($row->ID ?? 0),
                'person_name' => mb_substr(trim((string) ($row->Person ?? '')), 0, 255),
                'function_name' => mb_substr(trim((string) ($row->FunctionType ?? '')), 0, 255),
                'unit_name' => mb_substr(trim((string) ($row->Unit ?? '')), 0, 255),
                'valid_from' => $toDate($row->ValidFrom ?? null),
                'valid_to' => $toDate($row->ValidTo ?? null),
                'synced_at' => now(),
            ];
        }

        DB::transaction(function () use ($records): void {
            DB::table('unit_functions')->delete();
            foreach ($records as $record) {
                DB::table('unit_functions')->insert($record);
            }
        });

        return count($rows);
    }

    /**
     * @return array<int, array{person_name: string, function_name: string, unit_name: string, synced_at: string}>
     */
    public static function loadUnitFunctions(): array
    {
        try {
            return DB::table('unit_functions')->orderBy('function_name')->orderBy('person_name')
                ->get(['person_name', 'function_name', 'unit_name', 'synced_at'])->map(fn ($row) => (array) $row)->all();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * Funkce jednotky: nejdřív FunctionAll (úplný přehled); když ji aplikace nemá povolenou,
     * použije se veřejná FunctionAllRegistry (statutární zástupce, asistent, kontaktní osoba).
     *
     * @return array<int, stdClass>
     */
    public static function fetchUnitFunctionRows(int $unitId, string $token): array
    {
        $client = Skautis::client();
        try {
            return self::rows($client->call('OrganizationUnit', 'FunctionAll', ['ID_Unit' => $unitId], $token));
        } catch (RuntimeException $primary) {
            // zkusíme veřejný registr
        }

        $kinds = [
            'ReturnStatutory' => 'Statutární zástupce',
            'ReturnAssistant' => 'Asistent',
            'ReturnContact' => 'Kontaktní osoba',
        ];
        $result = [];
        try {
            foreach ($kinds as $flag => $label) {
                $arguments = ['ID_Unit' => $unitId, 'ReturnStatutory' => false, 'ReturnAssistant' => false, 'ReturnContact' => false, $flag => true];
                foreach (self::rows($client->call('OrganizationUnit', 'FunctionAllRegistry', $arguments, $token)) as $row) {
                    $person = trim((string) ($row->Person ?? ''));
                    if ($person !== '') {
                        $result[] = (object) ['ID' => crc32($label.'|'.$person), 'Person' => $person, 'FunctionType' => $label];
                    }
                }
            }
        } catch (RuntimeException) {
            throw $primary;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>|null  $user
     */
    private static function skautisToken(?array $user, bool $needsUnit, string $message): string
    {
        if (($user['type'] ?? '') !== 'skautis' || empty($user['token']) || ($needsUnit && empty($user['unit_id']))) {
            throw new RuntimeException($message);
        }

        return (string) $user['token'];
    }
}
