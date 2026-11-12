<?php

namespace App\Http\Controllers;

use App\Services\Calendar;
use App\Services\Pdf;
use App\Support\Access;
use App\Support\Events;
use App\Support\Format;
use App\Support\Logo;
use App\Support\Plan;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

class PlanController extends Controller
{
    public function index(Request $request): View
    {
        $canEdit = Access::canCurrent('plan_edit');
        $season = $this->season($request);
        $databaseError = '';
        $events = $breaks = $seasons = [];
        $formEvent = $request->session()->get('plan_form');
        $errors = (array) $request->session()->get('plan_errors', []);

        try {
            $events = Plan::loadPlanEvents($season);
            $breaks = Plan::loadSchoolBreaks($season);
            $seasons = Plan::planSeasons(Format::season(date('Y-m-d')));
            if (! in_array($season, $seasons, true)) {
                $seasons[] = $season;
                rsort($seasons);
            }
            if ($canEdit && ! $formEvent && ctype_digit((string) $request->query('edit', ''))) {
                $row = DB::table('events')->where('id', (int) $request->query('edit'))->first();
                $formEvent = $row ? (array) $row : null;
            }
        } catch (Throwable) {
            $databaseError = 'Plán nelze načíst. Zkontrolujte, že jsou spuštěny všechny migrace.';
        }

        $formEvent = $formEvent ?? ['id' => '', 'name' => '', 'event_date' => '', 'event_time' => '', 'end_date' => '', 'end_time' => '', 'patron' => '', 'notes' => ''];

        return view('plan.index', [
            'season' => $season,
            'canEdit' => $canEdit,
            'errors' => $errors,
            'databaseError' => $databaseError,
            'events' => $events,
            'seasons' => $seasons,
            'timeline' => $databaseError ? [] : Plan::buildPlanTimeline($season, $events, $breaks),
            'formEvent' => $formEvent,
            'calendarUrl' => Calendar::planCalendarUrl(),
            'googleConfigured' => Calendar::planGoogleConfigured(),
        ]);
    }

    public function pdf(Request $request): Response
    {
        $season = (string) $request->query('season', '');
        $year = (string) $request->query('year', '');
        if (preg_match('~^20\d{2}$~', $year)) {
            $season = $year;
        } elseif (! Plan::isValidSeason($season)) {
            $season = Format::season(date('Y-m-d'));
        }

        $simple = $request->query->has('simple');
        $html = view('plan.pdf', [
            'season' => $season,
            'simple' => $simple,
            'withNotes' => (string) $request->query('notes', '1') !== '0',
            'timeline' => Plan::buildPlanTimeline($season, Plan::loadPlanEvents($season), Plan::loadSchoolBreaks($season)),
            'logo' => Logo::path(),
        ])->render();

        $filename = 'plan_akci_'.($simple ? 'strucny_' : '').str_replace('/', '_', $season).'.pdf';

        return Pdf::response($html, $filename, $request->query->has('inline'));
    }

    public function storeEvent(Request $request): RedirectResponse
    {
        return $this->saveEvent($request, null);
    }

    public function updateEvent(Request $request, int $event): RedirectResponse
    {
        return $this->saveEvent($request, $event);
    }

    public function destroyEvent(Request $request, int $event): RedirectResponse
    {
        $this->deleteEvent($event);

        return $this->done($request, 'Akce byla smazána.');
    }

