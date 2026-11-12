<?php

namespace App\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Střediskový kalendář (iCal adresa Google Kalendáře), načítání plánu akcí z iCalu
 * a odesílání plánu do Google Kalendáře přes servisní účet.
 */
class Calendar
{
    /** @var array<string, string> */
    private static array $googleTokens = [];

    /**
     * @return array{calendar_ics_url: string, calendar_filter: string}
     */
    public static function calendarSettings(bool $reload = false): array
    {
        $settings = [
            'calendar_ics_url' => trim((string) config('strediskova.calendar_ics_url', '')),
            'calendar_filter' => trim((string) config('strediskova.calendar_filter', '')),
        ];
        try {
            $rows = DB::table('app_settings')->whereIn('setting_key', ['calendar_ics_url', 'calendar_filter'])
                ->pluck('setting_value', 'setting_key');
            foreach ($rows as $key => $value) {
                $settings[$key] = trim((string) $value);
            }
        } catch (Throwable) {
            // tabulka nemusí existovat, použije se konfigurace
        }

        return $settings;
    }

    private static function putSetting(string $key, string $value): void
    {
        DB::table('app_settings')->upsert([['setting_key' => $key, 'setting_value' => $value]], ['setting_key'], ['setting_value']);
    }

    public static function saveCalendarSettings(string $url, string $filter): void
    {
        self::putSetting('calendar_ics_url', $url);
        self::putSetting('calendar_filter', $filter);
    }

    public static function planCalendarUrl(): string
    {
        try {
            return trim((string) DB::table('app_settings')->where('setting_key', 'plan_ics_url')->value('setting_value'));
        } catch (Throwable) {
            return '';
        }
    }

    public static function savePlanCalendarUrl(string $url): void
    {
        self::putSetting('plan_ics_url', $url);
    }

    /**
     * Konec události z iCalu (celodenní jen v jeden den nebo konec před začátkem = bez konce).
     *
     * @return array{end_date: ?string, end_time: ?string}
     */
    public static function icsEventEnd(array $item): array
    {
        $end = $item['end'] ?? null;
        if (! $end instanceof DateTimeInterface) {
            return ['end_date' => null, 'end_time' => null];
        }
        if ($item['all_day']) {
            $last = DateTimeImmutable::createFromInterface($end)->modify('-1 day');

            return ['end_date' => $last->format('Y-m-d') > $item['start']->format('Y-m-d') ? $last->format('Y-m-d') : null, 'end_time' => null];
        }

        return [
            'end_date' => $end->format('Y-m-d') !== $item['start']->format('Y-m-d') ? $end->format('Y-m-d') : null,
            'end_time' => $end > $item['start'] ? $end->format('H:i:s') : null,
        ];
    }

    /**
     * @return array{0: string, 1: string}
     */
    private static function seasonRange(string $season): array
    {
        $start = (int) substr($season, 0, 4);
        if (strlen($season) === 4) {
            return [$start.'-01-01', $start.'-12-31'];
        }

        return [$start.'-09-01', ($start + 1).'-08-31'];
    }

