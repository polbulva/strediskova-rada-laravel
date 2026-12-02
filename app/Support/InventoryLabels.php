<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Štítky inventáře: stálé kódy položek a míst pro QR a čárové kódy, jejich vyhledání a CSV pro P-touch Editor.
 */
class InventoryLabels
{
    /** Znaky kódu štítku: velká písmena a číslice bez snadno zaměnitelných 0, O, 1 a I. */
    public const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    public const LENGTH = 5;

    /**
     * Nový stálý kód štítku, jedinečný mezi položkami i místy (QR i čárový kód nesou jen tento kód).
     */
    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < self::LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (DB::table('inventory_items')->where('label_code', $code)->exists()
            || DB::table('lookups')->where('code', $code)->exists());

        return $code;
    }

    /** Kód naskenovaný nebo zadaný ručně: bez mezer, velkými písmeny. */
    public static function normalize(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code) ?? '');
    }

    /**
     * Položka nebo místo podle kódu ze štítku; u položky platí i vlastní čárový kód.
     *
     * @return array{type: string, id: int}|null
     */
    public static function resolve(string $code): ?array
    {
        $code = trim($code);
        if ($code === '') {
            return null;
        }
        $itemId = DB::table('inventory_items')->where('label_code', self::normalize($code))->value('id')
            ?? DB::table('inventory_items')->where('barcode', $code)->value('id');
        if ($itemId) {
            return ['type' => 'item', 'id' => (int) $itemId];
        }
        $locationId = DB::table('lookups')->where('type', 'warehouse')->where('code', self::normalize($code))->value('id');

        return $locationId ? ['type' => 'location', 'id' => (int) $locationId] : null;
    }

    /**
     * Řádky štítků položek pro CSV: kód, adresa pro QR kód, inventární číslo, název, místo.
     *
     * @param  array<int, array<string, mixed>>  $items  položky z items()
     * @return array<int, array<int, string>>
     */
    public static function itemRows(array $items): array
    {
        return array_map(static fn (array $item): array => [
            (string) $item['label_code'],
            route('inventory.code', ['code' => $item['label_code']]),
            (string) $item['inventory_number'],
            (string) $item['name'],
            (string) $item['location_path'],
        ], $items);
    }

    /**
     * CSV štítků pro P-touch Editor (UTF-8 s BOM, středník jako oddělovač, první řádek jsou názvy polí).
     *
     * @param  array<int, array<int, string>>  $rows
     */
    public static function download(array $rows, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\u{FEFF}");
            fputcsv($output, ['kod', 'qr', 'inventarni_cislo', 'nazev', 'misto'], ';', '"', '');
            foreach ($rows as $row) {
                fputcsv($output, $row, ';', '"', '');
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
