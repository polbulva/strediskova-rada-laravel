<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Rozpis schůzek družin a číselníky (kategorie, klubovny, oddíly, družiny).
 */
class Schedule
{
    public const WEEKDAYS = [1 => 'Pondělí', 2 => 'Úterý', 3 => 'Středa', 4 => 'Čtvrtek', 5 => 'Pátek', 6 => 'Sobota', 7 => 'Neděle'];

    /**
     * Typy číselníků editovatelné v administraci.
     *
     * @return array<string, string>
     */
    public static function lookupTypes(): array
    {
        return [
            'category' => 'Kategorie',
            'clubroom' => 'Klubovny',
            'unit' => 'Oddíly',
            'group' => 'Družiny',
        ];
    }

    /**
     * Číselníky s nadřazenou položkou: družina patří k oddílu, oddíl k předvolené klubovně.
     *
     * @return array<string, string>
     */
    public static function lookupParentTypes(): array
    {
        return ['group' => 'unit', 'unit' => 'clubroom'];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function loadLookups(string $type): array
    {
        return DB::table('lookups')
            ->select('id', 'label', 'parent_id')
            ->where('type', $type)
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /**
     * @param  array<int|string, mixed>  $existing  [id => ['label' => ..., 'delete' => ...]] v pořadí zobrazení
     * @param  array<int, mixed>  $new  seznam nových názvů
     * @param  array<int, mixed>  $newParents
     */
    public static function saveLookups(string $type, array $existing, array $new, array $newParents = []): void
    {
        DB::transaction(function () use ($type, $existing, $new, $newParents): void {
            $position = 0;
            $parentType = self::lookupParentTypes()[$type] ?? null;
            foreach ($existing as $id => $row) {
                if (! ctype_digit((string) $id) || ! is_array($row)) {
                    continue;
                }
                $label = mb_substr(trim((string) ($row['label'] ?? '')), 0, 100);
                if (! empty($row['delete']) || $label === '') {
                    DB::table('lookups')->where('id', (int) $id)->where('type', $type)->delete();
                    foreach (self::lookupParentTypes() as $childType => $childParent) {
                        if ($childParent === $type) {
                            DB::table('lookups')->where('type', $childType)->where('parent_id', (int) $id)->update(['parent_id' => null]);
                        }
                    }

                    continue;
                }
                $values = ['label' => $label, 'position' => ++$position];
                if ($parentType !== null) {
                    $values['parent_id'] = self::lookupIdOrNull($parentType, $row['parent'] ?? '');
                }
                DB::table('lookups')->where('id', (int) $id)->where('type', $type)->update($values);
            }
            foreach (array_values($new) as $newIndex => $label) {
                $label = mb_substr(trim((string) $label), 0, 100);
                if ($label !== '') {
                    DB::table('lookups')->insert([
                        'type' => $type,
                        'label' => $label,
                        'position' => ++$position,
                        'parent_id' => $parentType !== null ? self::lookupIdOrNull($parentType, $newParents[$newIndex] ?? '') : null,
                    ]);
                }
            }
        });
    }

    public static function previousSeason(string $season): string
    {
        $start = (int) substr($season, 0, 4) - 1;

        return $start.'/'.($start + 1);
    }

    public static function isValidSeason(string $season): bool
    {
        return (bool) preg_match('~^(\d{4})/(\d{4})$~', $season, $m) && (int) $m[2] === (int) $m[1] + 1;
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

    public static function lookupIdOrNull(string $type, mixed $value): ?int
    {
        if (! ctype_digit((string) $value)) {
            return null;
        }

        return DB::table('lookups')->where('id', (int) $value)->where('type', $type)->exists() ? (int) $value : null;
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

        if ($name === '' || ! isset(self::WEEKDAYS[$weekday]) || ! self::isValidSeason($season)) {
            return 'Vyplňte název družiny a den.';
        }
        if (($from !== '' && ! Format::isValidTime($from)) || ($to !== '' && ! Format::isValidTime($to))) {
            return 'Zkontrolujte zadaný čas.';
        }

        $values = [
            'clubroom_id' => self::lookupIdOrNull('clubroom', $in['clubroom_id'] ?? ''),
            'weekday' => $weekday,
            'time_from' => $from ?: null,
            'time_to' => $to ?: null,
            'group_name' => $name,
            'category_id' => self::lookupIdOrNull('category', $in['category_id'] ?? ''),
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
            ->update(['weekday' => $weekday, 'clubroom_id' => self::lookupIdOrNull('clubroom', $clubroom)]);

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
     * @param  array<string, mixed>  $m
     */
    public static function meetingCardHtml(array $m, bool $editable): string
    {
        $time = $m['time_from'] ? substr($m['time_from'], 0, 5).($m['time_to'] ? '–'.substr($m['time_to'], 0, 5) : '') : '';
        $hue = $m['category_id'] ? ((int) $m['category_id'] * 67) % 360 : 150;
        $data = $editable ? ' draggable="true" data-sch-card data-sch-json="'.e(json_encode([
            'id' => (int) $m['id'],
            'clubroom_id' => $m['clubroom_id'],
            'weekday' => (int) $m['weekday'],
            'time_from' => $m['time_from'] ? substr($m['time_from'], 0, 5) : '',
            'time_to' => $m['time_to'] ? substr($m['time_to'], 0, 5) : '',
            'group_name' => $m['group_name'],
            'category_id' => $m['category_id'],
            'age_text' => $m['age_text'],
            'leaders' => $m['leaders'],
        ], JSON_UNESCAPED_UNICODE)).'" data-sch-id="'.(int) $m['id'].'"' : '';

        $meta = trim(($m['category_label'] ?? '').($m['age_text'] !== '' ? ' · '.$m['age_text'] : ''), ' ·');

        return '<div class="tt-card'.($editable ? ' editable' : '').'" style="border-left-color:hsl('.$hue.',55%,42%)"'.$data.'>'
            .($time !== '' ? '<span class="tt-time">'.e($time).'</span>' : '')
            .'<strong>'.e($m['group_name']).'</strong>'
            .($meta !== '' ? '<span class="tt-meta">'.e($meta).'</span>' : '')
            .($m['leaders'] !== '' ? '<span class="tt-leaders">'.e($m['leaders']).'</span>' : '')
            .'</div>';
    }

    /**
     * Rozpis schůzek ve stylu školního rozpisu, pro každou klubovnu zvlášť.
     *
     * @param  array<int, array<string, mixed>>  $clubrooms
     * @param  array<int, array<string, mixed>>  $meetings
     */
    public static function renderTimetables(array $clubrooms, array $meetings, bool $editable): string
    {
        $byRoom = [];
        foreach ($meetings as $m) {
            $byRoom[(int) $m['clubroom_id']][(int) $m['weekday']][] = $m;
        }

        $sections = [];
        foreach ($clubrooms as $room) {
            $sections[(int) $room['id']] = $room['label'];
        }
        if (isset($byRoom[0])) {
            $sections[0] = 'Bez klubovny';
        }

        $html = '';
        foreach ($sections as $roomId => $roomLabel) {
            if (! $editable && empty($byRoom[$roomId])) {
                continue;
            }
            $days = [1, 2, 3, 4, 5];
            foreach ([6, 7] as $weekend) {
                if (! empty($byRoom[$roomId][$weekend])) {
                    $days[] = $weekend;
                }
            }
            $html .= '<section class="timetable"><h3>'.e($roomLabel).'</h3><div class="tt-grid">';
            foreach ($days as $day) {
                $html .= '<div class="tt-day" data-sch-day="'.$day.'" data-sch-room="'.($roomId ?: '').'">'
                    .'<div class="tt-head"><span>'.self::WEEKDAYS[$day].'</span>'
                    .($editable ? '<button type="button" class="tt-add" data-sch-add title="Přidat schůzku">+</button>' : '')
                    .'</div><div class="tt-body">';
                foreach ($byRoom[$roomId][$day] ?? [] as $m) {
                    $html .= self::meetingCardHtml($m, $editable);
                }
                $html .= '</div></div>';
            }
            $html .= '</div></section>';
        }

        return $html !== '' ? $html : '<p class="muted">Zatím nejsou definovány žádné klubovny. Přidejte je v Administraci → Číselníky.</p>';
    }

    /**
     * @param  array<int, array<string, mixed>>  $clubrooms
     * @param  array<int, array<string, mixed>>  $categories
     * @param  array<int, array<string, mixed>>  $groups
     */
    public static function renderScheduleDialog(string $season, array $clubrooms, array $categories, array $groups = []): string
    {
        $options = static function (array $rows): string {
            $html = '<option value="">–</option>';
            foreach ($rows as $row) {
                $html .= '<option value="'.(int) $row['id'].'">'.e($row['label']).'</option>';
            }

            return $html;
        };
        $days = '';
        foreach (self::WEEKDAYS as $number => $name) {
            $days .= '<option value="'.$number.'">'.$name.'</option>';
        }

        $roomOfGroup = [];
        try {
            $unitRoom = [];
            foreach (self::loadLookups('unit') as $unit) {
                $unitRoom[(int) $unit['id']] = (int) $unit['parent_id'];
            }
            foreach ($groups as $g) {
                $roomOfGroup[$g['label']] = $unitRoom[(int) $g['parent_id']] ?? 0;
            }
        } catch (Throwable) {
            // nabídka družin podle klubovny je jen pomocná
        }

        return '<dialog id="sch-dialog" data-group-rooms="'.e(json_encode($roomOfGroup, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT)).'"><form method="post" action="'.e(route('schedule.store')).'" id="sch-form">'
            .'<input type="hidden" name="_token" value="'.e(csrf_token()).'">'
            .'<input type="hidden" name="season" value="'.e($season).'">'
            .'<input type="hidden" name="id" value="">'
            .'<h3 id="sch-title">Schůzka družiny</h3>'
            .'<label>Družina <input type="text" name="group_name" maxlength="255" list="group-names" required></label>'
            .'<datalist id="group-names">'.implode('', array_map(static fn (array $g): string => '<option value="'.e($g['label']).'">', $groups)).'</datalist>'
            .'<div class="form-grid">'
            .'<label>Klubovna <select name="clubroom_id">'.$options($clubrooms).'</select></label>'
            .'<label>Den <select name="weekday">'.$days.'</select></label>'
            .'<label>Čas od <input type="time" name="time_from"></label>'
            .'<label>Čas do <input type="time" name="time_to"></label>'
            .'<label>Kategorie <select name="category_id">'.$options($categories).'</select></label>'
            .'<label>Věk / třída <input type="text" name="age_text" maxlength="100" placeholder="např. 1.–3. třída"></label>'
            .'</div>'
            .'<label>Vedoucí <input type="text" name="leaders" maxlength="255"></label>'
            .'<div class="dialog-actions">'
            .'<button class="button" type="submit" name="action" value="save">Uložit</button>'
            .'<button class="button danger" type="submit" name="action" value="delete" id="sch-delete" formnovalidate>Smazat</button>'
            .'<button class="button secondary" type="button" id="sch-cancel">Zrušit</button>'
            .'</div></form></dialog>';
    }

    /**
     * Tabulková varianta rozpisu pro PDF (Dompdf nezná CSS grid).
     *
     * @param  array<int, array<string, mixed>>  $clubrooms
     * @param  array<int, array<string, mixed>>  $meetings
     */
    public static function renderTimetablesPdf(array $clubrooms, array $meetings): string
    {
        $sections = [];
        foreach ($clubrooms as $room) {
            $sections[(int) $room['id']] = $room['label'];
        }
        $byRoom = [];
        foreach ($meetings as $m) {
            $byRoom[(int) $m['clubroom_id']][(int) $m['weekday']][] = $m;
            if (! isset($sections[(int) $m['clubroom_id']])) {
                $sections[(int) $m['clubroom_id']] = 'Bez klubovny';
            }
        }

        $html = '';
        foreach ($sections as $roomId => $roomLabel) {
            if (empty($byRoom[$roomId])) {
                continue;
            }
            $html .= '<p class="pdf-room"><strong>'.e($roomLabel).'</strong></p><table class="doc-table"><tbody>';
            foreach (self::WEEKDAYS as $day => $dayName) {
                if (empty($byRoom[$roomId][$day])) {
                    continue;
                }
                $cells = [];
                foreach ($byRoom[$roomId][$day] as $m) {
                    $time = $m['time_from'] ? substr($m['time_from'], 0, 5).($m['time_to'] ? '–'.substr($m['time_to'], 0, 5) : '') : '';
                    $meta = trim(($m['category_label'] ?? '').($m['age_text'] !== '' ? ' · '.$m['age_text'] : ''), ' ·');
                    $cells[] = '<strong>'.e(trim($time.' '.$m['group_name'])).'</strong>'
                        .($meta !== '' ? ' <span class="muted">('.e($meta).')</span>' : '')
                        .($m['leaders'] !== '' ? '<br>'.e($m['leaders']) : '');
                }
                $html .= '<tr><th>'.e($dayName).'</th><td>'.implode('<br><br>', $cells).'</td></tr>';
            }
            $html .= '</tbody></table>';
        }

        return $html;
    }

    /**
     * Rozpis pro zobrazení v zápisu (jen ke čtení, nebo editovatelný s ajaxem).
     */
    public static function renderSeasonTimetables(string $season, bool $forPdf = false, bool $editable = false): string
    {
        try {
            $meetings = self::loadGroupMeetings($season);
            if ($editable && ! $forPdf) {
                return '<div class="tt-wrap" data-tt-live>'.self::renderTimetables(self::loadLookups('clubroom'), $meetings, true).'</div>';
            }
            if (! $meetings) {
                return '<p class="muted">Rozpis schůzek pro sezónu '.e($season).' zatím není vyplněn.</p>';
            }
            if ($forPdf) {
                return self::renderTimetablesPdf(self::loadLookups('clubroom'), $meetings);
            }

            return '<div class="tt-wrap">'.self::renderTimetables(self::loadLookups('clubroom'), $meetings, false).'</div>';
        } catch (Throwable) {
            return '<p class="muted">Rozpis schůzek se nepodařilo načíst.</p>';
        }
    }
}