    /**
     * Načte akce roku z kalendáře plánu akcí (iCal) do tabulky events. Existující akce (podle UID) se aktualizují
     * jen v názvu, termínu, čase a konci; garant a shrnutí zůstávají. Akce smazané v kalendáři se v plánu nemažou.
     *
     * @return array{added: int, updated: int}
     */
    public static function syncPlanFromCalendar(string $season): array
    {
        $url = self::planCalendarUrl();
        if ($url === '') {
            throw new RuntimeException('Kalendář plánu akcí není v administraci nastaven.');
        }
        [$from, $to] = self::seasonRange($season);
        $zone = self::calendarTimezone();
        $items = self::parseIcs(self::calendarHttpGet($url), new DateTimeImmutable($from.' 00:00:00', $zone), new DateTimeImmutable($to.' 23:59:59', $zone));

        // dřívější načtení vytvořilo kopie akcí odeslaných z aplikace (klíč s příponou @datum) – odstraní se
        $keyed = DB::table('events')->whereNotNull('ical_key')->get(['id', 'ical_key', 'event_date'])->map(fn ($r) => (array) $r)->all();
        $originals = array_column($keyed, 'id', 'ical_key');
        $inMeeting = DB::table('meeting_events')->distinct()->pluck('event_id')->flip()->all();
        foreach ($keyed as $dup) {
            $suffix = '@'.substr((string) $dup['event_date'], 0, 10);
            if (str_ends_with($dup['ical_key'], $suffix) && ! isset($inMeeting[$dup['id']])) {
                $origKey = substr($dup['ical_key'], 0, -strlen($suffix));
                if (isset($originals[$origKey]) && (int) $originals[$origKey] !== (int) $dup['id']) {
                    DB::table('events')->where('id', $dup['id'])->delete();
                }
            }
        }

        $baseUids = [];
        foreach ($items as $item) {
            $base = preg_replace('~@\d{4}-\d{2}-\d{2}$~', '', $item['key']);
            $baseUids[$base] = ($baseUids[$base] ?? 0) + 1;
        }
        $added = $updated = 0;
        $known = [];
        foreach (DB::table('events')->whereBetween('event_date', [$from, $to])->get(['name', 'event_date']) as $row) {
            $known[self::planDuplicateKey((string) $row->name, (string) $row->event_date)] = true;
        }
        foreach ($items as $item) {
            $name = mb_substr($item['title'] !== '' ? $item['title'] : 'Akce', 0, 255);
            $values = [
                'name' => $name,
                'event_date' => $item['start']->format('Y-m-d'),
                'event_time' => $item['all_day'] ? null : $item['start']->format('H:i:s'),
            ] + self::icsEventEnd($item);
            $base = preg_replace('~@\d{4}-\d{2}-\d{2}$~', '', $item['key']);
            $key = $baseUids[$base] === 1 ? $base : $item['key'];
            $id = DB::table('events')
                ->where('ical_key', mb_substr($item['key'], 0, 255))
                ->orWhere('ical_key', mb_substr($key, 0, 255))
                ->value('id');
            if ($id) {
                DB::table('events')->where('id', $id)->update($values);
                $updated++;
            } elseif (! isset($known[self::planDuplicateKey($name, $values['event_date'])])) {
                $known[self::planDuplicateKey($name, $values['event_date'])] = true;
                DB::table('events')->insert($values + [
                    'patron' => '',
                    'notes' => $item['description'] !== '' ? $item['description'] : null,
                    'ical_key' => mb_substr($key, 0, 255),
                ]);
                $added++;
            }
        }

        return ['added' => $added, 'updated' => $updated];
    }

    /**
     * @return array{calendar_id: string, key_json: string}
     */
    public static function planGoogleSettings(): array
    {
        $result = ['calendar_id' => '', 'key_json' => ''];
        try {
            $rows = DB::table('app_settings')->whereIn('setting_key', ['plan_calendar_id', 'plan_sa_json'])->pluck('setting_value', 'setting_key');
            $result['calendar_id'] = trim((string) ($rows['plan_calendar_id'] ?? ''));
            $result['key_json'] = trim((string) ($rows['plan_sa_json'] ?? ''));
        } catch (Throwable) {
            // tabulka nemusí existovat
        }

        return $result;
    }

    public static function planGoogleConfigured(): bool
    {
        $settings = self::planGoogleSettings();

        return $settings['calendar_id'] !== '' && $settings['key_json'] !== '';
    }

    public static function savePlanGoogleSettings(string $calendarId, ?string $keyJson): void
    {
        self::putSetting('plan_calendar_id', $calendarId);
        if ($keyJson !== null) {
            self::putSetting('plan_sa_json', $keyJson);
        }
    }

