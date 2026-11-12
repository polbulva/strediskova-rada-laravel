<?php

use App\Support\Access;
use App\Support\Schedule;
use Illuminate\Support\Facades\DB;

function scheduleLoginAs(string $role): void
{
    Access::flushCache();
    test()->withSession(['user' => Access::demoUser($role, Access::demoRoleOptions())]);
}

function clubroomId(): int
{
    return (int) DB::table('lookups')->where('type', 'clubroom')->orderBy('position')->value('id');
}

function meetingPayload(array $overrides = []): array
{
    return array_merge([
        'action' => 'save',
        'season' => '2026/2027',
        'group_name' => 'Rysi',
        'weekday' => 2,
        'time_from' => '16:00',
        'time_to' => '17:30',
        'clubroom_id' => clubroomId(),
    ], $overrides);
}

it('denies the schedule to a user without the role', function () {
    DB::table('module_settings')->insert(['module' => 'schedule', 'policy' => 'roles']);
    scheduleLoginAs(Access::DEMO_MEMBER_ROLE);

    $this->get(route('schedule.index'))->assertForbidden();
});

it('shows the schedule to an admin', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);

    $this->get(route('schedule.index', ['season' => '2026/2027']))
        ->assertOk()
        ->assertSee('Sezóna 2026/2027')
        ->assertSee('sch-dialog', false);
});

it('hides editing from a read-only member and rejects writes', function () {
    scheduleLoginAs(Access::DEMO_MEMBER_ROLE);

    $this->get(route('schedule.index'))->assertOk()->assertDontSee('sch-dialog', false);
    $this->post(route('schedule.store'), meetingPayload())->assertRedirect();
    $this->post(route('schedule.store'), meetingPayload(['ajax' => 1]))->assertForbidden();
    expect(DB::table('group_meetings')->count())->toBe(0);
});

it('creates and updates a group meeting', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('schedule.store'), meetingPayload())
        ->assertRedirect(route('schedule.index', ['season' => '2026/2027']));
    $meeting = DB::table('group_meetings')->first();
    expect($meeting->group_name)->toBe('Rysi')->and($meeting->weekday)->toBe(2);

    $this->post(route('schedule.store'), meetingPayload(['id' => $meeting->id, 'group_name' => 'Vlci']));
    expect(DB::table('group_meetings')->count())->toBe(1)
        ->and(DB::table('group_meetings')->value('group_name'))->toBe('Vlci');
});

it('validates a group meeting', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);

    $this->postJson(route('schedule.store'), meetingPayload(['group_name' => '', 'ajax' => 1]))
        ->assertOk()->assertJson(['error' => 'Vyplňte název družiny a den.']);
    $this->postJson(route('schedule.store'), meetingPayload(['time_from' => '25:99', 'ajax' => 1]))
        ->assertJson(['error' => 'Zkontrolujte zadaný čas.']);
    expect(DB::table('group_meetings')->count())->toBe(0);
});

it('moves a group meeting', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('schedule.store'), meetingPayload());
    $id = DB::table('group_meetings')->value('id');

    $this->post(route('schedule.store'), ['action' => 'move', 'id' => $id, 'weekday' => 4, 'clubroom_id' => '', 'season' => '2026/2027'])
        ->assertNoContent();
    expect(DB::table('group_meetings')->where('id', $id)->value('weekday'))->toBe(4)
        ->and(DB::table('group_meetings')->where('id', $id)->value('clubroom_id'))->toBeNull();

    $this->post(route('schedule.store'), ['action' => 'move', 'id' => $id, 'weekday' => 9])->assertStatus(400);
});

it('deletes a group meeting', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('schedule.store'), meetingPayload());

    $this->post(route('schedule.store'), ['action' => 'delete', 'id' => DB::table('group_meetings')->value('id'), 'season' => '2026/2027'])
        ->assertRedirect();
    expect(DB::table('group_meetings')->count())->toBe(0);
});

it('copies a season only into an empty one', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('schedule.store'), meetingPayload(['season' => '2025/2026']));

    $this->post(route('schedule.store'), ['action' => 'copy', 'season' => '2026/2027', 'from_season' => '2025/2026'])
        ->assertSessionHas('flash.type', 'success');
    expect(DB::table('group_meetings')->where('season', '2026/2027')->count())->toBe(1);

    $this->post(route('schedule.store'), ['action' => 'copy', 'season' => '2026/2027', 'from_season' => '2025/2026'])
        ->assertSessionHas('flash.type', 'error');
    expect(DB::table('group_meetings')->where('season', '2026/2027')->count())->toBe(1);
});

it('returns the partial timetable', function () {
    scheduleLoginAs(Access::DEMO_ADMIN_ROLE);
    $this->post(route('schedule.store'), meetingPayload());

    $this->get(route('schedule.index', ['partial' => 1, 'season' => '2026/2027']))
        ->assertOk()->assertSee('Rysi')->assertDontSee('<html', false);
});

it('saves lookups with ordering, deletion and parents', function () {
    $room = clubroomId();
    $otherRoom = (int) DB::table('lookups')->where('type', 'clubroom')->where('id', '!=', $room)->value('id');

    Schedule::saveLookups('clubroom', [$room => ['label' => '  Nová  '], $otherRoom => ['label' => 'x', 'delete' => '1']], ['Třetí', '']);
    $labels = array_column(Schedule::loadLookups('clubroom'), 'label');
    expect($labels)->toBe(['Nová', 'Třetí']);

    Schedule::saveLookups('unit', [], ['Oddíl'], [$room]);
    expect(Schedule::loadLookups('unit')[0]['parent_id'])->toBe($room);

    Schedule::saveLookups('clubroom', [$room => ['delete' => '1']], []);
    expect(Schedule::loadLookups('unit')[0]['parent_id'])->toBeNull();
});

it('computes and validates seasons', function () {
    expect(Schedule::previousSeason('2026/2027'))->toBe('2025/2026')
        ->and(Schedule::isValidSeason('2026/2027'))->toBeTrue()
        ->and(Schedule::isValidSeason('2026/2028'))->toBeFalse()
        ->and(Schedule::isValidSeason('abc'))->toBeFalse()
        ->and(Schedule::scheduleSeasons('2026/2027'))->toBe(['2027/2028', '2026/2027']);
});
