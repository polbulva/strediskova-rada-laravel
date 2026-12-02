<?php

use App\Support\Access;
use App\Support\Format;
use App\Support\Plan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

function planAdmin(): array
{
    return ['user' => Access::demoUser(Access::DEMO_ADMIN_ROLE, Access::demoRoleOptions())];
}

beforeEach(function (): void {
    Http::fake();
});

it('computes Czech holidays including Easter for 2027', function (): void {
    $holidays = Plan::czechHolidays(2027);

    expect($holidays)->toHaveCount(13)
        ->and($holidays['2027-03-26'])->toBe('Velký pátek')
        ->and($holidays['2027-03-29'])->toBe('Velikonoční pondělí')
        ->and($holidays['2027-12-24'])->toBe('Štědrý den')
        ->and(array_keys($holidays))->toBe(collect(array_keys($holidays))->sort()->values()->all())
        ->and(Plan::easterSunday(2027)->format('Y-m-d'))->toBe('2027-03-28');
});

it('returns season and calendar year ranges', function (): void {
    expect(Format::seasonRange('2026/2027'))->toBe(['2026-09-01', '2027-08-31'])
        ->and(Format::seasonRange('2027'))->toBe(['2027-01-01', '2027-12-31'])
        ->and(Format::isValidSeason('2026/2027'))->toBeTrue()
        ->and(Format::isValidSeason('2026/2028'))->toBeFalse();
});

it('builds a monthly timeline of events, holidays and breaks', function (): void {
    $events = [['id' => 1, 'event_date' => '2026-09-15', 'name' => 'Akce']];
    $breaks = [['id' => 5, 'name' => 'Prázdniny', 'date_from' => '2026-08-20', 'date_to' => '2026-09-02']];

    $timeline = Plan::buildPlanTimeline('2026/2027', $events, $breaks);

    expect(array_keys($timeline)[0])->toBe('2026-09')
        ->and($timeline['2026-09'][0]['kind'])->toBe('break')
        ->and($timeline['2026-09'][0]['date'])->toBe('2026-09-01')
        ->and($timeline['2026-09'][0]['from_real'])->toBe('2026-08-20')
        ->and(collect($timeline['2026-09'])->pluck('kind')->all())->toBe(['break', 'event', 'holiday'])
        ->and($timeline)->toHaveKey('2027-03');
});

it('lets users without edit access view but not change the plan', function (): void {
    $user = Access::demoUser(Access::DEMO_MEMBER_ROLE, Access::demoRoleOptions());
    expect(Access::can($user, 'plan'))->toBeTrue()
        ->and(Access::can($user, 'plan_edit'))->toBeFalse();

    $this->get(route('plan.index'))->assertRedirect();

    $this->withSession(['user' => $user]);
    $this->get(route('plan.index'))->assertOk()->assertDontSee('Přidat do plánu');
    $this->post(route('plan.events.store'), [])->assertForbidden();
    $this->post(route('plan.breaks.store'), [])->assertForbidden();
});

it('shows the plan with the add form to editors', function (): void {
    $this->withSession(planAdmin())
        ->get(route('plan.index', ['season' => '2026/2027']))
        ->assertOk()
        ->assertSee('Plán akcí, svátky a prázdniny')
        ->assertSee('Přidat do plánu')
        ->assertSee('Velikonoční pondělí');
});

it('creates, updates and deletes an event', function (): void {
    $this->withSession(planAdmin());

    $this->post(route('plan.events.store'), [
        'season' => '2026/2027',
        'events' => [['id' => '', 'name' => 'Tábor', 'date' => '2027-02-10', 'time' => '18:00', 'patron' => 'Jan']],
    ])->assertRedirect(route('plan.index', ['season' => '2026/2027']));

    $event = DB::table('events')->first();
    expect($event->name)->toBe('Tábor')->and($event->patron)->toBe('Jan');

    $this->put(route('plan.events.update', $event->id), [
        'season' => '2026/2027',
        'events' => [['id' => $event->id, 'name' => 'Tábor 2', 'date' => '2027-02-11', 'patron' => 'Jan']],
    ])->assertRedirect();
    expect(DB::table('events')->count())->toBe(1)
        ->and(DB::table('events')->value('name'))->toBe('Tábor 2');

    $this->get(route('plan.index', ['season' => '2026/2027', 'edit' => $event->id]))
        ->assertOk()->assertSee('Upravit akci')->assertSee('Tábor 2');

    $this->delete(route('plan.events.destroy', $event->id), ['season' => '2026/2027'])->assertRedirect();
    expect(DB::table('events')->count())->toBe(0);
});

it('rejects an invalid event', function (): void {
    $this->withSession(planAdmin())
        ->post(route('plan.events.store'), ['events' => [['name' => '', 'date' => '2027-02-10']]])
        ->assertRedirect();

    expect(DB::table('events')->count())->toBe(0);
});

it('deletes selected events in bulk', function (): void {
    $ids = [
        DB::table('events')->insertGetId(['name' => 'A', 'event_date' => '2026-10-01', 'patron' => '']),
        DB::table('events')->insertGetId(['name' => 'B', 'event_date' => '2026-10-02', 'patron' => '']),
    ];

    $this->withSession(planAdmin())->post(route('plan.events.destroyMany'), ['ids' => $ids])->assertRedirect();

    expect(DB::table('events')->count())->toBe(0);
});

it('creates and deletes a school break', function (): void {
    DB::table('school_breaks')->delete();
    $this->withSession(planAdmin());

    $this->post(route('plan.breaks.store'), ['break_name' => 'Jarní', 'break_from' => '2027-03-01', 'break_to' => ''])->assertRedirect();
    $break = DB::table('school_breaks')->first();
    expect($break->date_to)->toBe('2027-03-01');

    $this->post(route('plan.breaks.store'), ['break_name' => 'Špatné', 'break_from' => '2027-03-05', 'break_to' => '2027-03-01']);
    expect(DB::table('school_breaks')->count())->toBe(1);

    $this->delete(route('plan.breaks.destroy', $break->id))->assertRedirect();
    expect(DB::table('school_breaks')->count())->toBe(0);
});

it('downloads the plan as pdf', function (): void {
    DB::table('events')->insert(['name' => 'Akce', 'event_date' => '2026-10-01', 'patron' => '']);
    $this->withSession(planAdmin());

    foreach ([['season' => '2026/2027'], ['season' => '2026/2027', 'simple' => 1], ['year' => '2027']] as $query) {
        $response = $this->get(route('plan.pdf', $query));
        $response->assertOk();
        expect($response->headers->get('Content-Type'))->toContain('application/pdf')
            ->and(substr($response->getContent(), 0, 4))->toBe('%PDF');
    }
});
