<?php

namespace App\Http\Controllers;

use App\Services\Calendar;
use App\Support\Access;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Throwable;

class PortalController extends Controller
{
    public function __invoke(): View
    {
        $user = Access::user();

        $visible = [];
        foreach (Access::modules() as $key => $module) {
            if (($module['tile'] ?? true) && Access::can($user, $key)) {
                $visible[$key] = $module;
            }
        }

        $nextEvent = null;
        $nextMinutesId = null;
        $calendarProblem = '';
        $calendarDebug = '';
        $configured = Calendar::calendarConfigured();

        if ($configured) {
            try {
                $now = new DateTimeImmutable('now', Calendar::calendarTimezone());
                $found = Calendar::calendarEvents();
                foreach ($found as $event) {
                    $end = $event['end'] ?? $event['start']->modify('+2 hours');
                    $upcoming = $event['all_day']
                        ? $event['start']->format('Y-m-d') >= $now->format('Y-m-d')
                        : $end >= $now;
                    if ($upcoming) {
                        $nextEvent = $event;
                        break;
                    }
                }
                $filter = Calendar::calendarSettings()['calendar_filter'];
                $calendarDebug = 'Načteno událostí: '.count($found).', filtr: '.($filter !== '' ? '„'.$filter.'“' : 'žádný')
                    .', nyní: '.$now->format('j. n. Y G:i').($found ? ', poslední: '.end($found)['start']->format('j. n. Y') : '').'.';
            } catch (Throwable $exception) {
                $calendarProblem = 'Kalendář se nepodařilo načíst: '.$exception->getMessage();
            }

            if ($nextEvent && Access::can($user, 'minutes')) {
                try {
                    $nextMinutesId = DB::table('meetings')->where('calendar_event_key', $nextEvent['key'])->value('id');
                } catch (Throwable) {
                    // informace z databáze jsou doplňkové
                }
            }
        }

        return view('portal', [
            'user' => $user,
            'visible' => $visible,
            'nextEvent' => $nextEvent,
            'nextMinutesId' => $nextMinutesId,
            'calendarProblem' => $calendarProblem,
            'calendarDebug' => $calendarDebug,
            'calendarConfigured' => $configured,
        ]);
    }
}
