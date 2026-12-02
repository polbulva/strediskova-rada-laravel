{{-- Chystané akce v zápisu: $upcomingEvents, $loadedEventIds (akce načtené do formuláře) a $pickableEvents (akce z plánu k vložení). --}}
<div class="events-editor">
    <input type="hidden" name="events_loaded" value="{{ implode(',', $loadedEventIds) }}">
    <div id="events" data-name="events">
        @foreach (array_values($upcomingEvents) as $eventIndex => $event)
            @include('minutes._event-row', ['index' => (string) $eventIndex, 'event' => $event])
        @endforeach
    </div>
    <button class="button secondary" type="button" data-add="events">+ Přidat novou chystanou akci</button>
    @if ($pickableEvents)
        <div class="event-picker">
            <label>Přidat akci z plánu <select data-pick-select>
                <option value="">– vyberte akci z plánu –</option>
                @foreach ($pickableEvents as $event)
                    <option value="{{ (int) $event['id'] }}">{{ \App\Support\Format::date($event['event_date']).' – '.$event['name'] }}</option>
                @endforeach
            </select></label>
            <button class="button secondary" type="button" data-pick-add>+ Vložit vybranou akci</button>
            @foreach ($pickableEvents as $event)
                <template data-pick-template="{{ (int) $event['id'] }}">@include('minutes._event-row', ['index' => '__INDEX__', 'event' => $event])</template>
            @endforeach
        </div>
    @endif
</div>
