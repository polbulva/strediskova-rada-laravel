<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Nastavení aplikace: výchozí hodnoty z config/strediskova.php přepsané hodnotami
 * uloženými v administraci (tabulka app_settings).
 */
class AppSettings
{
    public const DB_KEYS = ['skautis_app_id', 'skautis_test', 'demo_login'];

    /** @var array<string, mixed>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, mixed>
     */
    public static function all(bool $reload = false): array
    {
        if (self::$cache !== null && ! $reload) {
            return self::$cache;
        }

        $settings = config('strediskova');
        try {
            $rows = DB::table('app_settings')->whereIn('setting_key', self::DB_KEYS)->pluck('setting_value', 'setting_key');
            foreach ($rows as $key => $value) {
                $settings[$key] = $key === 'skautis_app_id' ? trim((string) $value) : $value === '1';
            }
        } catch (Throwable) {
            // tabulka nemusí existovat, platí konfigurace
        }

        return self::$cache = $settings;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        return self::all()[$key] ?? $default;
    }

    /**
     * @param  array<string, bool|string|int|null>  $values
     */
    public static function save(array $values): void
    {
        foreach ($values as $key => $value) {
            DB::table('app_settings')->upsert(
                [['setting_key' => $key, 'setting_value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value]],
                ['setting_key'],
                ['setting_value']
            );
        }
        self::all(true);
    }

    public static function flush(): void
    {
        self::$cache = null;
    }
}
