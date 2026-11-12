<?php

namespace App\Http\Controllers;

use App\Services\Calendar;
use App\Services\Pdf;
use App\Support\Access;
use App\Support\Events;
use App\Support\Format;
use App\Support\Minutes;
use App\Support\Schedule;
use App\Support\Trips;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Throwable;

class MinutesController extends Controller
{
    private const FIELDS = [
        'meeting_number', 'meeting_date', 'time_from', 'time_to', 'place', 'attendees', 'online_attendees',
        'absentees', 'next_meeting_date', 'next_meeting_time', 'author', 'verifier', 'author_signature', 'verifier_signature', 'calendar_event_key',
    ];

    public function index(Request $request): View|RedirectResponse
    {
        $canEdit = Access::canCurrent('minutes_edit');
        $errors = [];
        $event = null;
        $meeting = null;
        $editId = null;
        $previous = null;

        $values = array_fill_keys(self::FIELDS, '');
        $values['meeting_date'] = date('Y-m-d');
        $items = $resolutions = $upcomingEvents = $pastEvents = $loadedEventIds = $trips = [];

        $wantForm = $canEdit && ($request->has('new') || $request->has('edit') || $request->has('event') || $request->has('from'));

        $allMeetings = $this->recentMeetings();
        $linkedKeys = DB::table('meetings')->whereNotNull('calendar_event_key')->pluck('id', 'calendar_event_key')->all();
        [$calendarEvents, $calendarError] = $this->loadCalendar($request);

        $eventKey = (string) $request->query('event', '');
        if ($eventKey !== '' && ! $request->has('id') && ! $request->has('edit')) {
            if (isset($linkedKeys[$eventKey])) {
                return redirect()->route('minutes.index', ['id' => (int) $linkedKeys[$eventKey]]);
            }
            foreach ($this->allCalendarEvents() as $candidate) {
                if ($candidate['key'] === $eventKey) {
                    $event = $candidate;
                    break;
                }
            }
            if (! $event) {
                $errors[] = 'Událost v kalendáři nebyla nalezena. Zkuste kalendář načíst znovu.';
            }
        }

        if (ctype_digit((string) $request->query('id', 'x'))) {
            $meeting = Minutes::loadMeeting((int) $request->query('id'));
        } elseif ($canEdit && ctype_digit((string) $request->query('edit', 'x'))) {
            $existing = Minutes::loadMeeting((int) $request->query('edit'));
            if ($existing) {
                $editId = (int) $existing['id'];
                foreach (self::FIELDS as $field) {
                    $values[$field] = (string) ($existing[$field] ?? '');
                }
                foreach (['time_from', 'time_to', 'next_meeting_time'] as $timeField) {
                    $values[$timeField] = Format::inputTime($existing[$timeField]);
                }
                $items = $existing['items'];
                $upcomingEvents = $existing['events_upcoming'];
                $pastEvents = $existing['events_past'];
                $trips = $existing['trips'];
                $loadedEventIds = array_map(static fn (array $e): int => (int) $e['id'], $upcomingEvents);
                foreach ($existing['resolutions'] as $row) {
                    $resolutions[] = [
                        'text' => $row['text'],
                        'for' => $row['votes_for'],
                        'against' => $row['votes_against'],
                        'abstain' => $row['votes_abstain'],
                    ];
                }
            }
        } elseif ($wantForm) {
            $fromId = $allMeetings[0]['id'] ?? null;
            if ($request->has('from')) {
                $fromId = ctype_digit((string) $request->query('from')) ? (int) $request->query('from') : null;
            } elseif ($event) {
                $fromId = DB::table('meetings')->where('meeting_date', '<', $event['start']->format('Y-m-d'))
                    ->orderByDesc('meeting_date')->orderByDesc('id')->value('id');
            }
            $previous = $fromId ? Minutes::loadMeeting((int) $fromId) : null;

            $values['meeting_number'] = (string) Minutes::nextMeetingNumber(Format::season($values['meeting_date']));
            if ($previous) {
                $values['place'] = $previous['place'];
                $values['time_from'] = Format::inputTime($previous['time_from']);
                $values['time_to'] = Format::inputTime($previous['time_to']);
                $values['author'] = (string) $previous['author'];
                $values['verifier'] = (string) $previous['verifier'];
                if ($previous['next_meeting_date']) {
                    $values['meeting_date'] = $previous['next_meeting_date'];
                    $values['time_from'] = Format::inputTime($previous['next_meeting_time']) ?: $values['time_from'];
                    $values['time_to'] = '';
                    $values['meeting_number'] = (string) Minutes::nextMeetingNumber(Format::season($values['meeting_date']));
                }
            }
            $items = Minutes::buildAgenda($previous['items'] ?? [], Events::loadAgendaTemplate());

            if ($event) {
                $values['calendar_event_key'] = $event['key'];
                $values['meeting_date'] = $event['start']->format('Y-m-d');
                if (! $event['all_day']) {
                    $values['time_from'] = $event['start']->format('H:i');
                    $values['time_to'] = $event['end'] ? $event['end']->format('H:i') : '';
                }
                if ($event['location'] !== '') {
                    $values['place'] = $event['location'];
                }
                $values['meeting_number'] = (string) Minutes::nextMeetingNumber(Format::season($values['meeting_date']));
            }

            $upcomingEvents = Events::loadUpcomingEvents($values['meeting_date']);
            $pastEvents = Events::loadPendingPastEvents($values['meeting_date']);
            $loadedEventIds = array_map(static fn (array $e): int => (int) $e['id'], $upcomingEvents);
        }

        $notice = '';
        if ($request->has('saved')) {
            $notice = 'Zápis byl uložen.';
        } elseif ($request->has('deleted')) {
            $notice = 'Zápis byl smazán.';
        }

        $showForm = ! $meeting && $wantForm;

        return view('minutes.index', [
            'canEdit' => $canEdit,
            'notice' => $notice,
            'formErrors' => $errors,
            'meeting' => $meeting,
            'showForm' => $showForm,
            'editId' => $editId,
            'isPost' => false,
            'event' => $event,
            'previous' => $previous,
            'allMeetings' => $allMeetings,
            'linkedKeys' => $linkedKeys,
            'calendarEvents' => $calendarEvents,
            'calendarError' => $calendarError,
            'calendarConfigured' => Calendar::calendarConfigured(),
            'showAllCalendar' => $request->has('allcal'),
            'values' => $values,
            'items' => $items,
            'resolutions' => $resolutions,
            'upcomingEvents' => $upcomingEvents,
            'pastEvents' => $pastEvents,
            'loadedEventIds' => $loadedEventIds,
            'trips' => $trips,
        ] + ($showForm ? $this->lookups() : []));
    }

