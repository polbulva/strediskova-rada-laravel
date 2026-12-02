<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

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
                'unit_id' => Lookups::idOrNull('unit', $trip['unit_id'] ?? ''),
                'date_text' => $trip['date_text'],
                'group_id' => Lookups::idOrNull('group', $trip['group_id'] ?? ''),
                'destination' => $trip['destination'],
                'leader' => $trip['leader'],
            ]);
        }
    }

    /**
     * Výpravy rozdělené po oddílech pro tabulky v zápisu: každý oddíl z číselníku (i bez výprav)
     * a navíc „Bez oddílu“ pro výpravy, jejichž oddíl v číselníku není.
     *
     * @param  array<int, array<string, mixed>>  $trips
     * @return array<int, array{label: string, trips: array<int, array<string, mixed>>}>
     */
    public static function tablesByUnit(array $trips): array
    {
        try {
            $units = Lookups::load('unit');
        } catch (Throwable) {
            $units = [];
        }

        $byUnit = [];
        foreach ($trips as $trip) {
            $byUnit[(int) ($trip['unit_id'] ?? 0)][] = $trip;
        }
        $sections = [];
        foreach ($units as $unit) {
            $sections[(int) $unit['id']] = ['label' => $unit['label'], 'trips' => $byUnit[(int) $unit['id']] ?? []];
        }
        foreach ($byUnit as $unitId => $unitTrips) {
            $sections[$unitId] ??= ['label' => 'Bez oddílu', 'trips' => $unitTrips];
        }

        return $sections;
    }

    /**
     * Název družiny v nabídce výprav doplněný o její oddíl, např. „Šípy (Oddíl Vlci)“.
     *
     * @param  array<string, mixed>  $group
     * @param  array<int, array<string, mixed>>  $units
     */
    public static function groupOptionLabel(array $group, array $units): string
    {
        foreach ($units as $unit) {
            if ($group['parent_id'] && (int) $unit['id'] === (int) $group['parent_id']) {
                return $group['label'].' ('.$unit['label'].')';
            }
        }

        return $group['label'];
    }
}
