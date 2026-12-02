<?php

use App\Services\Calendar;
use App\Services\Pdf;
use App\Support\Events;
use App\Support\RichText;
use App\Support\Trips;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('sanitizes rich notes html', function () {
    $raw = RichText::NOTES_MARKER.'<p onclick="x()">Ahoj <b>svět</b><script>alert(1)</script></p>'
        .'<a href="javascript:alert(1)">zlý</a><a href="https://example.com">dobrý</a><img src="http://x/y.png">';
    $clean = RichText::sanitizeNotesHtml($raw);

    expect($clean)->toStartWith(RichText::NOTES_MARKER)
        ->and($clean)->toContain('<b>svět</b>')
        ->and($clean)->toContain('href="https://example.com"')
        ->and($clean)->not->toContain('script')
        ->and($clean)->not->toContain('onclick')
        ->and($clean)->not->toContain('javascript:')
        ->and($clean)->not->toContain('<img');
});

it('keeps plain notes and empties blank rich notes', function () {
    expect(RichText::sanitizeNotesHtml("  prostý\r\ntext "))->toBe("prostý\ntext")
        ->and(RichText::sanitizeNotesHtml(RichText::NOTES_MARKER.'<p> </p>'))->toBe('')
        ->and(RichText::itemTypeOrEmpty('trips'))->toBe('trips')
        ->and(RichText::itemTypeOrEmpty('bogus'))->toBe('')
        ->and(RichText::guessItemType('Výpravy'))->toBe('trips');
});

it('parses ICS with a weekly recurrence, exdate and a single event', function () {
    $ics = "BEGIN:VCALENDAR\r\n"
        ."BEGIN:VEVENT\r\nUID:weekly1\r\nSUMMARY:Rada\\, týdně\r\nDTSTART;TZID=Europe/Prague:20270104T180000\r\nDTEND;TZID=Europe/Prague:20270104T190000\r\n"
        ."RRULE:FREQ=WEEKLY;COUNT=4\r\nEXDATE;TZID=Europe/Prague:20270111T180000\r\nEND:VEVENT\r\n"
        ."BEGIN:VEVENT\r\nUID:single1\r\nSUMMARY:Výprava\r\nDTSTART;VALUE=DATE:20270120\r\nDTEND;VALUE=DATE:20270122\r\nEND:VEVENT\r\n"
        ."END:VCALENDAR\r\n";
    $zone = Calendar::calendarTimezone();
    $items = Calendar::parseIcs($ics, new DateTimeImmutable('2027-01-01', $zone), new DateTimeImmutable('2027-02-28', $zone));

    $dates = array_map(fn ($i) => $i['start']->format('Y-m-d H:i'), $items);
    expect($dates)->toBe(['2027-01-04 18:00', '2027-01-18 18:00', '2027-01-20 00:00', '2027-01-25 18:00'])
        ->and($items[0]['title'])->toBe('Rada, týdně')
        ->and($items[2]['all_day'])->toBeTrue()
        ->and(Calendar::icsEventEnd($items[2]))->toBe(['end_date' => '2027-01-21', 'end_time' => null]);
});

it('expands a monthly first-sunday rule', function () {
    $zone = Calendar::calendarTimezone();
    $start = new DateTimeImmutable('2027-01-03 10:00:00', $zone);
    $result = Calendar::expandRule($start, 'FREQ=MONTHLY;BYDAY=1SU;COUNT=3', $start, new DateTimeImmutable('2027-12-31', $zone));

    expect(array_map(fn ($d) => $d->format('Y-m-d'), $result))->toBe(['2027-01-03', '2027-02-07', '2027-03-07']);
});

it('validates event rows', function () {
    $rows = Events::parseEventRows([
        ['name' => 'Tábor', 'date' => '2027-07-01', 'time' => '08:00', 'end_date' => '2027-07-10', 'end_time' => '', 'patron' => 'Jan', 'notes' => ''],
        ['name' => '', 'date' => '', 'time' => '', 'patron' => '', 'notes' => ''],
    ]);
    expect($rows)->toHaveCount(1)
        ->and(Events::validateEventRows($rows))->toBeNull();

    $bad = $rows;
    $bad[0]['end_date'] = '2027-06-01';
    expect(Events::validateEventRows($bad))->toBe('U akce „Tábor“ zkontrolujte datum konce.');

    $bad = $rows;
    $bad[0]['event_date'] = '2027-13-01';
    expect(Events::validateEventRows($bad))->toBe('U akce „Tábor“ zadejte platný termín.');

    expect(Events::eventWhen($rows[0], true))->toBe('1. 7. 2027 v 08:00 – 10. 7. 2027');
});

