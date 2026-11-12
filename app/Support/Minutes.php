<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Zápisy ze střediskové rady: osnova, vykreslení řádků formuláře, načtení a uložení.
 */
class Minutes
{
    public const DEFAULT_AGENDA = [
        [1, 'Zprávy z VOJ'],
        [1, 'Družinové záležitosti'],
        [2, 'Vedoucí družin a družiny'],
        [2, 'Informace z oddílů'],
        [2, 'Výpravy'],
        [1, 'Roverský kmen'],
        [1, 'Prezentace střediska'],
        [1, 'Hospodaření'],
        [1, 'Dotace'],
        [1, 'Vzdělávání činovníků'],
        [2, 'Čekatelské zkoušky'],
        [2, 'Vůdcovky'],
        [2, 'Zdravoťák'],
        [1, 'Chata'],
        [2, 'Oprava a údržba'],
        [2, 'Úklid na chatě'],
        [2, 'Rezervace'],
        [1, 'Proběhlé akce'],
        [1, 'Nejbližší chystané akce'],
        [1, 'Různé'],
    ];

    public const MAX_ITEM_LEVEL = 5;

    public const CLOSING_TEXT = 'Díky všem za účast na radě, poznamenejte si prosím všechny akce do svých diářů (mobilů, facebooků atd.).';

    public static function nextMeetingNumber(string $season): int
    {
        return (int) DB::table('meetings')->where('season', $season)->max('meeting_number') + 1;
    }

    public static function linkify(string $escaped): string
    {
        return preg_replace(
            '~(https?://[^\s<]+)~i',
            '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>',
            $escaped
        );
    }

    /** Každý řádek je odrážka; odsazení (2 mezery) vytvoří podbod. */
    public static function renderPlainNotes(?string $notes): string
    {
        $html = '';
        $previous = -1;

        foreach (preg_split('/\R/u', (string) $notes) as $line) {
            if (trim($line) === '') {
                continue;
            }
            preg_match('/^([ \t]*)(?:[-•*]\s+)?(.*)$/u', $line, $match);
            $width = strlen(str_replace("\t", '  ', $match[1]));
            $depth = min(2, intdiv($width, 2), $previous + 1);

            if ($depth > $previous) {
                $html .= '<ul><li>';
            } else {
                $html .= str_repeat('</li></ul>', $previous - $depth).'</li><li>';
            }
            $html .= self::linkify(e(trim($match[2])));
            $previous = $depth;
        }

        return $previous >= 0 ? $html.str_repeat('</li></ul>', $previous + 1) : '';
    }

    public static function itemKey(int $level, string $title): string
    {
        return $level.'|'.mb_strtolower(trim($title));
    }

    /**
     * @return array<string, mixed>
     */
    public static function emptyItem(int $level, string $title, string $type = ''): array
    {
        return ['level' => $level, 'title' => $title, 'item_type' => $type, 'notes' => '', 'carry_over' => 0, 'carried' => 0];
    }

