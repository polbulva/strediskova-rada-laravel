{{-- Chystaná akce v zápisu; $index je pořadí, nebo __INDEX__ v šabloně pro přidání řádku (app.js). --}}
@php($eventField = fn (string $name): string => 'data-field="'.$name.'" name="events['.e($index).']['.$name.']"')
<div class="event-row">
    <input type="hidden" {!! $eventField('id') !!} value="{{ $event['id'] ?? '' }}">
    <div class="event-grid">
        <label>Název akce <input type="text" {!! $eventField('name') !!} maxlength="255" value="{{ $event['name'] ?? '' }}"></label>
        <label>Termín <input type="date" {!! $eventField('date') !!} value="{{ $event['event_date'] ?? '' }}"></label>
        <label>Čas (nepovinně) <input type="time" {!! $eventField('time') !!} value="{{ \App\Support\Format::inputTime($event['event_time'] ?? null) }}"></label>
        <label>Konec (nepovinně) <input type="date" {!! $eventField('end_date') !!} value="{{ $event['end_date'] ?? '' }}"></label>
        <label>Čas konce (nepovinně) <input type="time" {!! $eventField('end_time') !!} value="{{ \App\Support\Format::inputTime($event['end_time'] ?? null) }}"></label>
        <label>Garant <input type="text" {!! $eventField('patron') !!} maxlength="255" value="{{ $event['patron'] ?? '' }}"></label>
    </div>
    <div class="event-summary"><span>Shrnutí</span><x-rich-editor :notes="(string) ($event['notes'] ?? '')" field="notes" :name="'events['.$index.'][notes]'" /></div>
    <button type="button" class="event-remove" data-action="remove" title="Odebrat akci">{!! icon('close') !!}</button>
</div>
