<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Akce střediska: osnova zápisu, chystané a proběhlé akce zápisu, jejich editory a výpis.
 */
class Events
{
    /**
     * Osnova zápisu: hlavní body z administrace (při prázdné tabulce výchozí program).
     *
     * @return array<int, array{0: int, 1: string, 2: int, 3: string}>
     */
    public static function loadAgendaTemplate(): array
    {
        try {
            $rows = DB::table('agenda_template')->orderBy('position')->orderBy('id')
                ->get(['level', 'title', 'always_carry', 'item_type'])->map(fn ($row) => (array) $row)->all();
            if ($rows) {
                return array_map(static fn (array $row): array => [(int) $row['level'], $row['title'], (int) $row['always_carry'], $row['item_type']], $rows);
            }
        } catch (Throwable) {
            // tabulka nemusí existovat
        }

        return Minutes::DEFAULT_AGENDA;
    }

    public static function saveAgendaTemplate(array $existing, array $new): void
    {
        DB::transaction(function () use ($existing, $new): void {
            $position = 0;
            foreach ($existing as $id => $row) {
                if (! ctype_digit((string) $id) || ! is_array($row)) {
                    continue;
                }
                $title = mb_substr(trim((string) ($row['title'] ?? '')), 0, 255);
                if (! empty($row['delete']) || $title === '') {
                    DB::table('agenda_template')->where('id', (int) $id)->delete();

                    continue;
                }
                DB::table('agenda_template')->where('id', (int) $id)->update([
                    'title' => $title,
                    'level' => max(1, min(Minutes::MAX_ITEM_LEVEL, (int) ($row['level'] ?? 1))),
                    'always_carry' => empty($row['carry']) ? 0 : 1,
                    'item_type' => RichText::itemTypeOrEmpty($row['type'] ?? ''),
                    'position' => ++$position,
                ]);
            }
            foreach ($new as $row) {
                $title = is_array($row) ? mb_substr(trim((string) ($row['title'] ?? '')), 0, 255) : '';
                if ($title !== '') {
                    DB::table('agenda_template')->insert([
                        'level' => max(1, min(Minutes::MAX_ITEM_LEVEL, (int) ($row['level'] ?? 1))),
                        'title' => $title,
                        'always_carry' => empty($row['carry']) ? 0 : 1,
                        'item_type' => RichText::itemTypeOrEmpty($row['type'] ?? ''),
                        'position' => ++$position,
                    ]);
                }
            }
        });
    }

    public static function parseEventRows(mixed $input): array
    {
        $rows = [];
        foreach (is_array($input) ? $input : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $event = [
                'id' => ctype_digit((string) ($row['id'] ?? '')) ? (int) $row['id'] : null,
                'name' => mb_substr(trim((string) ($row['name'] ?? '')), 0, 255),
                'event_date' => trim((string) ($row['date'] ?? '')),
                'event_time' => trim((string) ($row['time'] ?? '')),
                'end_date' => trim((string) ($row['end_date'] ?? '')),
                'end_time' => trim((string) ($row['end_time'] ?? '')),
                'patron' => mb_substr(trim((string) ($row['patron'] ?? '')), 0, 255),
                'notes' => RichText::sanitizeNotesHtml((string) ($row['notes'] ?? '')),
            ];
            if ($event['name'] !== '' || $event['event_date'] !== '' || $event['event_time'] !== ''
                || $event['patron'] !== '' || $event['notes'] !== '') {
                $rows[] = $event;
            }
        }

        return $rows;
    }

    public static function validateEventRows(array $rows): ?string
    {
        return self::validateEventTimes($rows) ?? self::validateEventEnds($rows);
    }