    public static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** Přístupový token servisního účtu Google (JWT podpisem RS256). */
    public static function googleAccessToken(string $keyJson): string
    {
        $hash = md5($keyJson);
        if (isset(self::$googleTokens[$hash])) {
            return self::$googleTokens[$hash];
        }
        $key = json_decode($keyJson, true);
        if (! is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('Klíč servisního účtu není platný JSON (chybí client_email nebo private_key).');
        }
        $now = time();
        $data = self::base64Url(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.self::base64Url(json_encode([
            'iss' => $key['client_email'],
            'scope' => 'https://www.googleapis.com/auth/calendar.events',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now,
            'exp' => $now + 3000,
        ]));
        if (! function_exists('openssl_sign') || ! @openssl_sign($data, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Nepodařilo se podepsat požadavek (chybí rozšíření openssl nebo je klíč poškozený).');
        }
        [$status, $response] = self::googleRequest('POST', 'https://oauth2.googleapis.com/token', null, null, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $data.'.'.self::base64Url($signature),
        ]));
        if ($status !== 200 || empty($response['access_token'])) {
            throw new RuntimeException('Google nepřihlásil servisní účet: '.($response['error_description'] ?? $response['error'] ?? 'HTTP '.$status));
        }

        return self::$googleTokens[$hash] = (string) $response['access_token'];
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    public static function googleRequest(string $method, string $url, ?string $token, ?array $json, ?string $form = null): array
    {
        $request = Http::timeout(15);
        if ($token !== null) {
            $request = $request->withToken($token);
        }
        if ($json !== null) {
            $request = $request->withBody(json_encode($json, JSON_UNESCAPED_UNICODE), 'application/json');
        } elseif ($form !== null) {
            $request = $request->withBody($form, 'application/x-www-form-urlencoded');
        }
        try {
            $response = $request->send($method, $url);
        } catch (Throwable) {
            return [0, []];
        }
        $decoded = $response->json();

        return [$response->status(), is_array($decoded) ? $decoded : []];
    }

    public static function googleEventsUrl(string $calendarId, string $eventId = ''): string
    {
        return 'https://www.googleapis.com/calendar/v3/calendars/'.rawurlencode($calendarId).'/events'.($eventId !== '' ? '/'.rawurlencode($eventId) : '');
    }

    /** ID události v Google API z klíče (UID kalendáře), nebo prázdný řetězec u opakovaných výskytů a cizích zdrojů. */
    public static function googleEventIdFromKey(?string $key): string
    {
        return $key !== null && preg_match('~^([a-z0-9]+)@google\.com$~', $key, $m) ? $m[1] : '';
    }

    /**
     * @return array<string, mixed>
     */
    public static function googleEventBody(array $event): array
    {
        // Poznámky ani garant se do kalendáře neposílají; prázdný popis při aktualizaci smaže dříve odeslané.
        $body = ['summary' => (string) $event['name'], 'description' => ''];
        $date = new DateTimeImmutable($event['event_date'], self::calendarTimezone());
        $endDate = ! empty($event['end_date']) ? (string) $event['end_date'] : $event['event_date'];
        if (! empty($event['event_time'])) {
            $start = new DateTimeImmutable($event['event_date'].' '.$event['event_time'], self::calendarTimezone());
            $end = new DateTimeImmutable($endDate.' '.(! empty($event['end_time']) ? $event['end_time'] : $event['event_time']), self::calendarTimezone());
            if ($end <= $start) {
                $end = $start->modify('+1 hour');
            }
            $body['start'] = ['dateTime' => $start->format('c'), 'timeZone' => 'Europe/Prague'];
            $body['end'] = ['dateTime' => $end->format('c'), 'timeZone' => 'Europe/Prague'];
        } else {
            $last = new DateTimeImmutable($endDate, self::calendarTimezone());
            $body['start'] = ['date' => $date->format('Y-m-d')];
            $body['end'] = ['date' => max($date, $last)->modify('+1 day')->format('Y-m-d')];
        }

        return $body;
    }

    public static function planDuplicateKey(string $name, string $date): string
    {
        return mb_strtolower(trim(preg_replace('~\s+~u', ' ', $name))).'|'.$date;
    }

    /**
     * Odstraní z plánu akce se stejným názvem a datem (ponechá tu s vazbou na Google, jinak nejstarší).
     * Akce přiřazené k zápisu se nemažou. Vrací počet smazaných akcí.
     */
    public static function dedupePlanEvents(array $events): int
    {
        $groups = [];
        foreach ($events as $event) {
            $groups[self::planDuplicateKey((string) $event['name'], (string) $event['event_date'])][] = $event;
        }
        $removed = 0;
        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            usort($group, static fn (array $a, array $b): int => [($a['ical_key'] ?? '') === '' ? 1 : 0, (int) $a['id']] <=> [($b['ical_key'] ?? '') === '' ? 1 : 0, (int) $b['id']]);
            foreach (array_slice($group, 1) as $extra) {
                if (DB::table('meeting_events')->where('event_id', $extra['id'])->exists()) {
                    continue;
                }
                try {
                    self::deleteEventFromGoogle($extra['ical_key'] ?? null);
                } catch (Throwable) {
                    // Google duplicitu smaže při synchronizaci podle názvu a data
                }
                DB::table('events')->where('id', $extra['id'])->delete();
                $removed++;
            }
        }

        return $removed;
    }

