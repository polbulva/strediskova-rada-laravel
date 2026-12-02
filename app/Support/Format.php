<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * Pomocné funkce pro formátování a kontrolu dat a časů.
 */
class Format
{
    public static function date(?string $date): string
    {
        return $date ? date('j. n. Y', strtotime($date)) : '';
    }

    public static function time(?string $time): string
    {
        return $time ? date('G:i', strtotime($time)) : '';
    }

    /** Čas ve tvaru HH:MM pro pole formuláře. */
    public static function inputTime(?string $time): string
    {
        return $time ? substr($time, 0, 5) : '';
    }

    public static function isValidDate(string $value): bool
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $date && $date->format('Y-m-d') === $value;
    }

    public static function isValidTime(string $value): bool
    {
        return (bool) preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
    }

    /** Skautský rok začíná v září. */
    public static function season(string $date): string
    {
        $year = (int) substr($date, 0, 4);
        $month = (int) substr($date, 5, 2);
        $start = $month >= 9 ? $year : $year - 1;

        return $start.'/'.($start + 1);
    }

    /** Sezóna ve tvaru 2026/2027 (dva po sobě jdoucí roky). */
    public static function isValidSeason(string $season): bool
    {
        return (bool) preg_match('~^(\d{4})/(\d{4})$~', $season, $m) && (int) $m[2] === (int) $m[1] + 1;
    }

    /** Platná sezóna z požadavku, jinak letošní. */
    public static function seasonOrCurrent(mixed $season): string
    {
        $season = (string) $season;

        return self::isValidSeason($season) ? $season : self::season(date('Y-m-d'));
    }

    /**
     * Hranice sezóny (září–srpen) nebo kalendářního roku (např. „2026“): [od, do].
     *
     * @return array{0: string, 1: string}
     */
    public static function seasonRange(string $season): array
    {
        $start = (int) substr($season, 0, 4);
        if (strlen($season) === 4) {
            return [$start.'-01-01', $start.'-12-31'];
        }

        return [$start.'-09-01', ($start + 1).'-08-31'];
    }
}