it('saves and loads meeting events round trip', function () {
    $meetingId = DB::table('meetings')->insertGetId(array_merge(
        collect(Schema::getColumns('meetings'))->reject(fn ($c) => $c['auto_increment'] || $c['nullable'] || $c['default'] !== null)
            ->mapWithKeys(fn ($c) => [$c['name'] => str_contains($c['type'], 'date') ? '2027-01-01' : (str_contains($c['type'], 'int') ? 1 : 'x')])->all(),
    ));

    $upcoming = Events::parseEventRows([['name' => 'Ples', 'date' => '2027-02-01', 'time' => '19:00', 'patron' => 'Eva', 'notes' => '']]);
    $past = Events::parsePastRows([['name' => 'Schůzka', 'date' => '2026-12-01', 'time' => '', 'patron' => '', 'evaluation' => 'Dobré']]);
    Events::saveMeetingEvents($meetingId, $upcoming, $past);

    $loadedUpcoming = Events::loadMeetingEvents($meetingId, 'upcoming');
    $loadedPast = Events::loadMeetingEvents($meetingId, 'past');
    expect($loadedUpcoming)->toHaveCount(1)
        ->and($loadedUpcoming[0]['name'])->toBe('Ples')
        ->and(Events::eventTime($loadedUpcoming[0]))->toBe('19:00')
        ->and($loadedPast[0]['evaluation'])->toBe('Dobré')
        ->and(Events::loadUpcomingEvents('2027-01-01'))->toHaveCount(1)
        ->and(view('minutes._event-blocks', ['events' => $loadedUpcoming, 'summaryField' => 'notes', 'empty' => ''])->render())->toContain('Ples');

    // odebrání chystané akce ji smaže
    Events::saveMeetingEvents($meetingId, [], $past, [$loadedUpcoming[0]['id']]);
    expect(DB::table('events')->where('name', 'Ples')->exists())->toBeFalse();
});

it('saves the agenda template', function () {
    Events::saveAgendaTemplate([], [['title' => 'Nový bod', 'level' => 2, 'carry' => '1', 'type' => 'trips'], ['title' => ' ']]);
    expect(Events::loadAgendaTemplate())->toContain([2, 'Nový bod', 1, 'trips']);
});

it('parses, saves and loads trips', function () {
    $meetingId = DB::table('meetings')->insertGetId(array_merge(
        collect(Schema::getColumns('meetings'))->reject(fn ($c) => $c['auto_increment'] || $c['nullable'] || $c['default'] !== null)
            ->mapWithKeys(fn ($c) => [$c['name'] => str_contains($c['type'], 'date') ? '2027-01-01' : (str_contains($c['type'], 'int') ? 1 : 'x')])->all(),
    ));
    $unit = DB::table('lookups')->insertGetId(['type' => 'unit', 'label' => 'Oddíl A', 'position' => 1]);
    $group = DB::table('lookups')->insertGetId(['type' => 'group', 'label' => 'Orli', 'parent_id' => $unit, 'position' => 1]);

    $rows = Trips::parseTripRows([
        ['unit_id' => (string) $unit, 'date_text' => '14.–16. 11.', 'group_id' => (string) $group, 'destination' => 'Chata', 'leader' => 'Petr'],
        ['unit_id' => '', 'date_text' => '', 'group_id' => '', 'destination' => '', 'leader' => ''],
    ]);
    expect($rows)->toHaveCount(1);

    Trips::saveMeetingTrips($meetingId, $rows);
    $loaded = Trips::loadMeetingTrips($meetingId);
    expect($loaded)->toHaveCount(1)
        ->and($loaded[0]['destination'])->toBe('Chata')
        ->and($loaded[0]['group_label'])->toBe('Orli')
        ->and($loaded[0]['unit_id'])->toBe($unit)
        ->and(view('minutes._trip-tables', ['trips' => $loaded])->render())->toContain('Oddíl A')->toContain('Chata');
});

it('renders a PDF response', function () {
    $response = Pdf::response('<h2>Test</h2><p>Příliš žluťoučký kůň</p>', 'test.pdf', true);

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')
        ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
});
