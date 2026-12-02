<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Inventář střediska: položky s inventárním číslem RR-NNN, ilustrační foto a vyřazení.
 */
class Inventory
{
    public const FIELDS = ['name', 'warehouse_id', 'category_id', 'inventory_number', 'barcode', 'acquisition_method_id', 'acquired_on', 'booked_on',
        'document', 'price', 'current_price', 'note'];

    public const MAX_PHOTO_BYTES = 5 * 1024 * 1024;

    /** Druh záznamu v historii přesunů. */
    public const MOVEMENT_SOURCES = ['create' => 'Založení', 'manual' => 'Úprava', 'scan' => 'Inventarizace'];

    /** Zapíše přesun položky do historie. */
    public static function recordMovement(int $itemId, ?int $fromLocationId, ?int $toLocationId, string $source): void
    {
        $user = Access::user();
        DB::table('inventory_movements')->insert([
            'inventory_item_id' => $itemId,
            'from_location_id' => $fromLocationId,
            'to_location_id' => $toLocationId,
            'from_label' => mb_substr(InventoryLocations::path($fromLocationId), 0, 255),
            'to_label' => mb_substr(InventoryLocations::path($toLocationId), 0, 255),
            'source' => $source,
            'user_name' => mb_substr((string) ($user['name'] ?? ''), 0, 255),
            'created_at' => now(),
        ]);
    }

    /**
     * Historie přesunů položky, nejnovější nahoře.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function movements(int $itemId): array
    {
        return DB::table('inventory_movements')->where('inventory_item_id', $itemId)
            ->orderByDesc('created_at')->orderByDesc('id')->get()->map(fn ($row) => (array) $row)->all();
    }

    /** Cena z formuláře („1 234,50“) na číslo; prázdné pole nebo neplatná hodnota = null. */
    public static function parsePrice(string $text): ?string
    {
        $text = str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim($text));
        if ($text === '' || ! is_numeric($text) || (float) $text < 0 || (float) $text > 9999999999) {
            return null;
        }

