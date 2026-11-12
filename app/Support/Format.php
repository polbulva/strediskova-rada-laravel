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
}
