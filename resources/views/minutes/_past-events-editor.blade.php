{{-- Proběhlé akce v zápisu: $pastEvents. --}}
<div class="events-editor">
    <p class="muted">Akce, které se konaly od minulé rady. Po uložení se v dalších zápisech už nezobrazí.</p>
    <div id="past" data-name="past">
        @foreach (array_values($pastEvents) as $eventIndex => $event)
            @include('minutes._past-event-row', ['index' => (string) $eventIndex, 'event' => $event])
        @endforeach
    </div>
    <button class="button secondary" type="button" data-add="past">+ Přidat proběhlou akci</button>
</div>