    public function store(Request $request): RedirectResponse|View
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id): RedirectResponse|View
    {
        abort_unless(DB::table('meetings')->where('id', $id)->exists(), 404);

        return $this->save($request, $id);
    }

    public function destroy(int $id): RedirectResponse
    {
        DB::table('meetings')->where('id', $id)->delete();

        return redirect()->route('minutes.index', ['deleted' => 1]);
    }

    public function pdf(Request $request, int $id): Response
    {
        $meeting = Minutes::loadMeeting($id);
        abort_unless($meeting, 404, 'Zápis nebyl nalezen.');

        $body = view('minutes.document', ['meeting' => $meeting, 'pdfMode' => true])->render();
        $filename = sprintf('zapis_%s_%s.pdf', preg_replace('~[^0-9]~', '_', $meeting['season']), str_pad((string) (int) $meeting['meeting_number'], 2, '0', STR_PAD_LEFT));

        return Pdf::response($body, $filename, $request->has('inline'));
    }

    private function save(Request $request, ?int $editId): RedirectResponse|View
    {
        $errors = [];
        $values = [];
        foreach (self::FIELDS as $field) {
            $values[$field] = trim((string) $request->input($field, ''));
        }
        $items = Minutes::parseItems($request->input('items', []));
        $resolutions = Minutes::parseResolutions($request->input('resolutions', []));
        $upcomingEvents = Events::parseEventRows($request->input('events', []));
        $pastEvents = Events::parsePastRows($request->input('past', []));
        $trips = Trips::parseTripRows($request->input('trips', []));
        $loadedEventIds = Events::parseLoadedIds($request->input('events_loaded', ''));

        if ($values['place'] === '' || $values['meeting_date'] === '' || ! ctype_digit($values['meeting_number'])) {
            $errors[] = 'Vyplňte číslo rady, datum a místo konání.';
        }
        foreach (['meeting_date', 'next_meeting_date'] as $dateField) {
            if ($values[$dateField] !== '' && ! Format::isValidDate($values[$dateField])) {
                $errors[] = 'Zkontrolujte zadané datum.';
                break;
            }
        }
        foreach (['time_from', 'time_to', 'next_meeting_time'] as $timeField) {
            if ($values[$timeField] !== '' && ! Format::isValidTime($values[$timeField])) {
                $errors[] = 'Zkontrolujte zadaný čas.';
                break;
            }
        }
        if ($eventError = Events::validateEventRows($upcomingEvents) ?? Events::validatePastRows($pastEvents)) {
            $errors[] = $eventError;
        }

        if (! $errors) {
            try {
                $id = Minutes::saveMeeting($editId, $values, $items, $resolutions, $upcomingEvents, $pastEvents, $loadedEventIds, $trips);

                return redirect()->route('minutes.index', ['id' => $id, 'saved' => 1]);
            } catch (Throwable $exception) {
                $errors[] = $exception instanceof QueryException && (string) $exception->getCode() === '23000'
                    ? 'K této události z kalendáře už zápis existuje.'
                    : 'Zápis se nepodařilo uložit.';
            }
        }

        [$calendarEvents, $calendarError] = [[], ''];

        return view('minutes.index', [
            'canEdit' => true,
            'notice' => '',
            'formErrors' => $errors,
            'meeting' => null,
            'showForm' => true,
            'editId' => $editId,
            'isPost' => true,
            'event' => null,
            'previous' => null,
            'allMeetings' => $this->recentMeetings(),
            'linkedKeys' => [],
            'calendarEvents' => $calendarEvents,
            'calendarError' => $calendarError,
            'calendarConfigured' => false,
            'showAllCalendar' => false,
            'values' => $values,
            'items' => $items,
            'resolutions' => $resolutions,
            'upcomingEvents' => $upcomingEvents,
            'pastEvents' => $pastEvents,
            'loadedEventIds' => $loadedEventIds,
            'trips' => $trips,
        ] + $this->lookups());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function recentMeetings(): array
    {
        return DB::table('meetings')
            ->select('id', 'meeting_number', 'season', 'meeting_date', 'place')
            ->orderByDesc('meeting_date')->orderByDesc('id')->limit(50)
            ->get()->map(fn ($row) => (array) $row)->all();
    }

    /**
     * @return array{tripUnits: array, tripGroups: array}
     */
    private function lookups(): array
    {
        try {
            return ['tripUnits' => Schedule::loadLookups('unit'), 'tripGroups' => Schedule::loadLookups('group')];
        } catch (Throwable) {
            return ['tripUnits' => [], 'tripGroups' => []];
        }
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function allCalendarEvents(): array
    {
        if (! Calendar::calendarConfigured()) {
            return [];
        }
        try {
            return Calendar::calendarEvents();
        } catch (Throwable) {
            return [];
        }
    }

    /**
     * @return array{0: array<int, array<string, mixed>>, 1: string}
     */
    private function loadCalendar(Request $request): array
    {
        if (! Calendar::calendarConfigured()) {
            return [[], ''];
        }
        try {
            $events = Calendar::calendarEvents($request->has('refresh'));
            if (! $request->has('allcal')) {
                $today = (new DateTimeImmutable('now', Calendar::calendarTimezone()))->format('Y-m-d');
                $past = $current = $future = [];
                foreach ($events as $e) {
                    $day = $e['start']->format('Y-m-d');
                    if ($day < $today) {
                        $past = [$e];
                    } elseif ($day === $today) {
                        $current[] = $e;
                    } elseif (! $future) {
                        $future = [$e];
                    }
                }
                $events = array_merge($past, $current, $future);
            }

            return [$events, ''];
        } catch (Throwable $exception) {
            return [[], 'Kalendář se nepodařilo načíst: '.$exception->getMessage()];
        }
    }
}