    /**
     * @return array<int, array{id: string, summary: string, date: string}>
     */
    public static function googleCalendarItems(string $calendarId, string $token, string $from, string $to): array
    {
        $items = [];
        $pageToken = '';
        $zone = self::calendarTimezone();
        $query = [
            'singleEvents' => 'true',
            'maxResults' => 250,
            'timeMin' => (new DateTimeImmutable($from.' 00:00:00', $zone))->format('c'),
            'timeMax' => (new DateTimeImmutable($to.' 23:59:59', $zone))->format('c'),
        ];
        for ($page = 0; $page < 20; $page++) {
            $params = $query + ($pageToken !== '' ? ['pageToken' => $pageToken] : []);
            [$status, $response] = self::googleRequest('GET', self::googleEventsUrl($calendarId).'?'.http_build_query($params), $token, null);
            if ($status !== 200) {
                throw new RuntimeException('Výpis událostí z kalendáře selhal: '.($response['error']['message'] ?? 'HTTP '.$status));
            }
            foreach ($response['items'] ?? [] as $item) {
                if (($item['status'] ?? '') === 'cancelled') {
                    continue;
                }
                $date = substr((string) ($item['start']['date'] ?? $item['start']['dateTime'] ?? ''), 0, 10);
                $items[] = ['id' => (string) $item['id'], 'summary' => (string) ($item['summary'] ?? ''), 'date' => $date];
            }
            $pageToken = (string) ($response['nextPageToken'] ?? '');
            if ($pageToken === '') {
                break;
            }
        }

        return $items;
    }