    public static function validateEventEnds(array $rows): ?string
    {
        foreach ($rows as $event) {
            $start = (string) $event['event_date'];
            $endDate = (string) ($event['end_date'] ?? '');
            $endTime = (string) ($event['end_time'] ?? '');
            if ($endDate !== '' && (! Format::isValidDate($endDate) || $endDate < $start)) {
                return 'U akce „'.$event['name'].'“ zkontrolujte datum konce.';
            }
            if ($endTime !== '' && ! Format::isValidTime($endTime)) {
                return 'U akce „'.$event['name'].'“ zkontrolujte čas konce.';
            }
            if (($endDate === '' || $endDate === $start) && $endTime !== '' && $event['event_time'] !== '' && $endTime <= $event['event_time']) {
                return 'U akce „'.$event['name'].'“ musí být konec později než začátek.';
            }
        }

        return null;
    }

    public static function validateEventTimes(array $rows): ?string
    {
        foreach ($rows as $event) {
            if ($event['name'] === '') {
                return 'U každé chystané akce vyplňte název akce.';
            }
            if (! Format::isValidDate($event['event_date'])) {
                return 'U akce „'.$event['name'].'“ zadejte platný termín.';
            }
            if ($event['event_time'] !== '' && ! Format::isValidTime($event['event_time'])) {
                return 'U akce „'.$event['name'].'“ zkontrolujte čas.';
            }
        }

        return null;
    }

    /**
     * @return int[]
     */
    public static function parseLoadedIds(mixed $input): array
    {
        return array_map('intval', array_filter(explode(',', (string) $input), 'ctype_digit'));
    }

    public static function parsePastRows(mixed $input): array
    {
        $rows = [];
        foreach (is_array($input) ? $input : [] as $row) {
            if (! is_array($row)) {
                continue;
            }
            $event = [
                'id' => ctype_digit((string) ($row['id'] ?? '')) ? (int) $row['id'] : null,
                'name' => mb_substr(trim((string) ($row['name'] ?? '')), 0, 255),
                'event_date' => trim((string) ($row['date'] ?? '')),
                'event_time' => trim((string) ($row['time'] ?? '')),
                'patron' => mb_substr(trim((string) ($row['patron'] ?? '')), 0, 255),
                'evaluation' => RichText::sanitizeNotesHtml((string) ($row['evaluation'] ?? '')),
            ];
            if ($event['id'] !== null || $event['name'] !== '' || $event['event_date'] !== '' || $event['patron'] !== '' || $event['evaluation'] !== '') {
                $rows[] = $event;
            }
        }

        return $rows;
    }

    public static function validatePastRows(array $rows): ?string
    {
        foreach ($rows as $event) {
            if ($event['name'] === '') {
                return 'U každé proběhlé akce vyplňte název akce.';
            }
            if (! Format::isValidDate($event['event_date'])) {
                return 'U proběhlé akce „'.$event['name'].'“ zadejte platný termín.';
            }
            if ($event['event_time'] !== '' && ! Format::isValidTime($event['event_time'])) {
                return 'U proběhlé akce „'.$event['name'].'“ zkontrolujte čas.';
            }
        }

        return null;
    }

    /** Chystané akce k danému datu zápisu. */
    public static function loadUpcomingEvents(string $date): array
    {
        return DB::table('events')->where('event_date', '>=', $date)->orderBy('event_date')->orderBy('event_time')
            ->get()->map(fn ($row) => (array) $row)->all();
    }

    /** Akce, které proběhly před datem zápisu a ještě nebyly v žádném zápisu vyhodnoceny. */
    public static function loadPendingPastEvents(string $date): array
    {
        $events = DB::table('events')->where('event_date', '<', $date)->whereNull('evaluated_meeting_id')
            ->orderBy('event_date')->orderBy('event_time')->get()->map(fn ($row) => (array) $row)->all();
        foreach ($events as &$event) {
            if (trim((string) $event['evaluation']) === '') {
                $event['evaluation'] = $event['notes'];
            }
        }
        unset($event);

        return $events;
    }

    public static function loadMeetingEvents(int $meetingId, string $section): array
    {
        return DB::table('meeting_events as me')
            ->join('events as e', 'e.id', '=', 'me.event_id')
            ->where('me.meeting_id', $meetingId)->where('me.section', $section)
            ->orderBy('e.event_date')->orderBy('e.event_time')
            ->select('e.*')->get()->map(fn ($row) => (array) $row)->all();
    }

