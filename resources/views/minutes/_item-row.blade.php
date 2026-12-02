{{--
    Bod osnovy zápisu; $index je pořadí, nebo __INDEX__ v šabloně pro přidání bodu (app.js).
    $host říká, kterou sekci bod obsahuje (trips, timetable, past, upcoming); její data jsou proměnné formuláře
    ($trips, $tripUnits, $tripGroups, $ttSeason, $canEditSchedule, $pastEvents, $upcomingEvents, $loadedEventIds, $pickableEvents).
--}}
@php($level = (int) ($item['level'] ?? 1))
<div class="item-row" data-level="{{ $level }}">
    <div class="item-head">
        <button type="button" class="collapse-toggle" data-action="toggle" title="Sbalit / rozbalit podbody">{!! icon('expand_more') !!}<span class="collapse-count"></span></button>
        <input type="hidden" data-field="level" value="{{ $level }}">
        <input type="hidden" data-field="type" value="{{ \App\Support\RichText::itemTypeOrEmpty($item['item_type'] ?? '') }}">
        <input type="text" data-field="title" name="items[{{ $index }}][title]" maxlength="255" placeholder="Název bodu" value="{{ $item['title'] ?? '' }}">
        <div class="item-actions">
            <button type="button" data-action="up" title="Posunout nahoru (i s podbody)">{!! icon('arrow_upward') !!}</button>
            <button type="button" data-action="down" title="Posunout dolů (i s podbody)">{!! icon('arrow_downward') !!}</button>
            <button type="button" data-action="outdent" title="Zrušit odsazení (bod)">{!! icon('format_indent_decrease') !!}</button>
            <button type="button" data-action="indent" title="Odsadit (podbod)">{!! icon('format_indent_increase') !!}</button>
            <button type="button" data-action="remove" title="Odebrat">{!! icon('close') !!}</button>
        </div>
    </div>
    <x-rich-editor :notes="$item['notes'] ?? ''" />
    @switch($host ?? null)
        @case('trips')
            <div class="item-trips"><strong>Výpravy</strong>@include('minutes._trips-editor', ['trips' => $trips, 'units' => $tripUnits, 'groups' => $tripGroups])</div>
            @break
        @case('past')
            @include('minutes._past-events-editor')
            @break
        @case('upcoming')
            @include('minutes._upcoming-events-editor')
            @break
        @case('timetable')
            <details class="form-timetable" open><summary>Rozpis schůzek družin</summary>@include('schedule._season', ['season' => $ttSeason, 'forPdf' => false, 'editable' => $canEditSchedule])</details>
            @break
    @endswitch
    <div class="item-foot"><label class="check"><input type="checkbox" data-field="carry" name="items[{{ $index }}][carry]" value="1" @checked(! empty($item['carry_over']))> Řešit na další radě</label>@if (! empty($item['carried']))<span class="badge">Převzato z minulé rady</span>@endif</div>
</div>
