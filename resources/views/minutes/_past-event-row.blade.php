{{-- Proběhlá akce s vyhodnocením; $index je pořadí, nebo __INDEX__ v šabloně pro přidání řádku (app.js). --}}
@php($pastField = fn (string $name): string => 'name="past['.e($index).']['.$name.']" data-field="'.$name.'"')
<div class="event-row past">
    <input type="hidden" {!! $pastField('id') !!} value="{{ $event['id'] ?? '' }}">
    <div class="event-grid">
        <label>Název akce <input type="text" {!! $pastField('name') !!} maxlength="255" value="{{ $event['name'] ?? '' }}"></label>
        <label>Termín <input type="date" {!! $pastField('date') !!} value="{{ $event['event_date'] ?? '' }}"></label>
        <label>Čas (nepovinně) <input type="time" {!! $pastField('time') !!} value="{{ \App\Support\Format::inputTime($event['event_time'] ?? null) }}"></label>
        <label>Garant <input type="text" {!! $pastField('patron') !!} maxlength="255" value="{{ $event['patron'] ?? '' }}"></label>
    </div>
    <div class="event-summary"><span>Shrnutí / vyhodnocení</span><x-rich-editor :notes="(string) ($event['evaluation'] ?? '')" field="evaluation" :name="'past['.$index.'][evaluation]'" /></div>
    <button type="button" class="event-remove" data-action="remove" title="Odebrat akci">{!! icon('close') !!}</button>
</div>
