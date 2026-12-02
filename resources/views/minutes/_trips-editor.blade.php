{{-- Úprava výprav v zápisu: $trips, $units (oddíly), $groups (družiny). --}}
<div class="trips-editor">
    <p class="muted">Oddíly a družiny se spravují v Administraci → Číselníky.</p>
    <div id="trips" data-name="trips">
        @foreach (array_values($trips) as $tripIndex => $trip)
            @include('minutes._trip-row', ['index' => (string) $tripIndex, 'trip' => $trip])
        @endforeach
    </div>
    <button class="button secondary" type="button" data-add="trips">+ Přidat výpravu</button>
</div>
