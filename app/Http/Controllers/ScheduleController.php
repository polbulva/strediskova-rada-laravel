<?php

namespace App\Http\Controllers;

use App\Support\Access;
use App\Support\Format;
use App\Support\Schedule;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

class ScheduleController extends Controller
{
    private const MIGRATION_HINT = 'Rozpis nelze načíst. Zkontrolujte, že jsou spuštěny všechny migrace.';

    public function index(Request $request): View|Response
    {
        $canEdit = Access::canCurrent('schedule_edit');
        $season = $this->season($request);

        $databaseError = '';
        $clubrooms = $categories = $groups = $meetings = $seasons = [];
        try {
            $clubrooms = Schedule::loadLookups('clubroom');
            $categories = Schedule::loadLookups('category');
            $groups = Schedule::loadLookups('group');
            $meetings = Schedule::loadGroupMeetings($season);
            $seasons = Schedule::scheduleSeasons(Format::season(date('Y-m-d')));
        } catch (Throwable) {
            $databaseError = self::MIGRATION_HINT;
        }

        if ($request->query->has('partial') && $databaseError === '') {
            return response(Schedule::renderTimetables($clubrooms, $meetings, $canEdit));
        }

        return view('schedule.index', [
            'season' => $season,
            'seasons' => $seasons,
            'canEdit' => $canEdit,
            'databaseError' => $databaseError,
            'meetings' => $meetings,
            'timetables' => $databaseError === '' ? Schedule::renderTimetables($clubrooms, $meetings, $canEdit) : '',
            'dialog' => $canEdit && $databaseError === '' ? Schedule::renderScheduleDialog($season, $clubrooms, $categories, $groups) : '',
        ]);
    }

    public function store(Request $request): RedirectResponse|JsonResponse|Response
    {
        $season = $this->season($request);
        $action = (string) $request->input('action', '');
        $isMove = $action === 'move';
        $isAjax = (bool) $request->input('ajax');

        if (! Access::canCurrent('schedule_edit')) {
            if ($isMove || $isAjax) {
                return response('', 403);
            }

            return $this->back($season, 'K úpravě rozpisu nemáte oprávnění.', 'error');
        }

        $input = $request->post();
        try {
            if ($isMove) {
                $ok = ctype_digit((string) $request->input('id', ''))
                    && Schedule::moveGroupMeeting((int) $request->input('id'), (int) $request->input('weekday', 0), $request->input('clubroom_id', ''));

                return response('', $ok ? 204 : 400);
            }

            if ($action === 'save') {
                $error = Schedule::saveGroupMeeting($season, $input);
                if ($isAjax) {
                    return response()->json(['error' => $error]);
                }

                return $error
                    ? $this->back($season, $error, 'error')
                    : $this->back($season, 'Schůzka byla uložena.', 'success');
            }

            if ($action === 'delete' && ctype_digit((string) $request->input('id', ''))) {
                Schedule::deleteGroupMeeting((int) $request->input('id'));
                if ($isAjax) {
                    return response()->json(['error' => null]);
                }

                return $this->back($season, 'Schůzka byla smazána.', 'success');
            }

            if ($action === 'copy') {
                $from = (string) $request->input('from_season', '');
                if (! Schedule::isValidSeason($from) || $from === $season) {
                    return $this->back($season, 'Vyberte jinou sezónu, ze které se má rozpis převzít.', 'error');
                }
                if (count(Schedule::loadGroupMeetings($season)) > 0) {
                    return $this->back($season, 'Sezóna '.$season.' už schůzky obsahuje. Převzít lze jen do prázdné sezóny.', 'error');
                }
                $count = Schedule::copySeason($from, $season);

                return $this->back($season, 'Převzato '.$count.' schůzek ze sezóny '.$from.'.', 'success');
            }
        } catch (Throwable) {
            if ($isMove || $isAjax) {
                return response('', 500);
            }

            return $this->back($season, 'Změnu se nepodařilo uložit. Zkontrolujte, že jsou spuštěny všechny migrace.', 'error');
        }

        return redirect()->route('schedule.index', ['season' => $season]);
    }

    private function season(Request $request): string
    {
        $season = (string) $request->input('season', '');

        return Schedule::isValidSeason($season) ? $season : Format::season(date('Y-m-d'));
    }

    private function back(string $season, string $message, string $type): RedirectResponse
    {
        return redirect()->route('schedule.index', ['season' => $season])
            ->with('flash', ['message' => $message, 'type' => $type]);
    }
}
