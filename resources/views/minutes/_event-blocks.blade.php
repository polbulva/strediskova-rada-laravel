{{-- Akce v zobrazení a PDF zápisu: $events, $summaryField (notes / evaluation), $empty (text, když nejsou žádné akce). --}}
@forelse ($events as $event)
    <div class="doc-event"><p class="doc-event-head"><strong>{{ $event['name'] }}</strong> – {{ \App\Support\Events::eventWhen($event, true) }}@if ($event['patron'] !== '') · garant: {{ $event['patron'] }}@endif</p><x-rich-notes :notes="(string) ($event[$summaryField] ?? '')" /></div>
@empty
    <p class="muted">{{ $empty }}</p>
@endforelse
