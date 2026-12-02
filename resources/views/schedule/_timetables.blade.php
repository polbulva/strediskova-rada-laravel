{{-- Rozpis schůzek ve stylu školního rozpisu, každá klubovna zvlášť: $clubrooms, $meetings, $editable. --}}
@forelse (\App\Support\Schedule::timetableSections($clubrooms, $meetings, $editable) as $roomId => $section)
    <section class="timetable">
        <h3>{{ $section['label'] }}</h3>
        <div class="tt-grid">
            @foreach ($section['days'] as $day => $dayMeetings)
                <div class="tt-day" data-sch-day="{{ $day }}" data-sch-room="{{ $roomId ?: '' }}">
                    <div class="tt-head"><span>{{ \App\Support\Schedule::WEEKDAYS[$day] }}</span>@if ($editable)<button type="button" class="tt-add" data-sch-add title="Přidat schůzku">+</button>@endif</div>
                    <div class="tt-body">
                        @foreach ($dayMeetings as $meeting)
                            @include('schedule._card')
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@empty
    <p class="muted">Zatím nejsou definovány žádné klubovny. Přidejte je v Administraci → Číselníky.</p>
@endforelse