        return number_format((float) $text, 2, '.', '');
    }

    public static function formatPrice(string|float|null $price): string
    {
        return $price === null || $price === '' ? '' : number_format((float) $price, 2, ',', ' ').' Kč';
    }

    /** Inventární číslo je koncovka roku a pořadí v roce, např. 25-001. */
    public static function isValidNumber(string $number): bool
    {
        return (bool) preg_match('~^\d{2}-\d{3,6}$~', $number);
    }

    /** Další volné číslo v roce (rok = rok pořízení, jinak zaúčtování, jinak letošní). */
    public static function nextNumber(?string $acquiredOn = null, ?string $bookedOn = null): string
    {
        $prefix = substr($acquiredOn ?: ($bookedOn ?: date('Y-m-d')), 2, 2);
        $highest = DB::table('inventory_items')->where('inventory_number', 'like', $prefix.'-%')->pluck('inventory_number')
            ->map(fn (string $number): int => (int) substr($number, 3))
            ->max() ?? 0;

        return $prefix.'-'.str_pad((string) ($highest + 1), 3, '0', STR_PAD_LEFT);
    }

    public static function photoDirectory(): string
    {
        return public_path('uploads/inventory');
    }

    public static function photoUrl(?string $photo): string
    {
        return $photo !== null && preg_match('~^[a-f0-9]{16}\.(png|jpg|gif|webp)$~', $photo) ? asset('uploads/inventory/'.$photo) : '';
    }

    public static function removePhoto(?string $photo): void
    {
        if (self::photoUrl($photo) !== '') {
            @unlink(self::photoDirectory().'/'.$photo);
        }
    }

    /**
     * Uloží nahrané ilustrační foto.
     *
     * @return array{0: string, 1: ?string} název souboru (prázdný, když se nic nenahrávalo) a chyba
     */
    public static function savePhoto(?UploadedFile $file): array
    {
        if (! $file) {
            return ['', null];
        }
        if (! $file->isValid()) {
            return ['', 'Foto se nepodařilo nahrát: '.$file->getErrorMessage()];
        }
        if ($file->getSize() > self::MAX_PHOTO_BYTES) {
            return ['', 'Foto může mít nejvýše 5 MB.'];
        }
        $info = @getimagesize($file->getRealPath());
        $extension = $info ? (Logo::TYPES[$info['mime']] ?? null) : null;
        if (! $extension) {
            return ['', 'Povolené formáty fota jsou PNG, JPEG, GIF a WebP.'];
        }
        $directory = self::photoDirectory();
        if (! is_dir($directory) && ! @mkdir($directory, 0755, true)) {
            return ['', 'Složku uploads/inventory se nepodařilo vytvořit.'];
        }
        if (! is_writable($directory)) {
            return ['', 'Do složky uploads/inventory nelze zapisovat.'];
        }
        $name = bin2hex(random_bytes(8)).'.'.$extension;
        $file->move($directory, $name);

        return [$name, null];
    }

    /**
     * Ověří a upraví údaje z formuláře.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: array<string, mixed>, 1: array<int, string>} hodnoty a chyby
     */
    public static function parseForm(array $input): array
    {
        $errors = [];
        $text = static fn (string $key): string => trim((string) ($input[$key] ?? ''));
        $name = mb_substr($text('name'), 0, 255);
        $acquired = $text('acquired_on');
        $booked = $text('booked_on');
        $number = $text('inventory_number');
        $barcode = mb_substr($text('barcode'), 0, 100);
        $price = self::parsePrice($text('price'));
        $current = self::parsePrice($text('current_price'));

        if ($name === '') {
            $errors[] = 'Vyplňte název položky.';
        }
        if ($acquired !== '' && ! Format::isValidDate($acquired)) {
            $errors[] = 'Datum pořízení není platné.';
        }
        if ($booked !== '' && ! Format::isValidDate($booked)) {
            $errors[] = 'Datum zaúčtování není platné.';
        }
        if ($text('price') !== '' && $price === null) {
            $errors[] = 'Pořizovací cena není platné číslo.';
        }
        if ($text('current_price') !== '' && $current === null) {
            $errors[] = 'Aktuální cena není platné číslo.';
        }
        if ($number !== '' && ! self::isValidNumber($number)) {
            $errors[] = 'Inventární číslo musí mít tvar RR-NNN, např. 25-001.';
        }

        return [[
            'name' => $name,
            'category_id' => Lookups::idOrNull('inventory_category', $input['category_id'] ?? ''),
            'acquisition_method_id' => Lookups::idOrNull('acquisition_method', $input['acquisition_method_id'] ?? ''),
            'acquired_on' => $acquired !== '' ? $acquired : null,
            'booked_on' => $booked !== '' ? $booked : null,
            'document' => mb_substr($text('document'), 0, 100),
            'price' => $price,
            'current_price' => $current,
            'warehouse_id' => Lookups::idOrNull('warehouse', $input['warehouse_id'] ?? ''),
            'note' => $text('note') !== '' ? $text('note') : null,
            'inventory_number' => $number !== '' ? $number : null,
            'barcode' => $barcode !== '' ? $barcode : null,
        ], $errors];
    }

    /**
     * Uloží novou položku; bez zadaného čísla dostane další volné inventární číslo.
     *
     * @param  array<string, mixed>  $item
     * @return array{id: int, inventory_number: string, label_code: string}
     */
    public static function create(array $item): array
    {
        $item['inventory_number'] ??= self::nextNumber($item['acquired_on'], $item['booked_on']);
        self::assertNumberIsFree($item['inventory_number']);
        self::assertBarcodeIsFree($item['barcode'] ?? null);
        $item['label_code'] = InventoryLabels::newCode();

        $id = DB::transaction(function () use ($item): int {
            $id = DB::table('inventory_items')->insertGetId($item);
            if ($item['warehouse_id'] !== null) {
                self::recordMovement($id, null, $item['warehouse_id'], 'create');
            }

            return $id;
        });

        return ['id' => $id, 'inventory_number' => $item['inventory_number'], 'label_code' => $item['label_code']];
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function find(int $id): ?array
    {
        $row = DB::table('inventory_items')->where('id', $id)->first();

        return $row ? (array) $row : null;
    }

    /**
     * Upraví položku; prázdné inventární číslo i foto nechá původní. Vrací název fota, které se nahradilo.
     *
     * @param  array<string, mixed>  $item
     */
    public static function update(int $id, array $item): string
    {
        $current = self::find($id);
        if (! $current) {
            throw new RuntimeException('Položka už neexistuje.');
        }
        $item['inventory_number'] ??= $current['inventory_number'];
        self::assertNumberIsFree($item['inventory_number'], $id);
        self::assertBarcodeIsFree($item['barcode'] ?? null, $id);

        $replaced = ($item['photo'] ?? '') !== '' ? (string) $current['photo'] : '';
        if (($item['photo'] ?? '') === '') {
            $item['photo'] = $current['photo'];
        }
        $fromLocation = $current['warehouse_id'] !== null ? (int) $current['warehouse_id'] : null;
        DB::transaction(function () use ($id, $item, $fromLocation): void {
            DB::table('inventory_items')->where('id', $id)->update($item);
            if ($fromLocation !== $item['warehouse_id']) {
                self::recordMovement($id, $fromLocation, $item['warehouse_id'], 'manual');
            }
        });

        return $replaced;
    }

    /** Vyřadí položku z inventáře; vrací chybovou zprávu nebo null. */
    public static function dispose(int $id, string $date, string $note): ?string
    {
        $note = mb_substr(trim($note), 0, 255);
        if (! Format::isValidDate($date)) {
            return 'Vyplňte platné datum vyřazení.';
        }
        if ($note === '') {
            return 'Vyplňte důvod vyřazení.';
        }
        if (! DB::table('inventory_items')->where('id', $id)->exists()) {
            return 'Položka už neexistuje.';
        }
        DB::table('inventory_items')->where('id', $id)->update(['disposed_on' => $date, 'disposal_note' => $note]);

        return null;
    }

    /** Vrátí vyřazenou položku zpět do inventáře. */
    public static function restore(int $id): void
    {
        DB::table('inventory_items')->where('id', $id)->update(['disposed_on' => null, 'disposal_note' => '', 'disposal_price' => null]);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function isDisposed(array $item): bool
    {
        return $item['disposed_on'] !== null || (string) $item['disposal_note'] !== '';
    }

    /**
     * Položky seřazené podle inventárního čísla (rok, pořadí); location_path je celá cesta místa.
     *
     * @param  array<int, int>|null  $locationIds  jen položky na těchto místech
     * @return array<int, array<string, mixed>>
     */
    public static function items(string $search = '', bool $includeDisposed = false, ?array $locationIds = null): array
    {
        $query = DB::table('inventory_items as i')
            ->leftJoin('lookups as w', 'w.id', '=', 'i.warehouse_id')
            ->leftJoin('lookups as c', 'c.id', '=', 'i.category_id')
            ->leftJoin('lookups as a', 'a.id', '=', 'i.acquisition_method_id')
            ->select('i.*', 'w.label as warehouse_label', 'c.label as category_label', 'a.label as acquisition_label');
        if (! $includeDisposed) {
            $query->whereNull('i.disposed_on')->where('i.disposal_note', '');
        }
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $query->where(function ($where) use ($like, $search): void {
                $where->where('i.name', 'like', $like)
                    ->orWhere('i.document', 'like', $like)
                    ->orWhere('w.label', 'like', $like)
                    ->orWhere('c.label', 'like', $like)
                    ->orWhere('i.inventory_number', $search)
                    ->orWhere('i.label_code', InventoryLabels::normalize($search))
                    ->orWhere('i.barcode', $search);
            });
        }
        if ($locationIds !== null) {
            $query->whereIn('i.warehouse_id', $locationIds);
        }
        $locations = InventoryLocations::all();

        return $query->get()->map(fn ($row) => (array) $row + ['location_path' => $locations[$row->warehouse_id]['path'] ?? ''])
            ->sortBy([
                fn (array $a, array $b): int => strcmp(substr($a['inventory_number'], 0, 2), substr($b['inventory_number'], 0, 2)),
                fn (array $a, array $b): int => (int) substr($a['inventory_number'], 3) <=> (int) substr($b['inventory_number'], 3),
            ])
            ->values()->all();
    }

    /** Vlastní čárový kód musí být jedinečný a nesmí se plést s kódem štítku jiné položky nebo místa. */
    private static function assertBarcodeIsFree(?string $barcode, ?int $exceptId = null): void
    {
        if ($barcode === null) {
            return;
        }
        $taken = DB::table('inventory_items')
            ->where(fn ($query) => $query->where('barcode', $barcode)->orWhere('label_code', InventoryLabels::normalize($barcode)))
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->exists()
            || DB::table('lookups')->where('code', InventoryLabels::normalize($barcode))->exists();
        if ($taken) {
            throw new RuntimeException('Čárový kód '.$barcode.' už patří jiné položce nebo místu.');
        }
    }

    private static function assertNumberIsFree(string $number, ?int $exceptId = null): void
    {
        $taken = DB::table('inventory_items')->where('inventory_number', $number)
            ->when($exceptId !== null, fn ($query) => $query->where('id', '<>', $exceptId))
            ->exists();
        if ($taken) {
            throw new RuntimeException('Inventární číslo '.$number.' už je použité.');
        }
    }
}