    /**
     * Odešle akce roku do kalendáře plánu (nové vytvoří, existující aktualizuje). Plán v aplikaci je hlavní.
     *
     * @return array{created: int, updated: int, skipped: int, name: string, removed: int}
     */
    public static function pushPlanToGoogle(array $events, string $from, string $to): array
    {
        $settings = self::planGoogleSettings();
        $token = self::googleAccessToken($settings['key_json']);
        $created = $updated = $skipped = 0;
        [$status, $info] = self::googleRequest('GET', self::googleEventsUrl($settings['calendar_id']).'?maxResults=1', $token, null);
        if ($status === 404) {
            throw new RuntimeException('Kalendář s tímto ID nebyl nalezen nebo není sdílený se servisním účtem.');
        }
        if ($status !== 200) {
            throw new RuntimeException('Přístup ke kalendáři selhal: '.($info['error']['message'] ?? 'HTTP '.$status));
        }
        $save = static fn (string $key, mixed $id): int => DB::table('events')->where('id', $id)->update(['ical_key' => $key]);

        $appIds = [];
        foreach ($events as $event) {
            if (($id = self::googleEventIdFromKey($event['ical_key'] ?? null)) !== '') {
                $appIds[$id] = true;
            }
        }
        $groups = [];
        foreach (self::googleCalendarItems($settings['calendar_id'], $token, $from, $to) as $item) {
            $groups[self::planDuplicateKey($item['summary'], $item['date'])][] = $item['id'];
        }
        $removed = 0;
        $existing = [];
        foreach ($groups as $groupKey => $ids) {
            usort($ids, static fn (string $a, string $b): int => [isset($appIds[$a]) ? 0 : 1] <=> [isset($appIds[$b]) ? 0 : 1]);
            $existing[$groupKey] = $ids[0];
            foreach (array_slice($ids, 1) as $extraId) {
                [$deleteStatus] = self::googleRequest('DELETE', self::googleEventsUrl($settings['calendar_id'], $extraId), $token, null);
                if (in_array($deleteStatus, [200, 204, 410], true)) {
                    $removed++;
                }
            }
        }

        foreach ($events as $event) {
            $key = (string) ($event['ical_key'] ?? '');
            $groupKey = self::planDuplicateKey((string) $event['name'], (string) $event['event_date']);
            if ($key === '' && isset($existing[$groupKey]) && preg_match('~^[a-z0-9]+$~', $existing[$groupKey]) && ! isset($appIds[$existing[$groupKey]])) {
                $save($existing[$groupKey].'@google.com', $event['id']);
                $appIds[$existing[$groupKey]] = true;
                $skipped++;

                continue;
            }
            if ($key === '') {
                $googleId = bin2hex(random_bytes(10));
                [$status, $response] = self::googleRequest('POST', self::googleEventsUrl($settings['calendar_id']), $token, self::googleEventBody($event) + ['id' => $googleId]);
                if ($status === 404) {
                    throw new RuntimeException('Kalendář nebyl nalezen. Zkontrolujte ID kalendáře a sdílení se servisním účtem.');
                }
                if ($status === 403) {
                    throw new RuntimeException('Servisní účet nemá právo zapisovat do kalendáře (sdílejte kalendář s právem „Provádět změny událostí“).');
                }
                if ($status !== 200) {
                    throw new RuntimeException('Google odmítl vytvořit akci „'.$event['name'].'“: '.($response['error']['message'] ?? 'HTTP '.$status));
                }
                $save($googleId.'@google.com', $event['id']);
                $created++;
            } elseif (($googleId = self::googleEventIdFromKey($key)) !== '') {
                [$status] = self::googleRequest('PATCH', self::googleEventsUrl($settings['calendar_id'], $googleId), $token, self::googleEventBody($event));
                if ($status === 200) {
                    $updated++;
                } else {
                    $skipped++;
                }
            } else {
                $skipped++;
            }
        }

        return ['created' => $created, 'updated' => $updated, 'skipped' => $skipped, 'removed' => $removed, 'name' => (string) ($info['summary'] ?? '')];
    }

    public static function deleteEventFromGoogle(?string $key): void
    {
        $googleId = self::googleEventIdFromKey($key);
        if ($googleId === '' || ! self::planGoogleConfigured()) {
            return;
        }
        $settings = self::planGoogleSettings();
        self::googleRequest('DELETE', self::googleEventsUrl($settings['calendar_id'], $googleId), self::googleAccessToken($settings['key_json']), null);
    }

    public static function calendarConfigured(): bool
    {
        return self::calendarSettings()['calendar_ics_url'] !== '';
    }

    public static function calendarTimezone(): DateTimeZone
    {
        return new DateTimeZone('Europe/Prague');
    }

    public static function calendarHttpGet(string $url): string
    {
        if (! preg_match('~^https://~i', $url)) {
            throw new RuntimeException('Adresa kalendáře musí začínat https://.');
        }

        try {
            $response = Http::timeout(10)->withOptions([
                'allow_redirects' => ['max' => 3, 'protocols' => ['https']],
            ])->get($url);
        } catch (Throwable) {
            throw new RuntimeException('Kalendář se nepodařilo stáhnout (HTTP 0).');
        }
        if ($response->status() !== 200) {
            throw new RuntimeException('Kalendář se nepodařilo stáhnout (HTTP '.$response->status().').');
        }

        return $response->body();
    }