    /** Volá se uvnitř transakce ukládání zápisu. */
    public static function saveMeetingEvents(int $meetingId, array $upcoming, array $past, array $loadedIds = []): void
    {
        $previousUpcoming = DB::table('meeting_events')->where('meeting_id', $meetingId)->where('section', 'upcoming')
            ->pluck('event_id')->map(fn ($id) => (int) $id)->all();

        DB::table('meeting_events')->where('meeting_id', $meetingId)->delete();
        DB::table('events')->where('evaluated_meeting_id', $meetingId)->update(['evaluated_meeting_id' => null]);

        $kept = [];
        foreach ($upcoming as $event) {
            $values = [
                'name' => $event['name'],
                'event_date' => $event['event_date'],
                'event_time' => $event['event_time'] ?: null,
                'end_date' => ($event['end_date'] ?? '') ?: null,
                'end_time' => ($event['end_time'] ?? '') ?: null,
                'patron' => $event['patron'],
                'notes' => $event['notes'] ?: null,
            ];
            $id = $event['id'];
            if ($id) {
                DB::table('events')->where('id', $id)->update($values);
            } else {
                $id = (int) DB::table('events')->insertGetId($values);
            }
            $kept[] = $id;
            DB::table('meeting_events')->insertOrIgnore(['meeting_id' => $meetingId, 'event_id' => $id, 'section' => 'upcoming']);
        }

        foreach (array_diff(array_unique(array_merge($previousUpcoming, $loadedIds)), $kept) as $removed) {
            DB::table('events')->where('id', $removed)->delete();
        }

        foreach ($past as $row) {
            $values = [
                'name' => $row['name'],
                'event_date' => $row['event_date'],
                'event_time' => $row['event_time'] ?: null,
                'patron' => $row['patron'],
                'evaluation' => $row['evaluation'] ?: null,
                'evaluated_meeting_id' => $meetingId,
            ];
            $id = $row['id'];
            if ($id) {
                DB::table('events')->where('id', $id)->update($values);
            } else {
                $id = (int) DB::table('events')->insertGetId($values);
            }
            DB::table('meeting_events')->insertOrIgnore(['meeting_id' => $meetingId, 'event_id' => $id, 'section' => 'past']);
        }
    }

    public static function eventTime(array $event): string
    {
        return $event['event_time'] ? substr($event['event_time'], 0, 5) : '';
    }

    /** Termín akce včetně nepovinného konce (např. „1. 5. 2027 8:00 – 3. 5. 2027 16:00“). */
    public static function eventWhen(array $event, bool $withV = false, bool $times = true): string
    {
        $startTime = $times ? self::eventTime($event) : '';
        $endTime = $times && ! empty($event['end_time']) ? substr((string) $event['end_time'], 0, 5) : '';
        $endDate = ! empty($event['end_date']) && $event['end_date'] !== $event['event_date'] ? Format::date($event['end_date']) : '';
        $text = Format::date($event['event_date']).($startTime !== '' ? ($withV ? ' v ' : ' ').$startTime : '');
        if ($endDate !== '' || $endTime !== '') {
            $text .= ' – '.trim($endDate.' '.$endTime);
        }

        return $text;
    }

    /** Budoucí akce z plánu (od data zápisu), které ještě nejsou v seznamu chystaných akcí. */
    public static function loadPickableEvents(string $date, array $excludeIds): array
    {
        $exclude = array_flip(array_map('intval', $excludeIds));
        $events = DB::table('events')->where('event_date', '>=', $date)->orderBy('event_date')->orderBy('event_time')->orderBy('name')
            ->get()->map(fn ($row) => (array) $row)->all();

        return array_values(array_filter($events, static fn (array $e): bool => ! isset($exclude[(int) $e['id']])));
    }
}
