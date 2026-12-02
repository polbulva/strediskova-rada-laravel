<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Rozpis schůzek družin v klubovnách po sezónách.
 */
class Schedule
{
    public const WEEKDAYS = [1 => 'Pondělí', 2 => 'Úterý', 3 => 'Středa', 4 => 'Čtvrtek', 5 => 'Pátek', 6 => 'Sobota', 7 => 'Neděle'];

    public static function previousSeason(string $season): string
    {
        $start = (int) substr($season, 0, 4) - 1;

        return $start.'/'.($start + 1);
    }

    /**
     * Sezóny s daty + aktuální a následující, nejnovější první.
     *
     * @return array<int, string>
     */
    public static function scheduleSeasons(string $current): array
    {
        $seasons = DB::table('group_meetings')->distinct()->pluck('season')->all();
        $start = (int) substr($current, 0, 4);
        $seasons[] = $current;
        $seasons[] = ($start + 1).'/'.($start + 2);
        $seasons = array_values(array_unique($seasons));
        rsort($seasons);

        return $seasons;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function loadGroupMeetings(string $season): array
    {
        return DB::table('group_meetings as g')
            ->leftJoin('lookups as c', 'c.id', '=', 'g.category_id')
            ->leftJoin('lookups as r', 'r.id', '=', 'g.clubroom_id')
            ->where('g.season', $season)
            ->select('g.*', 'c.label as category_label', 'r.label as clubroom_label')
            ->orderBy('g.weekday')
            ->orderByRaw('g.time_from IS NULL')
            ->orderBy('g.time_from')
            ->orderBy('g.group_name')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * @param  array<string, mixed>  $in
     * @return string|null chybová zpráva
     */
    public static function saveGroupMeeting(string $season, array $in): ?string
    {
        $name = mb_substr(trim((string) ($in['group_name'] ?? '')), 0, 255);
        $weekday = (int) ($in['weekday'] ?? 0);
        $from = trim((string) ($in['time_from'] ?? ''));
        $to = trim((string) ($in['time_to'] ?? ''));

        if ($name === '' || ! isset(self::WEEKDAYS[$weekday]) || ! Format::isValidSeason($season)) {
            return 'Vyplňte název družiny a den.';
        }
        if (($from !== '' && ! Format::isValidTime($from)) || ($to !== '' && ! Format::isValidTime($to))) {
            return 'Zkontrolujte zadaný čas.';
        }

        $values = [
            'clubroom_id' => Lookups::idOrNull('clubroom', $in['clubroom_id'] ?? ''),
            'weekday' => $weekday,
            'time_from' => $from ?: null,
            'time_to' => $to ?: null,
            'group_name' => $name,
            'category_id' => Lookups::idOrNull('category', $in['category_id'] ?? ''),
            'age_text' => mb_substr(trim((string) ($in['age_text'] ?? '')), 0, 100),
            'leaders' => mb_substr(trim((string) ($in['leaders'] ?? '')), 0, 255),
        ];

        if (ctype_digit((string) ($in['id'] ?? '')) && (int) $in['id'] > 0) {
            DB::table('group_meetings')->where('id', (int) $in['id'])->where('season', $season)->update($values);
        } else {
            DB::table('group_meetings')->insert($values + ['season' => $season]);
        }

        return null;
    }

    public static function deleteGroupMeeting(int $id): void
    {
        DB::table('group_meetings')->where('id', $id)->delete();
    }

    public static function moveGroupMeeting(int $id, int $weekday, mixed $clubroom): bool
    {
        if (! isset(self::WEEKDAYS[$weekday])) {
            return false;
        }
        DB::table('group_meetings')->where('id', $id)
            ->update(['weekday' => $weekday, 'clubroom_id' => Lookups::idOrNull('clubroom', $clubroom)]);

        return true;
    }

    /**
     * Zkopíruje schůzky z jedné sezóny do druhé. Vrací počet zkopírovaných řádků.
     */
    public static function copySeason(string $from, string $to): int
    {
        return DB::affectingStatement(
            'INSERT INTO group_meetings (season, clubroom_id, weekday, time_from, time_to, group_name, category_id, age_text, leaders)
             SELECT ?, clubroom_id, weekday, time_from, time_to, group_name, category_id, age_text, leaders
             FROM group_meetings WHERE season = ?',
            [$to, $from]
        );
    }

    /**
     * Klubovny a schůzky sezóny pro rozpis v zápisu; null, když se nepodařilo načíst.
     *
     * @return array{clubrooms: array<int, array<string, mixed>>, meetings: array<int, array<string, mixed>>}|null
     */
    public static function seasonData(string $season): ?array
    {
        try {
            return ['clubrooms' => Lookups::load('clubroom'), 'meetings' => self::loadGroupMeetings($season)];
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Rozpis po klubovnách a dnech (Po–Pá vždy, víkend jen se schůzkami). Bez úprav se klubovny
     * bez schůzek vynechají; schůzky bez klubovny jsou v sekci „Bez klubovny“ s ID 0.
     *
     * @param  array<int, array<string, mixed>>  $clubrooms
     * @param  array<int, array<string, mixed>>  $meetings
     * @return array<int, array{label: string, days: array<int, array<int, array<string, mixed>>>}>
     */
    public static function timetableSections(array $clubrooms, array $meetings, bool $editable): array
    {
        $byRoom = [];
        foreach ($meetings as $meeting) {
            $byRoom[(int) $meeting['clubroom_id']][(int) $meeting['weekday']][] = $meeting;
        }
        $labels = [];
        foreach ($clubrooms as $room) {
            $labels[(int) $room['id']] = $room['label'];
        }
        if (isset($byRoom[0])) {
            $labels[0] = 'Bez klubovny';
        }

        $sections = [];
        foreach ($labels as $roomId => $label) {
            if (! $editable && empty($byRoom[$roomId])) {
                continue;
            }
            $days = [];
            foreach ([1, 2, 3, 4, 5, 6, 7] as $day) {
                if ($day <= 5 || ! empty($byRoom[$roomId][$day])) {
                    $days[$day] = $byRoom[$roomId][$day] ?? [];
                }
            }
            $sections[$roomId] = ['label' => $label, 'days' => $days];
        }

        return $sections;
    }

    /**
     * Rozpis pro PDF (Dompdf nezná CSS grid): jen klubovny a dny se schůzkami; schůzky z klubovny,
     * která v číselníku není, jsou v sekci „Bez klubovny“.
     *
     * @param  array<int, array<string, mixed>>  $clubrooms
     * @param  array<int, array<string, mixed>>  $meetings
     * @return array<int, array{label: string, days: array<string, array<int, array<string, mixed>>>}>
     */
    public static function pdfSections(array $clubrooms, array $meetings): array
    {
        $labels = [];
        foreach ($clubrooms as $room) {
            $labels[(int) $room['id']] = $room['label'];
        }
        $byRoom = [];
        foreach ($meetings as $meeting) {
            $byRoom[(int) $meeting['clubroom_id']][(int) $meeting['weekday']][] = $meeting;
            $labels[(int) $meeting['clubroom_id']] ??= 'Bez klubovny';
        }

        $sections = [];
        foreach ($labels as $roomId => $label) {
            if (empty($byRoom[$roomId])) {
                continue;
            }
            $days = [];
            foreach (self::WEEKDAYS as $day => $dayName) {
                if (! empty($byRoom[$roomId][$day])) {
                    $days[$dayName] = $byRoom[$roomId][$day];
                }
            }
            $sections[$roomId] = ['label' => $label, 'days' => $days];
        }

        return $sections;
    }

    /**
     * Čas schůzky „16:00–17:30“ (nebo jen začátek); prázdný, když čas není zadán.
     *
     * @param  array<string, mixed>  $meeting
     */
    public static function timeRange(array $meeting): string
    {
        if (! $meeting['time_from']) {
            return '';
        }

        return substr($meeting['time_from'], 0, 5).($meeting['time_to'] ? '–'.substr($meeting['time_to'], 0, 5) : '');
    }

    /**
     * Kategorie a věk schůzky, např. „Vlče · 1.–3. třída“.
     *
     * @param  array<string, mixed>  $meeting
     */
    public static function meetingMeta(array $meeting): string
    {
        return trim(($meeting['category_label'] ?? '').($meeting['age_text'] !== '' ? ' · '.$meeting['age_text'] : ''), ' ·');
    }

    /** Barva okraje karty podle kategorie (odstín HSL). */
    public static function cardHue(array $meeting): int
    {
        return $meeting['category_id'] ? ((int) $meeting['category_id'] * 67) % 360 : 150;
    }

    /**
     * Údaje schůzky pro dialog úprav (data-sch-json na kartě).
     *
     * @param  array<string, mixed>  $meeting
     * @return array<string, mixed>
     */
    public static function cardData(array $meeting): array
    {
        return [
            'id' => (int) $meeting['id'],
            'clubroom_id' => $meeting['clubroom_id'],
            'weekday' => (int) $meeting['weekday'],
            'time_from' => $meeting['time_from'] ? substr($meeting['time_from'], 0, 5) : '',
            'time_to' => $meeting['time_to'] ? substr($meeting['time_to'], 0, 5) : '',
            'group_name' => $meeting['group_name'],
            'category_id' => $meeting['category_id'],
            'age_text' => $meeting['age_text'],
            'leaders' => $meeting['leaders'],
        ];
    }

    /**
     * Klubovna každé družiny (přes její oddíl) – dialog podle ní nabízí družiny vybrané klubovny.
     *
     * @param  array<int, array<string, mixed>>  $groups
     * @return array<string, int>
     */
    public static function groupRooms(array $groups): array
    {
        $roomOfGroup = [];
        try {
            $unitRoom = [];
            foreach (Lookups::load('unit') as $unit) {
                $unitRoom[(int) $unit['id']] = (int) $unit['parent_id'];
            }
            foreach ($groups as $group) {
                $roomOfGroup[$group['label']] = $unitRoom[(int) $group['parent_id']] ?? 0;
            }
        } catch (Throwable) {
            // nabídka družin podle klubovny je jen pomocná
        }

        return $roomOfGroup;
    }
}