    public static function icsUnescape(string $value): string
    {
        return str_replace(['\\n', '\\N', '\\,', '\\;', '\\\\'], ["\n", "\n", ',', ';', '\\'], $value);
    }

    /**
     * @return array{0: DateTimeImmutable, 1: bool}|null
     */
    public static function icsDate(string $value, array $params): ?array
    {
        $zone = self::calendarTimezone();
        $value = trim($value);

        if (preg_match('/^(\d{4})(\d{2})(\d{2})$/', $value, $m)) {
            return [new DateTimeImmutable("{$m[1]}-{$m[2]}-{$m[3]} 00:00:00", $zone), true];
        }
        if (! preg_match('/^(\d{4})(\d{2})(\d{2})T(\d{2})(\d{2})(\d{2})(Z?)$/', $value, $m)) {
            return null;
        }

        $text = "{$m[1]}-{$m[2]}-{$m[3]} {$m[4]}:{$m[5]}:{$m[6]}";
        try {
            if ($m[7] === 'Z') {
                return [(new DateTimeImmutable($text, new DateTimeZone('UTC')))->setTimezone($zone), false];
            }
            $source = isset($params['TZID']) ? new DateTimeZone($params['TZID']) : $zone;

            return [(new DateTimeImmutable($text, $source))->setTimezone($zone), false];
        } catch (Throwable) {
            return [new DateTimeImmutable($text, $zone), false];
        }
    }

    /**
     * @return array<int, array<string, array<int, array{params: array<string, string>, value: string}>>>
     */
    public static function icsEvents(string $ics): array
    {
        $ics = preg_replace("/\r?\n[ \t]/", '', $ics);
        $events = [];

        if (! preg_match_all('/BEGIN:VEVENT(.*?)END:VEVENT/s', $ics, $blocks)) {
            return [];
        }

        foreach ($blocks[1] as $block) {
            $event = [];
            foreach (preg_split('/\r?\n/', $block) as $line) {
                if (! preg_match('/^([A-Z-]+)((?:;[^:]*)?):(.*)$/', $line, $m)) {
                    continue;
                }
                $params = [];
                foreach (array_filter(explode(';', ltrim($m[2], ';'))) as $part) {
                    [$name, $value] = array_pad(explode('=', $part, 2), 2, '');
                    $params[strtoupper($name)] = trim($value, '"');
                }
                $event[$m[1]][] = ['params' => $params, 'value' => $m[3]];
            }
            $events[] = $event;
        }

        return $events;
    }

    /**
     * @return array<string, string>
     */
    public static function icsRuleParts(string $rule): array
    {
        $parts = [];
        foreach (explode(';', $rule) as $part) {
            [$name, $value] = array_pad(explode('=', $part, 2), 2, '');
            $parts[strtoupper($name)] = $value;
        }

        return $parts;
    }

