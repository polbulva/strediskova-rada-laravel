<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Inventarizace skenováním: na místě se naskenuje štítek místa a pak štítky věcí.
 * Každý sken se vyhodnotí proti místu, kde má věc podle inventáře být; věc nalezenou jinde jde přesunout.
 * Při uzavření se věci z rozsahu inventarizace, které nikdo nenaskenoval, označí jako nenalezené.
 */
class Stocktaking
{
    /** Výsledky skenu a jejich popisky (v pořadí, v jakém se ukazují ve výsledcích). */
    public const RESULTS = [
        'missing' => 'Nenalezeno',
        'elsewhere' => 'Nalezeno jinde',
        'moved' => 'Přesunuto',
        'unknown' => 'Neznámý kód',
        'disposed' => 'Vyřazená položka',
        'ok' => 'Na místě',
    ];

    /** Výsledky, při kterých se věc opravdu našla. */
    public const FOUND_RESULTS = ['ok', 'elsewhere', 'moved', 'disposed'];

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        $row = DB::table('stocktakings')->where('id', $id)->first();

        return $row ? (array) $row : null;
    }

    /**
     * Inventarizace, otevřené nahoře.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function all(): array
    {
        $locations = InventoryLocations::all();

        return DB::table('stocktakings')->orderByRaw('closed_at IS NOT NULL')->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn ($row) => (array) $row + ['location_path' => $locations[$row->location_id]['path'] ?? ''])
            ->all();
    }

    /** Založí inventarizaci; bez místa se inventarizuje celé středisko. */
    public static function create(string $name, ?int $locationId): int
    {
        $name = mb_substr(trim($name), 0, 255);
        if ($name === '') {
            $name = 'Inventarizace '.Format::date(date('Y-m-d')).($locationId ? ' – '.InventoryLocations::path($locationId) : '');
        }

        return DB::table('stocktakings')->insertGetId([
            'name' => $name,
            'location_id' => $locationId,
            'started_by' => self::userName(),
            'created_at' => now(),
        ]);
    }

    /**
     * Místa, která inventarizace pokrývá; null = všechna místa.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<int, int>|null
     */
    public static function scopeLocationIds(array $stocktaking): ?array
    {
        return $stocktaking['location_id'] ? InventoryLocations::withChildren((int) $stocktaking['location_id']) : null;
    }

    /**
     * Položky, které se mají v inventarizaci najít (nevyřazené, v rozsahu míst).
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<int, array<string, mixed>>
     */
    public static function expectedItems(array $stocktaking): array
    {
        $scope = self::scopeLocationIds($stocktaking);

        return Inventory::items('', false, $scope);
    }

    /**
     * Vyhodnotí naskenovaný kód. Kód místa jen přepne aktuální místo (nic se nezapisuje),
     * kód věci se zapíše; opakovaný sken téže věci přepíše její předchozí výsledek.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<string, mixed> odpověď pro obrazovku skenování
     */
    public static function scan(array $stocktaking, string $code, ?int $locationId, string $scanUuid = ''): array
    {
        self::assertOpen($stocktaking);
        // QR kód nese adresu …/k/KÓD, čárový kód jen kód
        if (preg_match('~/k/([^/?#]+)~', $code, $match)) {
            $code = rawurldecode($match[1]);
        }
        $code = mb_substr(trim($code), 0, 100);
        if ($code === '') {
            throw new RuntimeException('Prázdný kód.');
        }

        if ($previous = self::alreadyReceived($stocktaking, $scanUuid)) {
            return $previous;
        }

        $found = InventoryLabels::resolve($code);
        if ($found !== null && $found['type'] === 'location') {
            $scope = self::scopeLocationIds($stocktaking);
            if ($scope !== null && ! in_array($found['id'], $scope, true)) {
                throw new RuntimeException('Místo '.InventoryLocations::path($found['id']).' nepatří do této inventarizace.');
            }

            return ['type' => 'location', 'location' => ['id' => $found['id'], 'path' => InventoryLocations::path($found['id'])]];
        }

        if ($locationId === null || ! isset(InventoryLocations::all()[$locationId])) {
            return ['type' => 'need_location', 'message' => 'Nejdřív naskenujte štítek místa, kde právě jste.'];
        }

        return self::record($stocktaking, $found !== null ? Inventory::find($found['id']) : null, $code, $locationId, $scanUuid, 'scan');
    }

    /**
     * Ruční potvrzení věci bez štítku (nebo s nečitelným štítkem): vyhodnotí se stejně jako sken.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<string, mixed>
     */
    public static function confirm(array $stocktaking, int $itemId, ?int $locationId, string $scanUuid = ''): array
    {
        self::assertOpen($stocktaking);
        if ($previous = self::alreadyReceived($stocktaking, $scanUuid)) {
            return $previous;
        }
        if ($locationId === null || ! isset(InventoryLocations::all()[$locationId])) {
            return ['type' => 'need_location', 'message' => 'Nejdřív vyberte nebo naskenujte místo, kde věc je.'];
        }
        $item = Inventory::find($itemId);
        if ($item === null) {
            throw new RuntimeException('Položka už neexistuje.');
        }

        return self::record($stocktaking, $item, (string) $item['label_code'], $locationId, $scanUuid, 'manual');
    }

    /**
     * Zapíše nález věci (nebo neznámý kód) na místě; opakovaný nález téže věci přepíše předchozí výsledek.
     *
     * @param  array<string, mixed>  $stocktaking
     * @param  array<string, mixed>|null  $item
     * @return array<string, mixed>
     */
    private static function record(array $stocktaking, ?array $item, string $code, int $locationId, string $scanUuid, string $method): array
    {
        $locations = InventoryLocations::all();
        $expectedLocationId = $item && $item['warehouse_id'] !== null ? (int) $item['warehouse_id'] : null;
        $result = match (true) {
            $item === null => 'unknown',
            Inventory::isDisposed($item) => 'disposed',
            $expectedLocationId === $locationId => 'ok',
            default => 'elsewhere',
        };

        $row = [
            'stocktaking_id' => $stocktaking['id'],
            'inventory_item_id' => $item['id'] ?? null,
            'code' => $item ? (string) $item['label_code'] : InventoryLabels::normalize($code),
            'location_id' => $locationId,
            'expected_location_id' => $expectedLocationId,
            'location_label' => mb_substr($locations[$locationId]['path'], 0, 255),
            'expected_label' => mb_substr(InventoryLocations::path($expectedLocationId), 0, 255),
            'result' => $result,
            'method' => $method,
            'scan_uuid' => $scanUuid !== '' ? mb_substr($scanUuid, 0, 64) : null,
            'user_name' => self::userName(),
            'scanned_at' => now(),
        ];

        $scanId = DB::transaction(function () use ($row, $item, $locationId): int {
            $existing = DB::table('stocktaking_scans')->where('stocktaking_id', $row['stocktaking_id'])
                ->when($item !== null, fn ($query) => $query->where('inventory_item_id', $item['id']))
                ->when($item === null, fn ($query) => $query->whereNull('inventory_item_id')->where('code', $row['code']))
                ->value('id');
            if ($existing) {
                DB::table('stocktaking_scans')->where('id', $existing)->update($row);
            } else {
                $existing = DB::table('stocktaking_scans')->insertGetId($row);
            }
            if ($item !== null) {
                DB::table('inventory_items')->where('id', $item['id'])->update(['last_seen_at' => now(), 'last_seen_location_id' => $locationId]);
            }

            return (int) $existing;
        });

        return self::response((array) DB::table('stocktaking_scans')->where('id', $scanId)->first());
    }

    /**
     * Přesune věc nalezenou jinde na místo, kde byla naskenována.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<string, mixed>
     */
    public static function moveHere(array $stocktaking, int $scanId): array
    {
        self::assertOpen($stocktaking);
        $scan = DB::table('stocktaking_scans')->where('id', $scanId)->where('stocktaking_id', $stocktaking['id'])->first();
        if (! $scan || $scan->inventory_item_id === null || $scan->location_id === null) {
            throw new RuntimeException('Sken nebyl nalezen.');
        }
        if ($scan->result === 'elsewhere') {
            $fromLocation = $scan->expected_location_id !== null ? (int) $scan->expected_location_id : null;
            DB::transaction(function () use ($scan, $fromLocation): void {
                DB::table('inventory_items')->where('id', $scan->inventory_item_id)->update(['warehouse_id' => $scan->location_id]);
                Inventory::recordMovement((int) $scan->inventory_item_id, $fromLocation, (int) $scan->location_id, 'scan');
                DB::table('stocktaking_scans')->where('id', $scan->id)->update(['result' => 'moved']);
            });
        }

        return self::response((array) DB::table('stocktaking_scans')->where('id', $scanId)->first());
    }

    /**
     * Uzavře inventarizaci: nenaskenované věci z rozsahu se zapíšou jako nenalezené.
     *
     * @param  array<string, mixed>  $stocktaking
     */
    public static function close(array $stocktaking): int
    {
        self::assertOpen($stocktaking);

        return DB::transaction(function () use ($stocktaking): int {
            $missing = self::notScannedItems($stocktaking);
            foreach ($missing as $item) {
                DB::table('stocktaking_scans')->insert([
                    'stocktaking_id' => $stocktaking['id'],
                    'inventory_item_id' => $item['id'],
                    'code' => (string) $item['label_code'],
                    'expected_location_id' => $item['warehouse_id'],
                    'expected_label' => mb_substr((string) $item['location_path'], 0, 255),
                    'result' => 'missing',
                    'user_name' => self::userName(),
                    'scanned_at' => now(),
                ]);
            }
            DB::table('stocktakings')->where('id', $stocktaking['id'])->update(['closed_at' => now(), 'closed_by' => self::userName()]);

            return count($missing);
        });
    }

    /**
     * Věci z rozsahu inventarizace, které zatím nikdo nenaskenoval.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<int, array<string, mixed>>
     */
    public static function notScannedItems(array $stocktaking): array
    {
        $scanned = array_flip(DB::table('stocktaking_scans')->where('stocktaking_id', $stocktaking['id'])
            ->whereNotNull('inventory_item_id')->pluck('inventory_item_id')->map(fn ($id): int => (int) $id)->all());

        return array_values(array_filter(self::expectedItems($stocktaking), static fn (array $item): bool => ! isset($scanned[(int) $item['id']])));
    }

    /**
     * Nevyřazené věci, které se v inventarizaci potvrdily ručně (bez štítku), s aktuálním místem – k tisku nového štítku.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function manuallyConfirmedItems(int $stocktakingId): array
    {
        $ids = array_flip(DB::table('stocktaking_scans')->where('stocktaking_id', $stocktakingId)
            ->where('method', 'manual')->whereIn('result', self::FOUND_RESULTS)->whereNotNull('inventory_item_id')
            ->pluck('inventory_item_id')->map(fn ($id): int => (int) $id)->all());

        return array_values(array_filter(Inventory::items(), static fn (array $item): bool => isset($ids[(int) $item['id']])));
    }

    /**
     * Skeny inventarizace s názvem věci, nejnovější nahoře.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function scans(int $stocktakingId): array
    {
        return DB::table('stocktaking_scans as s')
            ->leftJoin('inventory_items as i', 'i.id', '=', 's.inventory_item_id')
            ->where('s.stocktaking_id', $stocktakingId)
            ->orderByDesc('s.scanned_at')->orderByDesc('s.id')
            ->get(['s.*', 'i.name as item_name', 'i.inventory_number'])
            ->map(fn ($row) => self::response((array) $row))
            ->all();
    }

    /**
     * Počty pro průběh: kolik věcí z rozsahu se už našlo z kolika.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array{expected: int, found: int, results: array<string, int>}
     */
    public static function summary(array $stocktaking): array
    {
        $results = DB::table('stocktaking_scans')->where('stocktaking_id', $stocktaking['id'])
            ->selectRaw('result, COUNT(*) as total')->groupBy('result')->pluck('total', 'result')->map(fn ($total): int => (int) $total)->all();
        $expected = array_column(self::expectedItems($stocktaking), 'id');
        $found = DB::table('stocktaking_scans')->where('stocktaking_id', $stocktaking['id'])
            ->whereIn('inventory_item_id', $expected)->whereIn('result', self::FOUND_RESULTS)->count();

        return ['expected' => count($expected), 'found' => $found, 'results' => $results];
    }

    /**
     * Sken ve tvaru pro obrazovku: popisek výsledku a srozumitelná zpráva.
     *
     * @param  array<string, mixed>  $scan
     * @return array<string, mixed>
     */
    private static function response(array $scan): array
    {
        $item = $scan['inventory_item_id'] !== null && ! isset($scan['item_name']) ? Inventory::find((int) $scan['inventory_item_id']) : null;
        $name = (string) ($scan['item_name'] ?? $item['name'] ?? '');
        $number = (string) ($scan['inventory_number'] ?? $item['inventory_number'] ?? '');
        $message = match ($scan['result']) {
            'ok' => 'Na místě.',
            'elsewhere' => 'Patří jinam: '.($scan['expected_label'] !== '' ? $scan['expected_label'] : 'místo není vyplněné').'.',
            'moved' => 'Přesunuto sem z: '.($scan['expected_label'] !== '' ? $scan['expected_label'] : 'bez místa').'.',
            'unknown' => 'Kód '.$scan['code'].' nepatří žádné položce.',
            'disposed' => 'Položka je vedená jako vyřazená.',
            'missing' => 'Nenalezeno, mělo být: '.($scan['expected_label'] !== '' ? $scan['expected_label'] : 'místo není vyplněné').'.',
            default => '',
        };

        return [
            'type' => 'scan',
            'id' => (int) $scan['id'],
            'item_id' => $scan['inventory_item_id'] !== null ? (int) $scan['inventory_item_id'] : null,
            'code' => (string) $scan['code'],
            'name' => $name,
            'inventory_number' => $number,
            'result' => (string) $scan['result'],
            'result_label' => self::RESULTS[$scan['result']] ?? (string) $scan['result'],
            'manual' => ($scan['method'] ?? 'scan') === 'manual',
            'message' => $message,
            'location_label' => (string) $scan['location_label'],
            'expected_label' => (string) $scan['expected_label'],
            'scanned_at' => (string) $scan['scanned_at'],
            'user_name' => (string) $scan['user_name'],
        ];
    }

    /**
     * @param  array<string, mixed>  $stocktaking
     */
    private static function assertOpen(array $stocktaking): void
    {
        if ($stocktaking['closed_at'] !== null) {
            throw new RuntimeException('Inventarizace je už uzavřená.');
        }
    }

    /**
     * Sken, který mobil odeslal znovu (např. po výpadku signálu), se nezapočítá dvakrát: vrátí se jeho uložený výsledek.
     *
     * @param  array<string, mixed>  $stocktaking
     * @return array<string, mixed>|null
     */
    private static function alreadyReceived(array $stocktaking, string $scanUuid): ?array
    {
        if ($scanUuid === '') {
            return null;
        }
        $previous = DB::table('stocktaking_scans')->where('stocktaking_id', $stocktaking['id'])->where('scan_uuid', $scanUuid)->first();

        return $previous ? self::response((array) $previous) : null;
    }

    private static function userName(): string
    {
        return mb_substr((string) (Access::user()['name'] ?? ''), 0, 255);
    }
}
