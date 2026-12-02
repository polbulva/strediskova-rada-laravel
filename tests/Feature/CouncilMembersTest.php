<?php

use App\Services\Skautis;
use App\Services\SkautisClient;
use App\Support\Access;
use App\Support\Members;
use Illuminate\Support\Facades\DB;

/**
 * Nahradí skautIS odpověďmi podle „služba/metoda“; hodnota Throwable se vyhodí jako chyba volání.
 *
 * @param  array<string, mixed>  $responses
 */
function fakeSkautis(array $responses): void
{
    Skautis::useClient(new class($responses) extends SkautisClient
    {
        /** @param array<string, mixed> $responses */
        public function __construct(private array $responses)
        {
            parent::__construct('12345678-1234-1234-1234-123456789abc', true);
        }

        public function call(string $service, string $method, array $arguments, string $token): mixed
        {
            $response = $this->responses[$service.'/'.$method] ?? [];
            $response = is_callable($response) ? $response($arguments) : $response;
            if ($response instanceof Throwable) {
                throw $response;
            }

            return $response;
        }
    });
}

function skautisAdmin(): array
{
    return array_merge(Access::demoUser(Access::DEMO_ADMIN_ROLE, []), ['type' => 'skautis', 'username' => 'admin', 'token' => 'token-123', 'unit_id' => 42]);
}

beforeEach(function (): void {
    config(['strediskova.admin_usernames' => ['admin']]);
});

afterEach(function (): void {
    Skautis::useClient(null);
});

it('loads council members by role id and role name', function (): void {
    fakeSkautis(['UserManagement/UserRoleALLUnit' => [
        (object) ['ID_Person' => 1, 'Person' => 'Alena Malá', 'Role' => 'Středisko: aktivní činovník', 'ID_Role' => 7],
        (object) ['ID_Person' => 1, 'Person' => 'Alena Malá', 'Role' => 'Středisko: vedoucí', 'ID_Role' => 9],
        (object) ['ID_Person' => 2, 'Person' => 'Bohumil Velký', 'Role' => 'Člen rady', 'ID_Role' => 100],
        (object) ['ID_Person' => 3, 'Person' => 'Cyril Host', 'Role' => 'Účastník sněmu', 'ID_Role' => 5],
    ]]);
    Members::saveCouncilRoleNames(['7', '9', 'Člen rady']);

    $result = Members::syncCouncilMembers(skautisAdmin());

    expect($result)->toBe(['members' => 2, 'rows' => 3, 'fallback' => ''])
        ->and(Members::councilNames())->toBe(['Alena Malá', 'Bohumil Velký']);
});

it('falls back to UserAll when UserRoleALLUnit is not allowed', function (): void {
    fakeSkautis([
        'UserManagement/UserRoleALLUnit' => new RuntimeException('zakázáno'),
        'UserManagement/UserAll' => [(object) ['ID' => 5, 'DisplayName' => 'Dana Nová'], (object) ['ID' => 6, 'DisplayName' => 'Emil Cizí']],
        'UserManagement/UserRoleAll' => fn (array $arguments) => $arguments['ID_User'] === 5
            ? (object) ['ID_Unit' => 42, 'DisplayName' => 'Středisko: aktivní činovník']
            : [(object) ['ID_Unit' => 99, 'DisplayName' => 'Středisko: aktivní činovník']],
    ]);

    $result = Members::syncCouncilMembers(skautisAdmin());

    expect($result['members'])->toBe(1)
        ->and($result['fallback'])->toBe('zakázáno')
        ->and(Members::councilNames())->toBe(['Dana Nová']);
});

