<?php

use App\Support\Access;
use App\Support\AppSettings;
use App\Support\Logo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

function loginAs(string $role): void
{
    test()->withSession(['user' => Access::demoUser($role, Access::demoRoleOptions())]);
}

afterEach(function (): void {
    Logo::remove();
});

it('denies the administration to a member and allows it to an admin', function (): void {
    loginAs(Access::DEMO_MEMBER_ROLE);
    $this->get(route('admin.index'))->assertForbidden();
    $this->post(route('admin.permissions.save'))->assertForbidden();

    loginAs(Access::DEMO_ADMIN_ROLE);
    foreach (['permissions', 'lookups', 'agenda', 'connections'] as $tab) {
        $this->get(route('admin.index', ['tab' => $tab]))->assertOk();
    }
});

it('saves permissions and grants access to the selected role', function (): void {
    loginAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('admin.permissions.save'), [
        'policy' => ['plan' => 'roles'],
        'roles' => ['plan' => ['vedouci']],
        'extra_roles' => ['plan' => 'pokladnik; jiny', 'admin' => 'adminRole'],
    ])->assertRedirect(route('admin.index', ['tab' => 'permissions']))
        ->assertSessionHas('flash.type', 'success');

    expect(DB::table('module_settings')->where('module', 'plan')->value('policy'))->toBe('roles')
        ->and(DB::table('module_settings')->where('module', 'minutes')->value('policy'))->toBe('all')
        ->and(DB::table('module_access')->where('module', 'plan')->pluck('role_key')->sort()->values()->all())
        ->toBe(['jiny', 'pokladnik', 'vedouci']);

    $granted = Access::demoUser('pokladnik', []);
    $denied = Access::demoUser('nikdo', []);
    expect(Access::can($granted, 'plan'))->toBeTrue()
        ->and(Access::can($denied, 'plan'))->toBeFalse()
        ->and(Access::can($denied, 'minutes'))->toBeTrue();
});

it('refuses permissions that would remove the current user from the administration', function (): void {
    $this->withSession(['user' => array_merge(Access::demoUser('custom', []), ['type' => 'skautis', 'username' => 'x'])]);
    DB::table('module_access')->insert(['module' => 'admin', 'role_key' => 'custom']);

    $this->post(route('admin.permissions.save'), ['extra_roles' => ['admin' => 'other']])
        ->assertSessionHas('flash.type', 'error');

    expect(DB::table('module_access')->where('module', 'admin')->pluck('role_key')->all())->toBe(['custom']);
});

it('saves skautIS settings and validates the app id', function (): void {
    loginAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('admin.settings.save'), ['skautis_app_id' => 'nonsense'])
        ->assertSessionHas('flash.type', 'error');

    $guid = '12345678-1234-1234-1234-123456789abc';
    $this->post(route('admin.settings.save'), ['skautis_app_id' => $guid, 'skautis_test' => '0', 'demo_login' => '1'])
        ->assertSessionHas('flash.type', 'success');

    expect(AppSettings::get('skautis_app_id'))->toBe($guid)
        ->and(AppSettings::get('skautis_test'))->toBeFalse()
        ->and(AppSettings::get('demo_login'))->toBeTrue();
});

it('rejects a calendar address without https', function (): void {
    loginAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('admin.calendar.save'), ['calendar_ics_url' => 'http://example.com/a.ics'])
        ->assertSessionHas('flash.type', 'error');
});

it('saves lookups', function (): void {
    loginAs(Access::DEMO_ADMIN_ROLE);
    $existing = DB::table('lookups')->where('type', 'category')->orderBy('position')->first();

    $this->post(route('admin.lookups.save'), [
        'lookups' => ['category' => [$existing->id => ['label' => 'Přejmenováno']]],
        'new' => ['category' => ['Nová kategorie']],
    ])->assertRedirect(route('admin.index', ['tab' => 'lookups']))
        ->assertSessionHas('flash.type', 'success');

    expect(DB::table('lookups')->where('id', $existing->id)->value('label'))->toBe('Přejmenováno')
        ->and(DB::table('lookups')->where('type', 'category')->where('label', 'Nová kategorie')->exists())->toBeTrue();
});

it('saves the agenda template', function (): void {
    loginAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('admin.agenda.save'), [
        'agenda_new' => ['n1' => ['level' => 1, 'title' => 'Nový bod osnovy', 'carry' => '1', 'type' => '']],
    ])->assertRedirect(route('admin.index', ['tab' => 'agenda']))
        ->assertSessionHas('flash.type', 'success');

    $row = DB::table('agenda_template')->where('title', 'Nový bod osnovy')->first();
    expect($row)->not->toBeNull()
        ->and((bool) $row->always_carry)->toBeTrue();
});

it('uploads and removes the logo and validates the file', function (): void {
    loginAs(Access::DEMO_ADMIN_ROLE);

    $this->post(route('admin.logo.store'))->assertSessionHas('flash.type', 'error');
    $this->post(route('admin.logo.store'), ['logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])
        ->assertSessionHas('flash.type', 'error');
    expect(Logo::path())->toBeNull();

    $this->post(route('admin.logo.store'), ['logo' => UploadedFile::fake()->image('logo.png', 40, 40)])
        ->assertSessionHas('flash.type', 'success');
    expect(Logo::path())->not->toBeNull();

    $this->delete(route('admin.logo.destroy'))->assertSessionHas('flash.type', 'success');
    expect(Logo::path())->toBeNull();
});
