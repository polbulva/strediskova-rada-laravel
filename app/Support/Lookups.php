<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Číselníky editovatelné v administraci (kategorie, klubovny, oddíly, družiny, sklady a další).
 */
class Lookups
{
    /**
     * Typy číselníků editovatelné v administraci.
     *
     * @return array<string, string>
     */
    public static function types(): array
    {
        return [
            'category' => 'Kategorie',
            'clubroom' => 'Klubovny',
            'unit' => 'Oddíly',
            'group' => 'Družiny',
            'warehouse' => 'Sklady',
            'inventory_category' => 'Kategorie inventáře',
            'acquisition_method' => 'Způsoby pořízení',
        ];
    }

    /**
     * Číselníky s nadřazenou položkou: družina patří k oddílu, oddíl k předvolené klubovně,
     * místo inventáře k nadřazenému místu (sklad › regál › bedna).
     *
     * @return array<string, string>
     */
    public static function parentTypes(): array
    {
        return ['group' => 'unit', 'unit' => 'clubroom', 'warehouse' => 'warehouse'];
    }

    /**
     * Položky číselníku v pořadí z administrace.
     *
     * @return array<int, array{id: int, label: string, parent_id: ?int}>
     */
    public static function load(string $type): array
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

    /** ID položky z formuláře, pokud opravdu patří do číselníku daného typu; jinak null. */
    public static function idOrNull(string $type, mixed $value): ?int
    {
        if (! ctype_digit((string) $value)) {
            return null;
        }

        return DB::table('lookups')->where('id', (int) $value)->where('type', $type)->exists() ? (int) $value : null;
    }

    /**
     * Uloží číselník z administrace: přejmenování, pořadí, nadřazené položky, mazání a nové položky.
     *
     * @param  array<int|string, mixed>  $existing  [id => ['label' => ..., 'parent' => ..., 'delete' => ...]] v pořadí zobrazení
     * @param  array<int, mixed>  $new  seznam nových názvů
     * @param  array<int, mixed>  $newParents  nadřazené položky nových názvů
     */
    public static function save(string $type, array $existing, array $new, array $newParents = []): void
    {
        DB::transaction(function () use ($type, $existing, $new, $newParents): void {
            $position = 0;
            $parentType = self::parentTypes()[$type] ?? null;
            foreach ($existing as $id => $row) {
                if (! ctype_digit((string) $id) || ! is_array($row)) {
                    continue;
                }
                $label = mb_substr(trim((string) ($row['label'] ?? '')), 0, 100);
                if (! empty($row['delete']) || $label === '') {
                    DB::table('lookups')->where('id', (int) $id)->where('type', $type)->delete();
                    foreach (self::parentTypes() as $childType => $childParent) {
                        if ($childParent === $type) {
                            DB::table('lookups')->where('type', $childType)->where('parent_id', (int) $id)->update(['parent_id' => null]);
                        }
                    }

                    continue;
                }
                $values = ['label' => $label, 'position' => ++$position];
                if ($parentType !== null) {
                    $parentId = self::idOrNull($parentType, $row['parent'] ?? '');
                    $values['parent_id'] = $parentId !== (int) $id ? $parentId : null;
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
                        'parent_id' => $parentType !== null ? self::idOrNull($parentType, $newParents[$newIndex] ?? '') : null,
                    ]);
                }
            }
        });
    }
}