it('reports an error and keeps the members when nobody matches', function (): void {
    DB::table('council_members')->insert(['skautis_user_id' => 1, 'name' => 'Původní člen']);
    fakeSkautis(['UserManagement/UserRoleALLUnit' => [(object) ['ID_Person' => 3, 'Person' => 'Cyril', 'Role' => 'Účastník sněmu']]]);
    $this->withSession(['user' => skautisAdmin()]);

    $this->post(route('admin.members.sync'))
        ->assertRedirect(route('admin.index', ['tab' => 'members']))
        ->assertSessionHas('flash.type', 'error');

    expect(Members::councilNames())->toBe(['Původní člen']);
});

it('requires a skautIS login for loading members', function (): void {
    $this->withSession(['user' => Access::demoUser(Access::DEMO_ADMIN_ROLE, [])]);

    $this->post(route('admin.members.sync'), ['council_roles' => ['7']])
        ->assertSessionHas('flash.type', 'error');

    expect(Members::councilRoleNames())->toBe(['7']);
});

it('replaces known roles with the skautIS role catalog', function (): void {
    Access::rememberRole('stara', 'Stará role');
    fakeSkautis(['UserManagement/RoleAll' => fn (array $arguments) => $arguments['ID_UnitType'] === 'stredisko'
        ? [(object) ['ID' => 7, 'DisplayName' => 'Středisko: aktivní činovník'], (object) ['ID' => 8, 'DisplayName' => 'Skrytá', 'IsHidden' => true]]
        : (object) ['ID' => 20, 'DisplayName' => 'Oddíl: vedoucí']]);
    $this->withSession(['user' => skautisAdmin()]);

    $this->post(route('admin.roles.sync'), ['unit_types' => ['stredisko', 'oddil'], 'return_tab' => 'members'])
        ->assertRedirect(route('admin.index', ['tab' => 'members']))
        ->assertSessionHas('flash.message', 'Načteno rolí ze skautISu: 2.');

    expect(DB::table('known_roles')->orderBy('role_key')->pluck('label', 'role_key')->all())
        ->toBe(['20' => 'Oddíl: vedoucí', '7' => 'Středisko: aktivní činovník']);
});

it('hides filtered roles but keeps roles that have access', function (): void {
    Access::rememberRole('7', 'Aktivní činovník');
    Access::rememberRole('8', 'Účastník sněmu');
    Access::rememberRole('9', 'Hospodář');
    DB::table('module_access')->insert(['module' => 'plan', 'role_key' => '9']);
    $this->withSession(['user' => Access::demoUser(Access::DEMO_ADMIN_ROLE, [])]);

    $this->post(route('admin.roles.filter'), ['hidden_roles' => ['8', '9']])->assertSessionHas('flash.type', 'success');

    $known = $this->get(route('admin.index', ['tab' => 'permissions']))->assertOk()->viewData('known');
    expect(array_map('strval', array_keys($known)))->toBe(['7', '9']);
});

it('loads unit functions from the public registry when FunctionAll is denied', function (): void {
    fakeSkautis([
        'OrganizationUnit/FunctionAll' => new RuntimeException('zakázáno'),
        'OrganizationUnit/FunctionAllRegistry' => fn (array $arguments) => $arguments['ReturnStatutory']
            ? (object) ['Person' => 'Alena Malá']
            : [],
    ]);
    $this->withSession(['user' => skautisAdmin()]);

    $this->post(route('admin.functions.sync'))->assertSessionHas('flash.message', 'Načteno obsazení funkcí: 1.');
    $this->get(route('admin.index', ['tab' => 'members']))->assertOk()->assertSee('Statutární zástupce');
});

it('offers council attendance in the minutes form', function (): void {
    $this->withSession(['user' => Access::demoUser(Access::DEMO_ADMIN_ROLE, [])]);
    $this->get(route('minutes.index', ['new' => 1]))->assertOk()->assertDontSee('attendance-dialog');

    DB::table('council_members')->insert(['skautis_user_id' => 1, 'name' => 'Alena Malá']);
    $this->get(route('minutes.index', ['new' => 1]))->assertOk()
        ->assertSee('attendance-dialog')
        ->assertSee('data-member="Alena Malá"', false);
});
