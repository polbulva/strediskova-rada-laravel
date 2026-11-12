<?php

namespace App\Http\Controllers;

use App\Services\Calendar;
use App\Services\Skautis;
use App\Support\Access;
use App\Support\AppSettings;
use App\Support\Events;
use App\Support\Logo;
use App\Support\RichText;
use App\Support\Schedule;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;
use Throwable;

class AdminController extends Controller
{
    public const TABS = ['permissions', 'lookups', 'agenda', 'connections'];

    public const MAX_ITEM_LEVEL = 5;

    public function index(Request $request): View
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'permissions';
        $data = ['tab' => $tab, 'modules' => Access::modules(), 'loadErrors' => []];

        try {
            if ($tab === 'permissions') {
                $known = [];
                foreach (Access::knownRoles() as $role) {
                    $known[$role->role_key] = ['role_key' => $role->role_key, 'label' => (string) $role->label];
                }
                $settings = [];
                foreach (Access::modules() as $key => $module) {
                    $settings[$key] = Access::policy($key);
                    foreach ($settings[$key]['roles'] as $roleKey) {
                        $known[$roleKey] ??= ['role_key' => $roleKey, 'label' => ''];
                    }
                }
                $data += ['known' => $known, 'settings' => $settings, 'currentUser' => Access::user()];
            } elseif ($tab === 'lookups') {
                $lookupData = [];
                foreach (Schedule::lookupTypes() as $type => $label) {
                    $lookupData[$type] = Schedule::loadLookups($type);
                }
                $data += [
                    'lookupData' => $lookupData,
                    'lookupTypes' => Schedule::lookupTypes(),
                    'parentTypes' => Schedule::lookupParentTypes(),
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
            foreach (Schedule::lookupTypes() as $type => $label) {
                Schedule::saveLookups(
                    $type,
                    (array) $request->input("lookups.$type", []),
                    (array) $request->input("new.$type", []),
                    (array) $request->input("newparent.$type", [])
                );
            }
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
            ->with('flash', ['message' => $message, 'type' => $success ? 'success' : 'error']);
    }
}
