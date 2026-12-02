{{-- Rozpis schůzek sezóny v zápisu: $season; $forPdf = tabulka pro PDF; $editable = úpravy přímo v zápisu (načítá se znovu ajaxem). --}}
@php($seasonData = \App\Support\Schedule::seasonData($season))
@if ($seasonData === null)
    <p class="muted">Rozpis schůzek se nepodařilo načíst.</p>
@elseif (($editable ?? false) && ! ($forPdf ?? false))
    <div class="tt-wrap" data-tt-live>@include('schedule._timetables', ['clubrooms' => $seasonData['clubrooms'], 'meetings' => $seasonData['meetings'], 'editable' => true])</div>
@elseif (! $seasonData['meetings'])
    <p class="muted">Rozpis schůzek pro sezónu {{ $season }} zatím není vyplněn.</p>
@elseif ($forPdf ?? false)
    @include('schedule._timetables-pdf', ['clubrooms' => $seasonData['clubrooms'], 'meetings' => $seasonData['meetings']])
@else
    <div class="tt-wrap">@include('schedule._timetables', ['clubrooms' => $seasonData['clubrooms'], 'meetings' => $seasonData['meetings'], 'editable' => false])</div>
@endif
