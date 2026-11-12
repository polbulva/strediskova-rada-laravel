<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Výpravy zápisu: řádky z formuláře (oddíl, kdy, družina, kam, vedoucí).
 */
class Trips
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public static function parseTripRows(mixed $input): array
    {
        $rows = [];
        foreach (is_array($input) ? $input : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $trip = [
                'unit_id' => ctype_digit((string) ($row['unit_id'] ?? '')) ? (int) $row['unit_id'] : null,
                'date_text' => mb_substr(trim((string) ($row['date_text'] ?? '')), 0, 100),
                'group_id' => ctype_digit((string) ($row['group_id'] ?? '')) ? (int) $row['group_id'] : null,
                'destination' => mb_substr(trim((string) ($row['destination'] ?? '')), 0, 255),
                'leader' => mb_substr(trim((string) ($row['leader'] ?? '')), 0, 255),
            ];
            if ($trip['date_text'] !== '' || $trip['destination'] !== '' || $trip['leader'] !== '' || $trip['group_id'] !== null) {
                $rows[] = $trip;
            }
        }

        return $rows;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function loadMeetingTrips(int $meetingId): array
    {
        return DB::table('meeting_trips as t')
            ->leftJoin('lookups as g', 'g.id', '=', 't.group_id')
            ->where('t.meeting_id', $meetingId)
            ->orderBy('t.position')
            ->orderBy('t.id')
            ->select('t.*', 'g.label as group_label')
            ->get()
            ->map(fn ($row) => (array) $row)
            ->all();
    }

    /** Volá se uvnitř transakce ukládání zápisu. */
    public static function saveMeetingTrips(int $meetingId, array $trips): void
    {
        DB::table('meeting_trips')->where('meeting_id', $meetingId)->delete();
        foreach (array_values($trips) as $position => $trip) {
            DB::table('meeting_trips')->insert([
                'meeting_id' => $meetingId,
                'position' => $position,
                'unit_id' => self::lookupIdOrNull('unit', $trip['unit_id'] ?? ''),
                'date_text' => $trip['date_text'],
                'group_id' => self::lookupIdOrNull('group', $trip['group_id'] ?? ''),
                'destination' => $trip['destination'],
                'leader' => $trip['leader'],
            ]);
        }
    }

    private static function lookupIdOrNull(string $type, mixed $value): ?int
    {
        if (! ctype_digit((string) $value)) {
            return null;
        }

        return DB::table('lookups')->where('id', (int) $value)->where('type', $type)->exists() ? (int) $value : null;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function loadLookups(string $type): array
    {
        return DB::table('lookups')->where('type', $type)->orderBy('position')->orderBy('id')
            ->get(['id', 'label', 'parent_id'])->map(fn ($row) => (array) $row)->all();
    }

    public static function renderTripRow(string $index, array $trip, array $units, array $groups): string
    {
        $v = static fn (string $key): string => e((string) ($trip[$key] ?? ''));
        $options = static function (array $rows, mixed $selected, bool $withParent = false) use ($units): string {
            $html = '<option value="">–</option>';
            foreach ($rows as $row) {
                $parent = '';
                if ($withParent && $row['parent_id']) {
                    foreach ($units as $unit) {
                        if ((int) $unit['id'] === (int) $row['parent_id']) {
                            $parent = ' ('.$unit['label'].')';
                        }
                    }
                }
                $html .= '<option value="'.(int) $row['id'].'"'.($withParent ? ' data-unit="'.(int) $row['parent_id'].'"' : '').((string) $selected === (string) $row['id'] ? ' selected' : '').'>'
                    .e($row['label'].$parent).'</option>';
            }

            return $html;
        };
        $name = static fn (string $field): string => 'name="trips['.e($index).']['.$field.']" data-field="'.$field.'"';

        return '<div class="event-row trip-row">'
            .'<div class="event-grid">'
            .'<label>Oddíl <select '.$name('unit_id').'>'.$options($units, $trip['unit_id'] ?? '').'</select></label>'
            .'<label>Kdy <input type="text" '.$name('date_text').' maxlength="100" value="'.$v('date_text').'" placeholder="např. 14.–16. 11."></label>'
            .'<label>Družina <select '.$name('group_id').'>'.$options($groups, $trip['group_id'] ?? '', true).'</select></label>'
            .'<label>Kam <input type="text" '.$name('destination').' maxlength="255" value="'.$v('destination').'"></label>'
            .'<label>Kdo vede <input type="text" '.$name('leader').' maxlength="255" value="'.$v('leader').'"></label>'
            .'</div>'
            .'<button type="button" class="event-remove" data-action="remove" title="Odebrat výpravu">'.icon('close').'</button>'
            .'</div>';
    }

    /** Jedna tabulka za každý oddíl. */
    public static function renderTripTables(array $trips): string
    {
        try {
            $units = self::loadLookups('unit');
        } catch (\Throwable) {
            $units = [];
        }

        $byUnit = [];
        foreach ($trips as $trip) {
            $byUnit[(int) ($trip['unit_id'] ?? 0)][] = $trip;
        }
        $sections = [];
        foreach ($units as $unit) {
            $sections[(int) $unit['id']] = $unit['label'];
        }
        foreach (array_keys($byUnit) as $unitId) {
            if (! isset($sections[$unitId])) {
                $sections[$unitId] = 'Bez oddílu';
            }
        }

        $html = '';
        foreach ($sections as $unitId => $label) {
            $html .= '<table class="doc-table"><caption>'.e($label).'</caption>'
                .'<thead><tr><th>Kdy</th><th>Družina</th><th>Kam</th><th>Kdo vede</th></tr></thead><tbody>';
            foreach ($byUnit[$unitId] ?? [] as $trip) {
                $html .= '<tr><td>'.e($trip['date_text']).'</td><td>'.e((string) ($trip['group_label'] ?? ''))
                    .'</td><td>'.e($trip['destination']).'</td><td>'.e($trip['leader']).'</td></tr>';
            }
            if (empty($byUnit[$unitId])) {
                $html .= '<tr><td colspan="4" class="muted">Žádné výpravy.</td></tr>';
            }
            $html .= '</tbody></table>';
        }

        return $html;
    }

    public static function renderTripsEditor(array $trips, array $units, array $groups): string
    {
        $rows = '';
        foreach (array_values($trips) as $index => $trip) {
            $rows .= self::renderTripRow((string) $index, $trip, $units, $groups);
        }

        return '<div class="trips-editor"><p class="muted">Oddíly a družiny se spravují v Administraci → Číselníky.</p>'
            .'<div id="trips" data-name="trips">'.$rows.'</div>'
            .'<button class="button secondary" type="button" data-add="trips">+ Přidat výpravu</button></div>';
    }
}
