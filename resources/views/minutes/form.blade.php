@php
    use App\Support\Access;
    use App\Support\Events;
    use App\Support\Format;
    use App\Support\Minutes;
    use App\Support\Schedule;
    use App\Support\Trips;

    $firstHost = static function (array $list, string $type): ?int {
        foreach (array_values($list) as $index => $item) {
            if (($item['item_type'] ?? '') === $type) {
                return $index;
            }
        }

        return null;
    };
    $tripHost = $firstHost($items, 'trips');
    $timetableHost = $firstHost($items, 'timetable');
    $pastHost = $firstHost($items, 'past');
    $upcomingHost = $firstHost($items, 'upcoming');

    $ttSeason = Format::season($values['meeting_date'] ?: date('Y-m-d'));
    $canEditSchedule = Access::canCurrent('schedule_edit');
    $timetableHtml = Schedule::renderSeasonTimetables($ttSeason, false, $canEditSchedule);
    $pastHtml = Events::renderPastEventsEditor($pastEvents);
    $upcomingHtml = Events::renderUpcomingEventsEditor($upcomingEvents, $loadedEventIds, Events::loadPickableEvents($values['meeting_date'] ?: date('Y-m-d'), array_column($upcomingEvents, 'id')));
    $tripContext = ['trips' => $trips, 'units' => $tripUnits, 'groups' => $tripGroups];
