<?php

use Illuminate\Support\Facades\Artisan;

it('hides the migration endpoint when no deploy token is configured', function (): void {
    config(['strediskova.deploy_token' => '']);

    $this->get(route('deploy.migrate'))->assertNotFound();
    $this->get(route('deploy.migrate', ['token' => '']))->assertNotFound();
});

it('rejects a wrong deploy token', function (): void {
    config(['strediskova.deploy_token' => 'spravny-token']);

    $this->get(route('deploy.migrate'))->assertNotFound();
    $this->get(route('deploy.migrate', ['token' => 'spatny-token']))->assertNotFound();
});

it('runs the migrations with the correct deploy token', function (): void {
    config(['strediskova.deploy_token' => 'spravny-token']);

    $this->get(route('deploy.migrate', ['token' => 'spravny-token']))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Nothing to migrate');
});

it('reports a failed migration with a server error', function (): void {
    config(['strediskova.deploy_token' => 'spravny-token']);
    Artisan::shouldReceive('call')->once()->with('migrate', ['--force' => true])->andThrow(new RuntimeException('database is locked'));

    $this->get(route('deploy.migrate', ['token' => 'spravny-token']))
        ->assertServerError()
        ->assertSee('Migrace selhala: database is locked');
});

it('limits repeated attempts to guess the token', function (): void {
    config(['strediskova.deploy_token' => 'spravny-token']);

    foreach (range(1, 5) as $attempt) {
        $this->get(route('deploy.migrate', ['token' => "pokus-{$attempt}"]))->assertNotFound();
    }

    $this->get(route('deploy.migrate', ['token' => 'spravny-token']))->assertTooManyRequests();
});
