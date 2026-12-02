{{-- Řádek výpravy v zápisu; $index je pořadí, nebo __INDEX__ v šabloně pro přidání řádku (app.js). --}}
@php($field = fn (string $name): string => 'name="trips['.e($index).']['.$name.']" data-field="'.$name.'"')
<div class="event-row trip-row">
    <div class="event-grid">
        <label>Oddíl <select {!! $field('unit_id') !!}>
            <option value="">–</option>
            @foreach ($units as $unit)
                <option value="{{ (int) $unit['id'] }}" @selected((string) ($trip['unit_id'] ?? '') === (string) $unit['id'])>{{ $unit['label'] }}</option>
            @endforeach
        </select></label>
        <label>Kdy <input type="text" {!! $field('date_text') !!} maxlength="100" value="{{ $trip['date_text'] ?? '' }}" placeholder="např. 14.–16. 11."></label>
        <label>Družina <select {!! $field('group_id') !!}>
            <option value="">–</option>
            @foreach ($groups as $group)
                <option value="{{ (int) $group['id'] }}" data-unit="{{ (int) $group['parent_id'] }}" @selected((string) ($trip['group_id'] ?? '') === (string) $group['id'])>{{ \App\Support\Trips::groupOptionLabel($group, $units) }}</option>
            @endforeach
        </select></label>
        <label>Kam <input type="text" {!! $field('destination') !!} maxlength="255" value="{{ $trip['destination'] ?? '' }}"></label>
        <label>Kdo vede <input type="text" {!! $field('leader') !!} maxlength="255" value="{{ $trip['leader'] ?? '' }}"></label>
    </div>
    <button type="button" class="event-remove" data-action="remove" title="Odebrat výpravu">{!! icon('close') !!}</button>
</div>