    public function destroyEvents(Request $request): RedirectResponse
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('ids', [])), static fn (int $id): bool => $id > 0));
        if (! $ids) {
            return $this->fail($request, 'Nejdřív zaškrtněte akce ke smazání.');
        }
        foreach ($ids as $id) {
            $this->deleteEvent($id);
        }

        return $this->done($request, 'Smazáno akcí: '.count($ids).'.');
    }

    public function sync(Request $request): RedirectResponse
    {
        $season = $this->season($request);
        try {
            $messages = [];
            if (Calendar::planGoogleConfigured()) {
                [$rangeFrom, $rangeTo] = Plan::seasonRange($season);
                $removedLocal = Calendar::dedupePlanEvents(Plan::loadPlanEvents($season));
                $sent = Calendar::pushPlanToGoogle(Plan::loadPlanEvents($season), $rangeFrom, $rangeTo);
                $messages[] = 'do kalendáře „'.$sent['name'].'“ odesláno '.$sent['created'].' nových a '.$sent['updated'].' aktualizovaných akcí'
                    .($sent['removed'] + $removedLocal ? ', odstraněno duplicit: '.($sent['removed'] + $removedLocal) : '');
            }
            if (Calendar::planCalendarUrl() !== '') {
                $result = Calendar::syncPlanFromCalendar($season);
                $messages[] = 'z Google přidáno '.$result['added'].' nových akcí';
            }
            if (! $messages) {
                throw new RuntimeException('Kalendář není v administraci nastaven.');
            }
        } catch (RuntimeException $exception) {
            return $this->fail($request, $exception->getMessage());
        } catch (Throwable) {
            return $this->fail($request, 'Změnu se nepodařilo uložit. Zkontrolujte, že jsou spuštěny všechny migrace.');
        }

        return $this->done($request, 'Synchronizace hotová: '.implode(', ', $messages).'.');
    }

    public function storeBreak(Request $request): RedirectResponse
    {
        $name = mb_substr(trim((string) $request->input('break_name', '')), 0, 150);
        $from = trim((string) $request->input('break_from', ''));
        $to = trim((string) $request->input('break_to', '')) ?: $from;
        if ($name === '' || ! Format::isValidDate($from) || ! Format::isValidDate($to) || $to < $from) {
            return $this->fail($request, 'U prázdnin vyplňte název a platné datum od–do.');
        }
        DB::table('school_breaks')->insert(['name' => $name, 'date_from' => $from, 'date_to' => $to]);

        return $this->done($request, 'Prázdniny byly přidány.');
    }

    public function destroyBreak(Request $request, int $break): RedirectResponse
    {
        DB::table('school_breaks')->where('id', $break)->delete();

        return $this->done($request, 'Prázdniny byly smazány.');
    }

    private function saveEvent(Request $request, ?int $id): RedirectResponse
    {
        $rows = Events::parseEventRows($request->input('events', []));
        $formEvent = $rows[0] ?? null;
        $error = $formEvent ? Events::validateEventRows([$formEvent]) : 'Vyplňte název a termín akce.';
        if ($formEvent) {
            $formEvent['id'] = $id;
        }
        if ($error) {
            if ($formEvent) {
                $request->session()->flash('plan_form', $formEvent);
            }

            return $this->fail($request, $error);
        }
        Plan::savePlanEvent($formEvent);

        return redirect()->route('plan.index', ['season' => Format::season($formEvent['event_date'])])
            ->with('flash', ['message' => 'Akce byla uložena.', 'type' => 'success']);
    }

    private function deleteEvent(int $id): void
    {
        $key = DB::table('events')->where('id', $id)->value('ical_key');
        try {
            Calendar::deleteEventFromGoogle($key ?: null);
        } catch (Throwable) {
            // akce se z plánu smaže i při výpadku Googlu
        }
        DB::table('events')->where('id', $id)->delete();
    }

    private function season(Request $request): string
    {
        $season = (string) $request->input('season', '');

        return Plan::isValidSeason($season) ? $season : Format::season(date('Y-m-d'));
    }

    private function done(Request $request, string $message): RedirectResponse
    {
        return redirect()->route('plan.index', ['season' => $this->season($request)])
            ->with('flash', ['message' => $message, 'type' => 'success']);
    }

    private function fail(Request $request, string $message): RedirectResponse
    {
        return redirect()->route('plan.index', ['season' => $this->season($request)])
            ->with('plan_errors', [$message]);
    }
}