    /**
     * Základ nové osnovy je výchozí program; body označené v minulém zápisu
     * "řešit na další radě" z něj přebírají obsah, ostatní se přidají navíc.
     *
     * @param  array<int, array<string, mixed>>  $previousItems
     * @param  array<int, array<int, mixed>>|null  $template
     * @return array<int, array<string, mixed>>
     */
    public static function buildAgenda(array $previousItems, ?array $template = null): array
    {
        $items = [];
        $always = [];
        foreach ($template ?? self::DEFAULT_AGENDA as $row) {
            $item = self::emptyItem((int) $row[0], $row[1], RichText::itemTypeOrEmpty($row[3] ?? RichText::guessItemType($row[1])));
            if (! empty($row[2])) {
                $item['carry_over'] = 1;
                $always[self::itemKey($item['level'], $item['title'])] = true;
            }
            $items[] = $item;
        }

        $pathOf = static function (array $list): array {
            $stack = [];
            $paths = [];
            foreach ($list as $index => $item) {
                $level = (int) $item['level'];
                $stack = array_slice($stack, 0, $level - 1);
                $stack[$level - 1] = mb_strtolower(trim($item['title']));
                $paths[$index] = implode('>', $stack);
            }

            return $paths;
        };

        $subtreeEnd = static function (array $list, int $index): int {
            $level = (int) $list[$index]['level'];
            $end = $index + 1;
            while ($end < count($list) && (int) $list[$end]['level'] > $level) {
                $end++;
            }

            return $end;
        };

        $stack = [];
        foreach ($previousItems as $previous) {
            $level = max(1, min(self::MAX_ITEM_LEVEL, (int) $previous['level']));
            $stack = array_slice($stack, 0, $level - 1);
            $stack[$level - 1] = $previous['title'];
            $isAlways = isset($always[self::itemKey($level, $previous['title'])]);
            if (! $previous['carry_over'] && ! $isAlways) {
                continue;
            }

            $carried = [
                'level' => $level,
                'title' => $previous['title'],
                'item_type' => RichText::itemTypeOrEmpty($previous['item_type'] ?? ''),
                'notes' => (string) $previous['notes'],
                'carry_over' => $isAlways ? 1 : 0,
                'carried' => 1,
            ];

            $key = implode('>', array_map(static fn (string $s): string => mb_strtolower(trim($s)), $stack));
            $existing = array_search($key, $pathOf($items), true);
            if ($existing !== false) {
                $carried['item_type'] = $items[$existing]['item_type'];
                $items[$existing] = $carried;

                continue;
            }

            // Chybějící nadřazené body se doplní a podbod se vloží na konec jejich větve.
            $insertAt = count($items);
            for ($depth = 1; $depth < $level; $depth++) {
                $ancestorKey = implode('>', array_map(
                    static fn (string $s): string => mb_strtolower(trim($s)),
                    array_slice($stack, 0, $depth)
                ));
                $ancestor = array_search($ancestorKey, $pathOf($items), true);
                if ($ancestor === false) {
                    array_splice($items, $insertAt, 0, [self::emptyItem($depth, $stack[$depth - 1], RichText::guessItemType($stack[$depth - 1]))]);
                    $ancestor = $insertAt;
                }
                $insertAt = $subtreeEnd($items, $ancestor);
            }
            array_splice($items, $insertAt, 0, [$carried]);
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function numberedItems(array $items): array
    {
        $result = [];
        $counters = array_fill(1, self::MAX_ITEM_LEVEL, 0);
        foreach ($items as $item) {
            $level = max(1, min(self::MAX_ITEM_LEVEL, (int) $item['level']));
            $counters[$level]++;
            for ($deeper = $level + 1; $deeper <= self::MAX_ITEM_LEVEL; $deeper++) {
                $counters[$deeper] = 0;
            }
            $n = $counters[$level];
            $item['label'] = match ($level) {
                1 => $n.'.',
                2 => chr(96 + min($n, 26)).')',
                3 => $n.')',
                4 => '('.chr(96 + min($n, 26)).')',
                default => '–',
            };
            $result[] = $item;
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $item
     * @param  array{trips: array, units: array, groups: array}|null  $tripContext
     */
    public static function renderItemRow(string $index, array $item, ?array $tripContext = null, ?string $timetableHtml = null, string $extraHtml = ''): string
    {
        $level = (int) ($item['level'] ?? 1);
        $carry = ! empty($item['carry_over']) ? ' checked' : '';
        $badge = ! empty($item['carried'])
            ? '<span class="badge">Převzato z minulé rady</span>'
            : '';

        return '<div class="item-row" data-level="'.$level.'">'
            .'<div class="item-head">'
            .'<button type="button" class="collapse-toggle" data-action="toggle" title="Sbalit / rozbalit podbody">'.icon('expand_more').'<span class="collapse-count"></span></button>'
            .'<input type="hidden" data-field="level" value="'.$level.'">'
            .'<input type="hidden" data-field="type" value="'.e(RichText::itemTypeOrEmpty($item['item_type'] ?? '')).'">'
            .'<input type="text" data-field="title" name="items['.e($index).'][title]" maxlength="255" placeholder="Název bodu" value="'.e($item['title'] ?? '').'">'
            .'<div class="item-actions">'
            .'<button type="button" data-action="up" title="Posunout nahoru (i s podbody)">'.icon('arrow_upward').'</button>'
            .'<button type="button" data-action="down" title="Posunout dolů (i s podbody)">'.icon('arrow_downward').'</button>'
            .'<button type="button" data-action="outdent" title="Zrušit odsazení (bod)">'.icon('format_indent_decrease').'</button>'
            .'<button type="button" data-action="indent" title="Odsadit (podbod)">'.icon('format_indent_increase').'</button>'
            .'<button type="button" data-action="remove" title="Odebrat">'.icon('close').'</button>'
            .'</div></div>'
            .RichText::renderRichEditor($item['notes'] ?? '')
            .($tripContext ? '<div class="item-trips"><strong>Výpravy</strong>'.Trips::renderTripsEditor($tripContext['trips'], $tripContext['units'], $tripContext['groups']).'</div>' : '')
            .$extraHtml
            .($timetableHtml !== null ? '<details class="form-timetable" open><summary>Rozpis schůzek družin</summary>'.$timetableHtml.'</details>' : '')
            .'<div class="item-foot"><label class="check"><input type="checkbox" data-field="carry" name="items['.e($index).'][carry]" value="1"'.$carry.'> Řešit na další radě</label>'.$badge.'</div>'
            .'</div>';
    }

    /**
     * @param  array<string, mixed>  $resolution
     */
    public static function renderResolutionRow(string $index, array $resolution): string
    {
        $field = static fn (string $name): string => e(isset($resolution[$name]) ? (string) $resolution[$name] : '');

        return '<div class="resolution-row">'
            .'<textarea data-field="text" name="resolutions['.e($index).'][text]" rows="2" placeholder="Znění usnesení">'.$field('text').'</textarea>'
            .'<div class="votes">'
            .'<label>Pro <input type="number" min="0" data-field="for" name="resolutions['.e($index).'][for]" value="'.$field('for').'"></label>'
            .'<label>Proti <input type="number" min="0" data-field="against" name="resolutions['.e($index).'][against]" value="'.$field('against').'"></label>'
            .'<label>Zdržel se <input type="number" min="0" data-field="abstain" name="resolutions['.e($index).'][abstain]" value="'.$field('abstain').'"></label>'
            .'<button type="button" data-action="remove" title="Odebrat">'.icon('close').'</button>'
            .'</div></div>';
    }

    public static function validSignature(string $value): ?string
    {
        return strlen($value) < 300000 && preg_match('~^data:image/png;base64,[A-Za-z0-9+/=]+$~', $value) ? $value : null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function loadMeeting(int $id): ?array
    {
        $row = DB::table('meetings')->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $meeting = (array) $row;

        $rows = static fn (string $table): array => DB::table($table)->where('meeting_id', $id)->orderBy('position')
            ->get()->map(fn ($r) => (array) $r)->all();
        $meeting['items'] = $rows('meeting_items');
        $meeting['resolutions'] = $rows('meeting_resolutions');

        try {
            $meeting['events_upcoming'] = Events::loadMeetingEvents($id, 'upcoming');
            $meeting['events_past'] = Events::loadMeetingEvents($id, 'past');
        } catch (Throwable) {
            $meeting['events_upcoming'] = $meeting['events_past'] = [];
        }

        try {
            $meeting['trips'] = Trips::loadMeetingTrips($id);
        } catch (Throwable) {
            $meeting['trips'] = [];
        }

        return $meeting;
    }

    /**
     * @param  array<string, mixed>  $v
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $resolutions
     */
    public static function saveMeeting(?int $id, array $v, array $items, array $resolutions, array $upcomingEvents = [], array $pastEvents = [], array $loadedEventIds = [], array $trips = []): int
    {
        $data = [
            'meeting_number' => (int) $v['meeting_number'],
            'season' => Format::season($v['meeting_date']),
            'meeting_date' => $v['meeting_date'],
            'time_from' => $v['time_from'] ?: null,
            'time_to' => $v['time_to'] ?: null,
            'place' => $v['place'],
            'attendees' => $v['attendees'] ?: null,
            'online_attendees' => $v['online_attendees'] ?: null,
            'absentees' => $v['absentees'] ?: null,
            'next_meeting_date' => $v['next_meeting_date'] ?: null,
            'next_meeting_time' => $v['next_meeting_time'] ?: null,
            'author' => $v['author'] ?: null,
            'verifier' => $v['verifier'] ?: null,
            'author_signature' => self::validSignature($v['author_signature'] ?? ''),
            'verifier_signature' => self::validSignature($v['verifier_signature'] ?? ''),
            'calendar_event_key' => ($v['calendar_event_key'] ?? '') ?: null,
        ];

        return DB::transaction(function () use ($id, $data, $items, $resolutions, $upcomingEvents, $pastEvents, $loadedEventIds, $trips): int {
            if ($id === null) {
                $id = (int) DB::table('meetings')->insertGetId($data);
            } else {
                DB::table('meetings')->where('id', $id)->update($data);
                DB::table('meeting_items')->where('meeting_id', $id)->delete();
                DB::table('meeting_resolutions')->where('meeting_id', $id)->delete();
            }

            foreach ($items as $position => $item) {
                DB::table('meeting_items')->insert([
                    'meeting_id' => $id,
                    'position' => $position,
                    'level' => $item['level'],
                    'title' => $item['title'],
                    'item_type' => RichText::itemTypeOrEmpty($item['item_type'] ?? ''),
                    'notes' => $item['notes'] ?: null,
                    'carry_over' => $item['carry_over'],
                ]);
            }

            foreach ($resolutions as $position => $resolution) {
                DB::table('meeting_resolutions')->insert([
                    'meeting_id' => $id,
                    'position' => $position,
                    'text' => $resolution['text'],
                    'votes_for' => $resolution['for'],
                    'votes_against' => $resolution['against'],
                    'votes_abstain' => $resolution['abstain'],
                ]);
            }

            Events::saveMeetingEvents($id, $upcomingEvents, $pastEvents, $loadedEventIds);
            Trips::saveMeetingTrips($id, $trips);

            return $id;
        });
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function parseItems(mixed $input): array
    {
        $items = [];
        foreach (is_array($input) ? $input : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $title = trim((string) ($row['title'] ?? ''));
            if ($title === '') {
                continue;
            }
            $items[] = [
                'level' => max(1, min(self::MAX_ITEM_LEVEL, (int) ($row['level'] ?? 1))),
                'title' => mb_substr($title, 0, 255),
                'item_type' => RichText::itemTypeOrEmpty($row['type'] ?? ''),
                'notes' => RichText::sanitizeNotesHtml((string) ($row['notes'] ?? '')),
                'carry_over' => ! empty($row['carry']) ? 1 : 0,
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function parseResolutions(mixed $input): array
    {
        $count = static fn (mixed $value): ?int => ($value === null || trim((string) $value) === '' || ! ctype_digit(trim((string) $value)))
            ? null
            : (int) trim((string) $value);

        $resolutions = [];
        foreach (is_array($input) ? $input : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $text = trim((string) ($row['text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $resolutions[] = [
                'text' => $text,
                'for' => $count($row['for'] ?? null),
                'against' => $count($row['against'] ?? null),
                'abstain' => $count($row['abstain'] ?? null),
            ];
        }

        return $resolutions;
    }
}