@endphp
<section class="card form-card">
    <h2>{{ $editId ? 'Úprava zápisu' : 'Nový zápis' }}</h2>

    @if (! $editId && ! $isPost)
        <form method="get" action="{{ route('minutes.index') }}" class="carry-form">
            <input type="hidden" name="new" value="1">
            @if ($event)<input type="hidden" name="event" value="{{ $event['key'] }}">@endif
            <label>Převzít body z minulého zápisu
                <select name="from" onchange="this.form.submit()">
                    <option value="none">– nepřebírat nic –</option>
                    @foreach ($allMeetings as $item)
                        <option value="{{ (int) $item['id'] }}"{!! $previous && (int) $previous['id'] === (int) $item['id'] ? ' selected' : '' !!}>
                            č. {{ (int) $item['meeting_number'] }} ({{ $item['season'] }}) – {{ Format::date($item['meeting_date']) }}
                        </option>
                    @endforeach
                </select>
            </label>
            <p class="muted">Z vybraného zápisu se převezmou body označené „Řešit na další radě“ včetně poznámek, které můžete upravit. Změnou výběru se nevyplněný formulář načte znovu.</p>
        </form>
    @endif

    <form method="post" id="minutes-form" action="{{ $editId ? route('minutes.update', ['id' => $editId]) : route('minutes.store') }}">
        @csrf
        <input type="hidden" name="calendar_event_key" value="{{ $values['calendar_event_key'] }}">
        @if ($values['calendar_event_key'] !== '')
            <p class="muted">{!! icon('event') !!} Zápis je navázán na událost v kalendáři.</p>
        @endif
        <p class="muted">Rozpis schůzek družin se do zápisu doplní automaticky podle sezóny. @if (Access::canCurrent('schedule_edit'))<a href="{{ route('schedule.index') }}">Upravit rozpis</a>@endif</p>
        <div class="form-grid">
            <label>Číslo rady <span class="required">*</span>
                <input type="number" min="1" name="meeting_number" required value="{{ $values['meeting_number'] }}">
            </label>
            <label>Datum konání <span class="required">*</span>
                <input type="date" name="meeting_date" required value="{{ $values['meeting_date'] }}">
            </label>
            <label>Místo <span class="required">*</span>
                <input type="text" name="place" required maxlength="255" value="{{ $values['place'] }}">
            </label>
            <div class="time-pair">
                <label>Čas od
                    <input type="time" name="time_from" value="{{ $values['time_from'] }}">
                </label>
                <label>Čas do
                    <input type="time" name="time_to" value="{{ $values['time_to'] }}">
                </label>
            </div>
            <label class="wide">Přítomni
                <textarea name="attendees" rows="2">{{ $values['attendees'] }}</textarea>
            </label>
            <label>Online
                <textarea name="online_attendees" rows="2">{{ $values['online_attendees'] }}</textarea>
            </label>
            <label>Omluveni
                <textarea name="absentees" rows="2">{{ $values['absentees'] }}</textarea>
            </label>
        </div>

        <h3>Osnova a poznámky</h3>
        <div id="items" data-name="items">
            @foreach (array_values($items) as $index => $item)
                {!! Minutes::renderItemRow((string) $index, $item, $index === $tripHost ? $tripContext : null, $index === $timetableHost ? $timetableHtml : null, $index === $pastHost ? $pastHtml : ($index === $upcomingHost ? $upcomingHtml : '')) !!}
            @endforeach
        </div>
        <button class="button secondary" type="button" data-add="items">+ Přidat bod</button>

        @if ($timetableHost === null)
            <details class="form-timetable" open>
                <summary>Rozpis schůzek družin{{ $canEditSchedule ? '' : ' (pro nahlédnutí)' }}</summary>
                {!! $timetableHtml !!}
            </details>
        @endif
        @if ($tripHost === null)
            <h3>Výpravy</h3>
            {!! Trips::renderTripsEditor($trips, $tripUnits, $tripGroups) !!}
        @endif
        @if ($pastHost === null)
            <h3>Proběhlé akce – vyhodnocení</h3>
            {!! $pastHtml !!}
        @endif
        @if ($upcomingHost === null)
            <h3>Nejbližší chystané akce</h3>
            {!! $upcomingHtml !!}
        @endif
        <h3>Usnesení</h3>
        <div id="resolutions" data-name="resolutions">
            @foreach (array_values($resolutions) as $index => $resolution)
                {!! Minutes::renderResolutionRow((string) $index, $resolution) !!}
            @endforeach
        </div>
        <button class="button secondary" type="button" data-add="resolutions">+ Přidat usnesení</button>

        <h3>Závěr</h3>
        <div class="form-grid">
            <label>Další rada – datum
                <input type="date" name="next_meeting_date" value="{{ $values['next_meeting_date'] }}">
            </label>
            <label>Další rada – čas
                <input type="time" name="next_meeting_time" value="{{ $values['next_meeting_time'] }}">
            </label>
            <label>Zapsal
                <input type="text" name="author" maxlength="255" value="{{ $values['author'] }}">
            </label>
            <label>Ověřil
                <input type="text" name="verifier" maxlength="255" value="{{ $values['verifier'] }}">
            </label>
            <div class="sign-row">
                @foreach (['author' => 'Podpis zapisovatele', 'verifier' => 'Podpis ověřovatele'] as $who => $caption)
                    <div class="sign-pad" data-sign>
                        <span>{{ $caption }}</span>
                        <canvas width="400" height="150"></canvas>
                        <input type="hidden" name="{{ $who }}_signature" value="{{ $values[$who.'_signature'] }}">
                        <button class="button secondary" type="button" data-sign-clear>Smazat podpis</button>
                    </div>
                @endforeach
            </div>
        </div>

        <div class="form-actions">
            <button class="button" type="submit">Uložit zápis</button>
            @if ($editId)
                <a class="button secondary" href="{{ route('minutes.index', ['id' => $editId]) }}">Zrušit</a>
            @endif
        </div>
    </form>

    @if ($canEditSchedule)
        @php
            try {
                echo Schedule::renderScheduleDialog($ttSeason, Schedule::loadLookups('clubroom'), Schedule::loadLookups('category'), $tripGroups);
            } catch (Throwable) {
            }
        @endphp
        @includeIf('schedule._script', ['season' => $ttSeason, 'editable' => true, 'ajax' => true])
    @endif
    <template id="items-template">{!! Minutes::renderItemRow('__INDEX__', ['level' => 1]) !!}</template>
    <template id="trips-template">{!! Trips::renderTripRow('__INDEX__', [], $tripUnits, $tripGroups) !!}</template>
    <template id="past-template">{!! Events::renderPastEventRow('__INDEX__', []) !!}</template>
    <template id="events-template">{!! Events::renderEventRow('__INDEX__', []) !!}</template>
    <template id="resolutions-template">{!! Minutes::renderResolutionRow('__INDEX__', []) !!}</template>
</section>
