<?php

use App\Support\Access;
use App\Support\Minutes;
use Illuminate\Support\Facades\DB;

function minutesAs(string $role): void
{
    test()->withSession(['user' => Access::demoUser($role, Access::demoRoleOptions())]);
}

function minutesPayload(array $overrides = []): array
{
    return array_merge([
        'meeting_number' => '',
        'meeting_date' => '2026-10-05',
        'time_from' => '18:00',
        'time_to' => '20:00',
        'place' => 'Klubovna',
        'attendees' => 'Jana, Petr',
        'absentees' => 'Karel',
        'items' => [
            ['title' => 'Zprávy z VOJ', 'level' => 1, 'notes' => 'Vše v pořádku', 'carry' => 1],
            ['title' => 'Chata', 'level' => 1],
            ['title' => 'Oprava', 'level' => 2, 'notes' => 'Střecha'],
        ],
        'resolutions' => [['text' => 'Schvalujeme rozpočet', 'for' => '5', 'against' => '0', 'abstain' => '1']],
        'events' => [['name' => 'Tábor', 'date' => '2026-12-01', 'patron' => 'Eva']],
        'trips' => [['date_text' => '10.–12. 10.', 'destination' => 'Sázava', 'leader' => 'Tom']],
    ], $overrides);
}

it('denies edit writes without permission and allows reading', function () {
    minutesAs(Access::DEMO_MEMBER_ROLE);

    $this->get(route('minutes.index'))->assertOk();
    $this->get(route('minutes.index', ['new' => 1]))->assertOk()->assertDontSee('Nový zápis');
    $this->post(route('minutes.store'), minutesPayload())->assertForbidden();
    expect(DB::table('meetings')->count())->toBe(0);
});

it('redirects guests away from minutes', function () {
    $this->get(route('minutes.index'))->assertRedirect();
});

it('builds the agenda with carry-over from the previous minutes', function () {
    $previous = [
        ['level' => 1, 'title' => 'Chata', 'item_type' => '', 'notes' => 'Poznámka', 'carry_over' => 1],
        ['level' => 2, 'title' => 'Nový podbod', 'item_type' => '', 'notes' => 'X', 'carry_over' => 1],
        ['level' => 1, 'title' => 'Dotace', 'item_type' => '', 'notes' => 'Ne', 'carry_over' => 0],
        ['level' => 1, 'title' => 'Extra', 'item_type' => '', 'notes' => 'E', 'carry_over' => 1],
    ];
    $agenda = Minutes::buildAgenda($previous);

    $chata = collect($agenda)->firstWhere('title', 'Chata');
    expect($chata['notes'])->toBe('Poznámka')->and($chata['carried'])->toBe(1);
    expect(collect($agenda)->firstWhere('title', 'Dotace')['notes'])->toBe('');
    expect(collect($agenda)->firstWhere('title', 'Extra')['level'])->toBe(1);

    $titles = array_column($agenda, 'title');
    expect($titles)->toContain('Nový podbod')->and(count($titles))->toBe(count(Minutes::DEFAULT_AGENDA) + 2);
    expect(array_search('Nový podbod', $titles))->toBeLessThan(array_search('Extra', $titles));
});

it('numbers items per level', function () {
    $items = Minutes::numberedItems([
        ['level' => 1], ['level' => 2], ['level' => 2], ['level' => 3], ['level' => 4], ['level' => 5], ['level' => 1], ['level' => 2],
    ]);

    expect(array_column($items, 'label'))->toBe(['1.', 'a)', 'b)', '1)', '(a)', '–', '2.', 'a)']);
});

it('renders plain notes as nested bullet lists with links', function () {
    $html = Minutes::renderPlainNotes("První <b>\n  - vnořený https://example.com/x\n\nDruhý");

    expect($html)->toBe('<ul><li>První &lt;b&gt;<ul><li>vnořený <a href="https://example.com/x" target="_blank" rel="noopener noreferrer">https://example.com/x</a></li></ul></li><li>Druhý</li></ul>');
    expect(Minutes::renderPlainNotes(null))->toBe('');
});

it('creates a meeting round trip with items, resolutions, events and trips', function () {
    minutesAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('minutes.store'), minutesPayload(['meeting_number' => '3']))
        ->assertRedirect(route('minutes.index', ['id' => 1, 'saved' => 1]));

    $meeting = Minutes::loadMeeting(1);
    expect($meeting['season'])->toBe('2026/2027')
        ->and($meeting['meeting_number'])->toBe(3)
        ->and($meeting['items'])->toHaveCount(3)
        ->and($meeting['items'][0]['carry_over'])->toBe(1)
        ->and($meeting['resolutions'][0]['votes_for'])->toBe(5)
        ->and($meeting['events_upcoming'])->toHaveCount(1)
        ->and($meeting['trips'][0]['destination'])->toBe('Sázava');

    $this->get(route('minutes.index', ['id' => 1, 'saved' => 1]))
        ->assertOk()
        ->assertSee('Zápis byl uložen.')
        ->assertSee('Zápis ze střediskové rady č. 3 rok 2026/2027')
        ->assertSee('Schvalujeme rozpočet')
        ->assertSee('Sázava');

    $this->get(route('minutes.index', ['edit' => 1]))->assertOk()->assertSee('Úprava zápisu')->assertSee('Klubovna');

    $this->post(route('minutes.update', ['id' => 1]), minutesPayload(['meeting_number' => '3', 'place' => 'Chata', 'items' => [['title' => 'Jediný', 'level' => 1]], 'resolutions' => [], 'trips' => []]))
        ->assertRedirect();
    $meeting = Minutes::loadMeeting(1);
    expect($meeting['place'])->toBe('Chata')->and($meeting['items'])->toHaveCount(1)->and($meeting['resolutions'])->toBe([])->and($meeting['trips'])->toBe([]);
});

it('validates the form and keeps entered data', function () {
    minutesAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('minutes.store'), minutesPayload(['place' => '', 'meeting_number' => '1']))
        ->assertOk()
        ->assertSee('Vyplňte číslo rady, datum a místo konání.')
        ->assertSee('Jana, Petr');
    $this->post(route('minutes.store'), minutesPayload(['meeting_number' => '1', 'time_from' => '25:00']))
        ->assertSee('Zkontrolujte zadaný čas.');
    expect(DB::table('meetings')->count())->toBe(0);
});

it('prefills the next meeting number and values from the previous meeting', function () {
    minutesAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('minutes.store'), minutesPayload(['meeting_number' => '4', 'next_meeting_date' => '2026-11-02', 'next_meeting_time' => '17:30']));

    $this->get(route('minutes.index', ['new' => 1]))
        ->assertOk()
        ->assertSee('Nový zápis')
        ->assertSee('value="5"', false)
        ->assertSee('value="2026-11-02"', false)
        ->assertSee('value="17:30"', false)
        ->assertSee('Převzato z minulé rady');
});

it('deletes a meeting', function () {
    minutesAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('minutes.store'), minutesPayload(['meeting_number' => '1']));

    $this->post(route('minutes.destroy', ['id' => 1]))->assertRedirect(route('minutes.index', ['deleted' => 1]));
    expect(DB::table('meetings')->count())->toBe(0);
    $this->get(route('minutes.index', ['deleted' => 1]))->assertSee('Zápis byl smazán.');
});

it('downloads the minutes as a pdf', function () {
    minutesAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('minutes.store'), minutesPayload(['meeting_number' => '1']));

    $response = $this->get(route('minutes.pdf', ['id' => 1]));
    $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->getContent())->toStartWith('%PDF');
    $this->get(route('minutes.pdf', ['id' => 99]))->assertNotFound();
});
