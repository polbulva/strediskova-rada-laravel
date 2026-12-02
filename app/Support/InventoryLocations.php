<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Místa inventáře (sklady a jejich podmísta) jako strom s celou cestou, např. „Chata › Půda › Bedna 3“.
 */
class InventoryLocations
{
    /**
     * Místa (sklady a jejich podmísta) s celou cestou, např. „Chata › Půda › Bedna 3“, seřazená podle cesty.
     *
     * @return array<int, array{id: int, label: string, path: string, code: ?string, parent_id: ?int}>
     */
    public static function all(): array
    {
        $rows = DB::table('lookups')->where('type', 'warehouse')->orderBy('position')->orderBy('id')
            ->get(['id', 'label', 'parent_id', 'code'])->keyBy('id');
        $locations = [];
        foreach ($rows as $id => $row) {
            $names = [];
            $visited = [];
            for ($current = $row; $current && ! isset($visited[$current->id]); $current = $rows[$current->parent_id] ?? null) {
                $visited[$current->id] = true;
                array_unshift($names, $current->label);
            }
            $locations[$id] = ['id' => (int) $id, 'label' => $row->label, 'path' => implode(' › ', $names), 'code' => $row->code, 'parent_id' => $row->parent_id ? (int) $row->parent_id : null];
        }
        uasort($locations, static fn (array $a, array $b): int => strcoll($a['path'], $b['path']));

        return $locations;
    }

    /** Cesta místa pro zobrazení; prázdná, když místo není vyplněné nebo už neexistuje. */
    public static function path(int|string|null $locationId): string
    {
        return $locationId ? (self::all()[(int) $locationId]['path'] ?? '') : '';
    }

    /**
     * Místo a všechna jeho podmísta.
     *
     * @return array<int, int>
     */
    public static function withChildren(int $locationId): array
    {
        $ids = [$locationId];
        $locations = self::all();
        for ($i = 0; $i < count($ids); $i++) {
            foreach ($locations as $location) {
                if ($location['parent_id'] === $ids[$i] && ! in_array($location['id'], $ids, true)) {
                    $ids[] = $location['id'];
                }
            }
        }

        return $ids;
    }

    /** Doplní kód štítku místům (skladům), která ho ještě nemají. */
    public static function ensureCodes(): void
    {
        foreach (DB::table('lookups')->where('type', 'warehouse')->whereNull('code')->pluck('id') as $id) {
            DB::table('lookups')->where('id', $id)->update(['code' => InventoryLabels::newCode()]);
        }
    }
}