    /**
     * Rozbalí opakování (DAILY, WEEKLY vč. BYDAY, MONTHLY vč. "první neděle v měsíci", YEARLY)
     * do zadaného okna. Složitější pravidla se nepodporují.
     *
     * @return DateTimeImmutable[]
     */
    public static function expandRule(DateTimeImmutable $start, string $rule, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rule = self::icsRuleParts($rule);
        $freq = $rule['FREQ'] ?? '';
        $interval = max(1, (int) ($rule['INTERVAL'] ?? 1));
        $count = isset($rule['COUNT']) ? (int) $rule['COUNT'] : null;
        $until = null;
        if (isset($rule['UNTIL'])) {
            $parsed = self::icsDate($rule['UNTIL'], []);
            $until = $parsed ? $parsed[0]->setTime(23, 59, 59) : null;
        }

        $days = ['MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6, 'SU' => 7];
        $names = [1 => 'monday', 2 => 'tuesday', 3 => 'wednesday', 4 => 'thursday', 5 => 'friday', 6 => 'saturday', 7 => 'sunday'];
        $byDay = array_filter(explode(',', $rule['BYDAY'] ?? ''));
        $time = $start->format('H:i:s');

        $candidates = [];
        $period = 0;
        while ($period < 1200) {
            $base = match ($freq) {
                'DAILY' => $start->modify('+'.($period * $interval).' days'),
                'WEEKLY' => $start->modify('+'.($period * $interval).' weeks'),
                'MONTHLY' => $start->modify('first day of this month')->modify('+'.($period * $interval).' months'),
                'YEARLY' => $start->modify('+'.($period * $interval).' years'),
                default => null,
            };
            if ($base === null) {
                return [];
            }
            $period++;

            $batch = [];
            if ($freq === 'WEEKLY' && $byDay) {
                $monday = $base->modify('monday this week');
                foreach ($byDay as $code) {
                    $dayNumber = $days[substr($code, -2)] ?? null;
                    if ($dayNumber) {
                        $batch[] = $monday->modify('+'.($dayNumber - 1).' days')->setTime(...array_map('intval', explode(':', $time)));
                    }
                }
            } elseif ($freq === 'MONTHLY' && $byDay) {
                foreach ($byDay as $code) {
                    if (! preg_match('/^(-?\d)?(MO|TU|WE|TH|FR|SA|SU)$/', $code, $m)) {
                        continue;
                    }
                    $ordinal = $m[1] === '' ? 1 : (int) $m[1];
                    $monthText = $base->format('F Y');
                    $day = $names[$days[$m[2]]];
                    $date = $ordinal > 0
                        ? new DateTimeImmutable(['', 'first', 'second', 'third', 'fourth', 'fifth'][min($ordinal, 5)]." $day of $monthText", $start->getTimezone())
                        : new DateTimeImmutable("last $day of $monthText", $start->getTimezone());
                    if ($date->format('Y-m') === $base->format('Y-m')) {
                        $batch[] = $date->setTime(...array_map('intval', explode(':', $time)));
                    }
                }
            } elseif ($freq === 'MONTHLY') {
                $day = (int) $start->format('j');
                if ($day <= (int) $base->format('t')) {
                    $batch[] = $base->setDate((int) $base->format('Y'), (int) $base->format('n'), $day)->setTime(...array_map('intval', explode(':', $time)));
                }
            } else {
                $batch[] = $base;
            }

            sort($batch);
            foreach ($batch as $candidate) {
                if ($candidate < $start) {
                    continue;
                }
                $candidates[] = $candidate;
            }

            $last = $base;
            if (($until && $last > $until) || $last > $to->modify('+1 month')) {
                break;
            }
            if ($count !== null && count($candidates) >= $count) {
                break;
            }
        }

        $result = [];
        foreach ($candidates as $index => $candidate) {
            if ($count !== null && $index >= $count) {
                break;
            }
            if ($until && $candidate > $until) {
                break;
            }
            if ($candidate >= $from && $candidate <= $to) {
                $result[] = $candidate;
            }
        }

        return $result;
    }

    /**
     * @return array<int, array{key: string, title: string, start: DateTimeImmutable, end: ?DateTimeImmutable, all_day: bool, location: string, description: string}>
     */
    public static function parseIcs(string $ics, DateTimeImmutable $from, DateTimeImmutable $to): array
    {
        $rawEvents = self::icsEvents($ics);
        $overrides = [];
        $masters = [];

        foreach ($rawEvents as $raw) {
            $status = strtoupper($raw['STATUS'][0]['value'] ?? '');
            $uid = $raw['UID'][0]['value'] ?? '';
            $startRaw = $raw['DTSTART'][0] ?? null;
            if ($uid === '' || ! $startRaw) {
                continue;
            }
            $start = self::icsDate($startRaw['value'], $startRaw['params']);
            if (! $start) {
                continue;
            }
            $endRaw = $raw['DTEND'][0] ?? null;
            $end = $endRaw ? (self::icsDate($endRaw['value'], $endRaw['params'])[0] ?? null) : null;

            $event = [
                'uid' => $uid,
                'title' => trim(self::icsUnescape($raw['SUMMARY'][0]['value'] ?? '')),
                'location' => trim(self::icsUnescape($raw['LOCATION'][0]['value'] ?? '')),
                'description' => trim(self::icsUnescape($raw['DESCRIPTION'][0]['value'] ?? '')),
                'start' => $start[0],
                'end' => $end,
                'all_day' => $start[1],
                'cancelled' => $status === 'CANCELLED',
                'rule' => $raw['RRULE'][0]['value'] ?? null,
                'exdates' => [],
            ];

            foreach ($raw['EXDATE'] ?? [] as $exdate) {
                foreach (explode(',', $exdate['value']) as $value) {
                    $parsed = self::icsDate($value, $exdate['params']);
                    if ($parsed) {
                        $event['exdates'][$parsed[0]->format('Y-m-d')] = true;
                    }
                }
            }

            if (isset($raw['RECURRENCE-ID'][0])) {
                $original = self::icsDate($raw['RECURRENCE-ID'][0]['value'], $raw['RECURRENCE-ID'][0]['params']);
                if ($original) {
                    $overrides[$uid.'@'.$original[0]->format('Y-m-d')] = $event;
                }

                continue;
            }
            $masters[] = $event;
        }

        $result = [];
        $add = static function (array $event, DateTimeImmutable $start, string $originalDate) use (&$result, $from, $to): void {
            if ($event['cancelled'] || $start < $from || $start > $to) {
                return;
            }
            $end = $event['end'] ? $start->add($event['start']->diff($event['end'])) : null;
            $result[] = [
                'key' => $event['uid'].'@'.$originalDate,
                'title' => $event['title'],
                'start' => $start,
                'end' => $end,
                'all_day' => $event['all_day'],
                'location' => $event['location'],
                'description' => $event['description'],
            ];
        };

        foreach ($masters as $event) {
            $occurrences = $event['rule'] ? self::expandRule($event['start'], $event['rule'], $from, $to) : [$event['start']];
            foreach ($occurrences as $occurrence) {
                $date = $occurrence->format('Y-m-d');
                if (isset($event['exdates'][$date])) {
                    continue;
                }
                if (isset($overrides[$event['uid'].'@'.$date])) {
                    $override = $overrides[$event['uid'].'@'.$date];
                    $add($override, $override['start'], $date);

                    continue;
                }
                $add($event, $occurrence, $date);
            }
        }

        usort($result, static fn (array $a, array $b): int => $a['start'] <=> $b['start']);

        return $result;
    }

    /**
     * Události kalendáře od -120 do +240 dnů. Výsledek se 10 minut cachuje; při výpadku Googlu se
     * použije poslední stažená verze.
     *
     * @return array<int, array{key: string, title: string, start: DateTimeImmutable, end: ?DateTimeImmutable, all_day: bool, location: string, description: string}>
     */
    public static function calendarEvents(bool $refresh = false): array
    {
        $settings = self::calendarSettings();
        $url = $settings['calendar_ics_url'];
        $freshKey = 'calendar.ics.'.md5($url);
        $staleKey = $freshKey.'.stale';

        $ics = $refresh ? null : Cache::get($freshKey);

        if (! is_string($ics)) {
            try {
                $ics = self::calendarHttpGet($url);
                Cache::put($freshKey, $ics, 600);
                Cache::forever($staleKey, $ics);
            } catch (Throwable $exception) {
                $ics = Cache::get($staleKey);
                if (! is_string($ics)) {
                    throw $exception;
                }
            }
        }

        $now = new DateTimeImmutable('now', self::calendarTimezone());
        $events = self::parseIcs($ics, $now->modify('-120 days')->setTime(0, 0), $now->modify('+240 days'));

        $filter = $settings['calendar_filter'];
        if ($filter !== '') {
            $events = array_values(array_filter(
                $events,
                static fn (array $event): bool => mb_stripos($event['title'], $filter) !== false
            ));
        }

        return $events;
    }
}
