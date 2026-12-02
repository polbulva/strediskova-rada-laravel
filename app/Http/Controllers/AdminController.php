<?php

namespace App\Http\Controllers;

use App\Services\Calendar;
use App\Services\Skautis;
use App\Support\Access;
use App\Support\AppSettings;
use App\Support\Events;
use App\Support\InventoryLocations;
use App\Support\Logo;
use App\Support\Lookups;
use App\Support\Members;
use App\Support\RichText;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AdminController extends Controller
{
    public const TABS = ['permissions', 'lookups', 'agenda', 'members', 'connections'];

    public const MAX_ITEM_LEVEL = 5;

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'permissions';
        $data = ['tab' => $tab, 'modules' => Access::modules(), 'loadErrors' => []];

        try {
            if ($tab === 'permissions') {
                $allKnown = [];
                foreach (Access::knownRoles() as $role) {
                    $allKnown[$role->role_key] = ['role_key' => $role->role_key, 'label' => (string) $role->label, 'hidden' => (bool) $role->hidden];
                }
                // skryté role se nenabízejí, role s přiděleným přístupem ale zůstává vidět, aby se uložením neodebrala
                $known = array_filter($allKnown, static fn (array $role): bool => ! $role['hidden']);
                $settings = [];
                foreach (Access::modules() as $key => $module) {
                    $settings[$key] = Access::policy($key);
                    foreach ($settings[$key]['roles'] as $roleKey) {
                        $known[$roleKey] ??= $allKnown[$roleKey] ?? ['role_key' => $roleKey, 'label' => '', 'hidden' => false];
                    }
                }
                $data += [
                    'known' => $known,
                    'allKnown' => $allKnown,
                    'settings' => $settings,
                    'currentUser' => Access::user(),
                    'unitTypes' => Members::UNIT_TYPES,
                ];
            } elseif ($tab === 'members') {
                $roleOptions = [];
                foreach (Access::knownRoles() as $role) {
                    $roleOptions[(string) $role->role_key] = trim((string) $role->label) ?: (string) $role->role_key;
                }
                asort($roleOptions);
                $data += [
                    'councilMembers' => Members::loadCouncilMembers(),
                    'selectedRoles' => Members::councilRoleNames(),
                    'roleOptions' => $roleOptions,
                    'unitFunctions' => Members::loadUnitFunctions(),
                    'unitTypes' => Members::UNIT_TYPES,
                ];
            } elseif ($tab === 'lookups') {
                $lookupData = [];
                foreach (Lookups::types() as $type => $label) {
                    $lookupData[$type] = Lookups::load($type);
                }
                $data += [
                    'lookupData' => $lookupData,
                    'lookupTypes' => Lookups::types(),
                    'parentTypes' => Lookups::parentTypes(),
                ];
            } elseif ($tab === 'agenda') {
                $data['agendaRows'] = DB::table('agenda_template')
                    ->select('id', 'level', 'title', 'always_carry', 'item_type')
                    ->orderBy('position')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
                $data['itemTypes'] = RichText::ITEM_TYPES;
                $data['maxLevel'] = self::MAX_ITEM_LEVEL;
            } else {
                $data += [
                    'logoUrl' => Logo::url(),
                    'skautis' => AppSettings::all(true),
                    'skautisConfigured' => Skautis::configured(),
                    'calendar' => Calendar::calendarSettings(),
                    'planUrl' => Calendar::planCalendarUrl(),
                    'planGoogle' => Calendar::planGoogleSettings(),
                ];
            }
        } catch (Throwable) {
            $data['loadErrors'][] = 'Nastavení nelze načíst. Zkontrolujte, že je databáze připravena podle database/migrations.';
        }

        return view('admin.index', $data);
    }

    public function savePermissions(Request $request): RedirectResponse
    {
        $newSettings = [];
        foreach (Access::modules() as $key => $module) {
            $policy = $key === 'admin' ? 'roles' : ($request->input("policy.$key") === 'roles' ? 'roles' : 'all');
            $selected = array_map('strval', (array) $request->input("roles.$key", []));
            $roles = array_values(array_unique(array_merge(
                array_filter(array_map('trim', $selected), static fn (string $r): bool => $r !== '' && mb_strlen($r) <= 100),
                self::splitRoleKeys((string) $request->input("extra_roles.$key", ''))
            )));
            $newSettings[$key] = ['policy' => $policy, 'roles' => $roles];
        }

        $user = Access::user();
        if (! Access::isSuperAdmin($user) && ! in_array($user['role_key'], $newSettings['admin']['roles'], true)) {
            return self::back('permissions', 'Nastavení by vám odebralo přístup do administrace, proto nebylo uloženo.', false);
        }

        try {
            DB::transaction(function () use ($newSettings): void {
                foreach ($newSettings as $key => $setting) {
                    DB::table('module_settings')->upsert([['module' => $key, 'policy' => $setting['policy']]], ['module'], ['policy']);
                    DB::table('module_access')->where('module', $key)->delete();
                    foreach ($setting['roles'] as $role) {
                        DB::table('module_access')->insert(['module' => $key, 'role_key' => $role]);
                    }
                }
            });
        } catch (Throwable) {
            return self::back('permissions', 'Oprávnění se nepodařilo uložit. Zkontrolujte, že je databáze připravena podle database/migrations.', false);
        }
        Access::flushCache();

        return self::back('permissions', 'Oprávnění byla uložena.');
    }

    /** Načte katalog rolí ze skautISu podle vybraných typů jednotek. */
    public function syncRoles(Request $request): RedirectResponse
    {
        $returnTab = $request->input('return_tab') === 'members' ? 'members' : 'permissions';
        $types = array_values(array_intersect(array_keys(Members::UNIT_TYPES), array_map('strval', (array) $request->input('unit_types', []))));
        if (! $types) {
            return self::back($returnTab, 'Vyberte alespoň jeden typ jednotky.', false);
        }
        try {
            $count = Members::syncCatalogRoles(Access::user(), $types);
        } catch (RuntimeException $exception) {
            return self::back($returnTab, 'Role se nepodařilo načíst. '.$exception->getMessage(), false);
        } catch (Throwable) {
            return self::back($returnTab, 'Role se nepodařilo uložit. Zkontrolujte databázi.', false);
        }

        return self::back($returnTab, 'Načteno rolí ze skautISu: '.$count.'.');
    }

    /** Uloží role, které se v seznamech rolí nemají zobrazovat. */
    public function saveRoleFilter(Request $request): RedirectResponse
    {
        $hiddenKeys = array_values(array_unique(array_filter(
            array_map('strval', (array) $request->input('hidden_roles', [])),
            static fn (string $role): bool => $role !== '' && mb_strlen($role) <= 100
        )));
        try {
            DB::transaction(function () use ($hiddenKeys): void {
                DB::table('known_roles')->update(['hidden' => false]);
                DB::table('known_roles')->whereIn('role_key', $hiddenKeys)->update(['hidden' => true]);
            });
        } catch (Throwable) {
            return self::back('permissions', 'Filtr rolí se nepodařilo uložit. Zkontrolujte, že je databáze připravena podle database/migrations.', false);
        }

        return self::back('permissions', 'Filtr rolí byl uložen.');
    }

    public function saveCouncilRoles(Request $request): RedirectResponse
    {
        try {
            $this->storeCouncilRoles($request);
        } catch (Throwable) {
            return self::back('members', 'Výběr rolí se nepodařilo uložit.', false);
        }

        return self::back('members', 'Výběr rolí byl uložen.');
    }

    /** Uloží výběr rolí a načte podle něj členy rady ze skautISu. */
    public function syncMembers(Request $request): RedirectResponse
    {
        try {
            $this->storeCouncilRoles($request);
            $result = Members::syncCouncilMembers(Access::user());
        } catch (RuntimeException $exception) {
            return self::back('members', 'Členy se nepodařilo načíst. '.$exception->getMessage(), false);
        } catch (Throwable) {
            return self::back('members', 'Členy se nepodařilo uložit. Zkontrolujte, že je databáze připravena podle database/migrations.', false);
        }

        $note = $result['rows'] > $result['members']
            ? ' (ze '.$result['rows'].' záznamů rolí; stejná osoba s více záznamy se počítá jednou)'
            : '';
        $warning = $result['fallback'] !== ''
            ? ' Pozor: UserRoleALLUnit se nepodařilo zavolat, použita záložní cesta (UserAll + UserRoleAll), která může vrátit méně lidí. Důvod: '.$result['fallback']
            : '';

        return self::back('members', 'Načteno členů střediskové rady: '.$result['members'].$note.'.'.$warning, $warning === '');
    }

    public function syncFunctions(): RedirectResponse
    {
        try {
            $count = Members::syncUnitFunctions(Access::user());
        } catch (RuntimeException $exception) {
            return self::back('members', 'Funkce se nepodařilo načíst. '.$exception->getMessage(), false);
        } catch (Throwable) {
            return self::back('members', 'Funkce se nepodařilo uložit. Zkontrolujte, že je databáze připravena podle database/migrations.', false);
        }

        return self::back('members', 'Načteno obsazení funkcí: '.$count.'.');
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $appId = trim((string) $request->input('skautis_app_id', ''));
        if ($appId !== '' && ! preg_match('/^[0-9a-fA-F-]{36}$/', $appId)) {
            return self::back('connections', 'ID aplikace skautIS musí mít tvar GUID (např. 12345678-1234-1234-1234-123456789abc).', false);
        }
        try {
            AppSettings::save([
                'skautis_app_id' => $appId,
                'skautis_test' => $request->input('skautis_test', '1') === '1',
                'demo_login' => $request->boolean('demo_login'),
            ]);
        } catch (Throwable) {
            return self::back('connections', 'Nastavení se nepodařilo uložit. Zkontrolujte, že je databáze aktualizována (tabulka app_settings).', false);
        }

        return self::back('connections', 'Nastavení skautISu bylo uloženo.');
    }

    public function saveCalendar(Request $request): RedirectResponse
    {
        $url = trim((string) $request->input('calendar_ics_url', ''));
        $filter = trim((string) $request->input('calendar_filter', ''));
        if ($url !== '' && ! preg_match('~^https://\S+$~i', $url)) {
            return self::back('connections', 'Adresa kalendáře musí začínat https://.', false);
        }
        try {
            if ($url !== '') {
                self::assertIcal($url);
            }
            Calendar::saveCalendarSettings($url, $filter);
        } catch (RuntimeException $exception) {
            return self::back('connections', 'Kalendář nebyl uložen: '.$exception->getMessage(), false);
        } catch (Throwable) {
            return self::back('connections', 'Nastavení se nepodařilo uložit. Zkontrolujte, že je databáze aktualizována (tabulka app_settings).', false);
        }

        return self::back('connections', $url === '' ? 'Kalendář byl odpojen.' : 'Kalendář byl připojen a uložen.');
    }

    public function savePlanCalendar(Request $request): RedirectResponse
    {
        $url = trim((string) $request->input('plan_ics_url', ''));
        try {
            if ($url !== '') {
                if (! preg_match('~^https://\S+$~i', $url)) {
                    throw new RuntimeException('Adresa kalendáře musí začínat https://.');
                }
                self::assertIcal($url);
            }
            $calendarId = trim((string) $request->input('plan_calendar_id', ''));
            $keyJson = trim((string) $request->input('plan_sa_json', ''));
            if ($keyJson !== '') {
                Calendar::googleAccessToken($keyJson);
            }
            if ($keyJson !== '' && $calendarId === '') {
                throw new RuntimeException('Vyplňte také ID kalendáře.');
            }
            Calendar::savePlanGoogleSettings($calendarId, $keyJson !== '' ? $keyJson : ($request->has('plan_sa_remove') ? '' : null));
            Calendar::savePlanCalendarUrl($url);
        } catch (RuntimeException $exception) {
            return self::back('connections', 'Kalendář plánu akcí nebyl uložen: '.$exception->getMessage(), false);
        } catch (Throwable) {
            return self::back('connections', 'Nastavení se nepodařilo uložit. Zkontrolujte, že je databáze aktualizována (tabulka app_settings).', false);
        }

        return self::back('connections', $url === '' ? 'Kalendář plánu akcí byl odpojen.' : 'Kalendář plánu akcí byl uložen.');
    }

    public function saveLookups(Request $request): RedirectResponse
    {
        try {
            foreach (Lookups::types() as $type => $label) {
                Lookups::save(
                    $type,
                    (array) $request->input("lookups.$type", []),
                    (array) $request->input("new.$type", []),
                    (array) $request->input("newparent.$type", [])
                );
            }
            InventoryLocations::ensureCodes();
        } catch (Throwable) {
            return self::back('lookups', 'Číselníky se nepodařilo uložit. Zkontrolujte, že jsou spuštěny všechny skripty z database/migrations.', false);
        }

        return self::back('lookups', 'Číselníky byly uloženy.');
    }

    public function saveAgenda(Request $request): RedirectResponse
    {
        try {
            Events::saveAgendaTemplate((array) $request->input('agenda', []), (array) $request->input('agenda_new', []));
        } catch (Throwable) {
            return self::back('agenda', 'Osnovu se nepodařilo uložit. Zkontrolujte, že jsou spuštěny všechny skripty z database/migrations.', false);
        }

        return self::back('agenda', 'Osnova zápisu byla uložena.');
    }

    public function storeLogo(Request $request): RedirectResponse
    {
        $error = Logo::save($request->file('logo'));
        if ($error !== null) {
            return self::back('connections', $error, false);
        }

        return self::back('connections', 'Logo bylo nahráno.');
    }

    public function destroyLogo(): RedirectResponse
    {
        Logo::remove();

        return self::back('connections', 'Logo bylo odstraněno.');
    }

    /** Uloží role zaškrtnuté v seznamu a další názvy rolí zapsané ručně (jeden na řádek). */
    private function storeCouncilRoles(Request $request): void
    {
        Members::saveCouncilRoleNames(array_merge(
            (array) $request->input('council_roles', []),
            preg_split('/[\r\n,;]+/', (string) $request->input('extra_council_roles', '')) ?: []
        ));
    }

    /**
     * @return array<int, string>
     */
    private static function splitRoleKeys(string $text): array
    {
        $keys = [];
        foreach (preg_split('/[\r\n,;]+/', $text) as $key) {
            $key = trim($key);
            if ($key !== '' && mb_strlen($key) <= 100) {
                $keys[$key] = $key;
            }
        }

        return array_values($keys);
    }

    private static function assertIcal(string $url): void
    {
        if (stripos(Calendar::calendarHttpGet($url), 'BEGIN:VCALENDAR') === false) {
            throw new RuntimeException('Adresa nevrací kalendář ve formátu iCal.');
        }
    }

    private static function back(string $tab, string $message, bool $success = true): RedirectResponse
    {
        return redirect()->route('admin.index', ['tab' => $tab])
            ->withFlash($message, $success ? 'success' : 'error');
    }
}
