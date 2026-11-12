<?php

use App\Services\SkautisClient;
use App\Support\Access;
use App\Support\AppSettings;
use App\Support\Format;

function demoSession(string $role = Access::DEMO_ADMIN_ROLE): array
{
    return ['user' => Access::demoUser($role, Access::demoRoleOptions())];
}

it('shows the landing page to guests', function (): void {
    $this->get('/')->assertOk()->assertSee('Přihlášení přes skautIS');
});

it('redirects guests from protected pages to the landing page', function (): void {
    $this->get('/portal')->assertRedirect('/');
});

it('lets a demo user in only when demo login is enabled', function (): void {
    config(['strediskova.demo_login' => false]);
    $this->post('/login/demo', ['role' => Access::DEMO_ADMIN_ROLE])->assertRedirect('/');
    $this->get('/portal')->assertRedirect('/');

    config(['strediskova.demo_login' => true]);
    AppSettings::flush();
    $this->post('/login/demo', ['role' => Access::DEMO_ADMIN_ROLE])->assertRedirect('/portal');
    $this->get('/portal')->assertOk()->assertSee('Administrace');
});

it('rejects an unknown demo role', function (): void {
    config(['strediskova.demo_login' => true]);
    $this->post('/login/demo', ['role' => 'nonsense'])->assertRedirect('/');
});

it('shows modules by policy to a plain member', function (): void {
    $this->withSession(demoSession(Access::DEMO_MEMBER_ROLE))->get('/portal')
        ->assertOk()
        ->assertSee('Zápisy z rady')
        ->assertDontSee('Administrace');
});

it('grants a role access after the policy is changed', function (): void {
    $member = Access::demoUser(Access::DEMO_MEMBER_ROLE, Access::demoRoleOptions());
    expect(Access::can($member, 'admin'))->toBeFalse();

    DB::table('module_access')->insert(['module' => 'admin', 'role_key' => Access::DEMO_MEMBER_ROLE]);
    Access::flushCache();

    expect(Access::can($member, 'admin'))->toBeTrue();
});

it('treats configured usernames as super admins', function (): void {
    config(['strediskova.admin_usernames' => ['Boss']]);
    AppSettings::flush();
    $user = ['type' => 'skautis', 'username' => 'boss', 'role_key' => '', 'role_name' => '', 'unit_name' => ''];

    expect(Access::isSuperAdmin($user))->toBeTrue();
});

it('validates skautis login data', function (): void {
    $data = SkautisClient::parseLoginData([
        'skautIS_Token' => '12345678-1234-1234-1234-123456789abc',
        'skautIS_IDRole' => '55',
        'skautIS_DateLogout' => '12. 11. 2026 23:59:59',
    ]);

    expect($data['role_id'])->toBe(55)->and($data['logout_at'])->toBeInt();
    SkautisClient::parseLoginData(['skautIS_Token' => 'bad']);
})->throws(RuntimeException::class);

it('returns skautis callback failures to the landing page without csrf', function (): void {
    $this->post('/login', ['skautIS_Token' => 'bad'])->assertRedirect('/');
});

it('logs out and clears the session', function (): void {
    $this->withSession(demoSession())->get('/logout')->assertRedirect('/');
    $this->get('/portal')->assertRedirect('/');
});

it('computes the scout season', function (): void {
    expect(Format::season('2026-09-01'))->toBe('2026/2027')
        ->and(Format::season('2027-08-31'))->toBe('2026/2027')
        ->and(Format::isValidDate('2026-02-30'))->toBeFalse()
        ->and(Format::isValidTime('24:00'))->toBeFalse();
});

it('shows release notes', function (): void {
    $this->withSession(demoSession())->get('/novinky')->assertOk()->assertSee('Novinky v aplikaci');
});
