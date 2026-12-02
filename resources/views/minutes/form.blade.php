@php
    use App\Support\Access;
    use App\Support\Lookups;
    use App\Support\Events;
    use App\Support\Format;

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
    $pickableEvents = Events::loadPickableEvents($values['meeting_date'] ?: date('Y-m-d'), array_column($upcomingEvents, 'id'));
    $hostOf = static fn (int $index): ?string => match ($index) {
        $tripHost => 'trips',
        $timetableHost => 'timetable',
        $pastHost => 'past',
        $upcomingHost => 'upcoming',
        default => null,
    };
    try {
        $dialogLookups = $canEditSchedule ? ['clubrooms' => Lookups::load('clubroom'), 'categories' => Lookups::load('category')] : null;
    } catch (Throwable) {
        $dialogLookups = null;
    }
    $councilNames = \App\Support\Members::councilNames();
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
            @if ($councilNames)
                <div class="wide">
                    <button class="button secondary small" type="button" data-attendance-open>{!! icon('groups') !!} Vybrat účast členů rady</button>
                </div>
            @endif
            <label class="wide">Přítomni
                <textarea name="attendees" rows="2">{{ $values['attendees'] }}</textarea>
            </label>
            <label>Online
                <textarea name="online_attendees" rows="2">{{ $values['online_attendees'] }}</textarea>
            </label>
            <label>Omluveni
                <textarea name="absentees" rows="2">{{ $values['absentees'] }}</textarea>
            </label>
            @if ($councilNames)
                <p class="wide quorum" data-quorum aria-live="polite"></p>
            @endif
        </div>

        <h3>Osnova a poznámky</h3>
        <div id="items" data-name="items">
            @foreach (array_values($items) as $index => $item)
                @include('minutes._item-row', ['index' => (string) $index, 'item' => $item, 'host' => $hostOf($index)])
            @endforeach
        </div>
        <button class="button secondary" type="button" data-add="items">+ Přidat bod</button>

        @if ($timetableHost === null)
            <details class="form-timetable" open>
                <summary>Rozpis schůzek družin{{ $canEditSchedule ? '' : ' (pro nahlédnutí)' }}</summary>
                @include('schedule._season', ['season' => $ttSeason, 'forPdf' => false, 'editable' => $canEditSchedule])
            </details>
        @endif
        @if ($tripHost === null)
            <h3>Výpravy</h3>
            @include('minutes._trips-editor', ['units' => $tripUnits, 'groups' => $tripGroups])
        @endif
        @if ($pastHost === null)
            <h3>Proběhlé akce – vyhodnocení</h3>
            @include('minutes._past-events-editor')
        @endif
        @if ($upcomingHost === null)
            <h3>Nejbližší chystané akce</h3>
            @include('minutes._upcoming-events-editor')
        @endif
        <h3>Usnesení</h3>
        <div id="resolutions" data-name="resolutions">
            @foreach (array_values($resolutions) as $index => $resolution)
                @include('minutes._resolution-row', ['index' => (string) $index, 'resolution' => $resolution])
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
        @if ($dialogLookups)
            @include('schedule._dialog', ['season' => $ttSeason, 'clubrooms' => $dialogLookups['clubrooms'], 'categories' => $dialogLookups['categories'], 'groups' => $tripGroups])
        @endif
        @includeIf('schedule._script', ['season' => $ttSeason, 'editable' => true, 'ajax' => true])
    @endif
    @if ($councilNames)
        <dialog id="attendance-dialog">
            <div class="attendance-box">
                <h3>Účast členů rady</h3>
                <table class="attendance-table">
                    <thead><tr><th>Člen</th><th>Přítomen</th><th>Online</th><th>Omluven</th><th>—</th></tr></thead>
                    <tbody>
                        @foreach ($councilNames as $memberIndex => $memberName)
                            <tr data-member="{{ $memberName }}">
                                <td>{{ $memberName }}</td>
                                @foreach (['attendees' => 'Přítomen', 'online_attendees' => 'Online', 'absentees' => 'Omluven', '' => 'Nezadáno'] as $target => $targetLabel)
                                    <td><input type="radio" name="att{{ $memberIndex }}" value="{{ $target }}" aria-label="{{ $memberName.': '.$targetLabel }}" @checked($target === '')></td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                <p class="quorum" data-quorum-dialog aria-live="polite"></p>
                <div class="actions">
                    <button class="button" type="button" data-attendance-apply>{!! icon('check') !!} Použít</button>
                    <button class="button secondary" type="button" data-attendance-close>Zrušit</button>
                </div>
            </div>
        </dialog>
    @endif
    <template id="items-template">@include('minutes._item-row', ['index' => '__INDEX__', 'item' => ['level' => 1], 'host' => null])</template>
    <template id="trips-template">@include('minutes._trip-row', ['index' => '__INDEX__', 'trip' => [], 'units' => $tripUnits, 'groups' => $tripGroups])</template>
    <template id="past-template">@include('minutes._past-event-row', ['index' => '__INDEX__', 'event' => []])</template>
    <template id="events-template">@include('minutes._event-row', ['index' => '__INDEX__', 'event' => []])</template>
    <template id="resolutions-template">@include('minutes._resolution-row', ['index' => '__INDEX__', 'resolution' => []])</template>
</section>
