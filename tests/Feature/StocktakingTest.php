<?php

use App\Support\Access;
use Illuminate\Support\Facades\DB;

/**
 * Chata s podmístem Půda, samostatný Sklep a položky: lopata (chata), lano (půda), plachta (sklep), stará sekera (vyřazená).
 *
 * @return array{chata: int, puda: int, sklep: int, lopata: int, lano: int, plachta: int, sekera: int}
 */
function stocktakingFixture(): array
{
    $place = fn (string $label, string $code, ?int $parent = null): int => DB::table('lookups')
        ->insertGetId(['type' => 'warehouse', 'label' => $label, 'position' => 1, 'parent_id' => $parent, 'code' => $code]);
    $chata = $place('Chata', 'CHATA');
    $puda = $place('Půda', 'PUDAA', $chata);
    $sklep = $place('Sklep', 'SKLEP');
    $item = fn (string $number, string $name, string $code, ?int $location, ?string $disposed = null): int => DB::table('inventory_items')
        ->insertGetId(['inventory_number' => $number, 'name' => $name, 'label_code' => $code, 'warehouse_id' => $location, 'disposed_on' => $disposed]);

    return [
        'chata' => $chata, 'puda' => $puda, 'sklep' => $sklep,
        'lopata' => $item('25-001', 'Lopata', 'LOPAT', $chata),
        'lano' => $item('25-002', 'Lano', 'LANOO', $puda),
        'plachta' => $item('25-003', 'Plachta', 'PLACH', $sklep),
        'sekera' => $item('25-004', 'Sekera', 'SEKER', $chata, '2026-01-01'),
    ];
}

function stocktakingUser(string $role = Access::DEMO_ADMIN_ROLE): void
{
    test()->withSession(['user' => Access::demoUser($role, [])]);
}

function startStocktaking(?int $locationId = null): int
{
    test()->post(route('stocktaking.store'), ['name' => 'Test', 'location_id' => $locationId]);

    return (int) DB::table('stocktakings')->max('id');
}

it('is available only to permitted roles', function (): void {
    stocktakingUser('nikdo');
    $this->get(route('stocktaking.index'))->assertForbidden();

    DB::table('module_access')->insert(['module' => 'stocktaking', 'role_key' => 'inventurnik']);
    Access::flushCache();
    stocktakingUser('inventurnik');
    $this->get(route('stocktaking.index'))->assertOk();
});

it('switches the location by its code and asks for it before item scans', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();

    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LOPAT'])
        ->assertOk()->assertJson(['type' => 'need_location']);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'https://example.cz/k/chata'])
        ->assertOk()->assertJson(['type' => 'location', 'location' => ['id' => $fixture['chata'], 'path' => 'Chata']]);

    expect(DB::table('stocktaking_scans')->count())->toBe(0);
});

it('evaluates scans against the expected location', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();
    $scan = fn (string $code) => $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => $code, 'location_id' => $fixture['chata']]);

    $scan('lopat')->assertOk()->assertJson(['result' => 'ok', 'name' => 'Lopata', 'summary' => ['found' => 1, 'expected' => 3]]);
    $scan('LANOO')->assertJson(['result' => 'elsewhere', 'expected_label' => 'Chata › Půda']);
    $scan('SEKER')->assertJson(['result' => 'disposed']);
    $scan('NEZNA')->assertJson(['result' => 'unknown', 'item_id' => null]);

    expect(DB::table('inventory_items')->where('id', $fixture['lopata'])->value('last_seen_location_id'))->toBe($fixture['chata'])
        ->and(DB::table('stocktaking_scans')->count())->toBe(4);
});

it('keeps one record per item and ignores a resent scan', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();

    $first = $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LANOO', 'location_id' => $fixture['chata'], 'scan_id' => 'uuid-1'])->json();
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LANOO', 'location_id' => $fixture['puda'], 'scan_id' => 'uuid-1'])
        ->assertJson(['id' => $first['id'], 'result' => 'elsewhere']);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LANOO', 'location_id' => $fixture['puda'], 'scan_id' => 'uuid-2'])
        ->assertJson(['id' => $first['id'], 'result' => 'ok']);

    expect(DB::table('stocktaking_scans')->count())->toBe(1);
});

it('moves an item found elsewhere and records the move', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();
    $scan = $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'PLACH', 'location_id' => $fixture['chata']])->json();

    $this->postJson(route('stocktaking.move', ['id' => $id, 'scan' => $scan['id']]))
        ->assertOk()->assertJson(['result' => 'moved', 'message' => 'Přesunuto sem z: Sklep.']);

    expect((int) DB::table('inventory_items')->where('id', $fixture['plachta'])->value('warehouse_id'))->toBe($fixture['chata'])
        ->and((array) DB::table('inventory_movements')->first(['from_label', 'to_label', 'source']))
        ->toBe(['from_label' => 'Sklep', 'to_label' => 'Chata', 'source' => 'scan']);
});

it('limits a location stocktaking to the location and its sublocations', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking($fixture['chata']);

    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'SKLEP'])->assertStatus(422);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'PUDAA'])->assertJson(['type' => 'location']);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LANOO', 'location_id' => $fixture['puda']])
        ->assertJson(['result' => 'ok', 'summary' => ['found' => 1, 'expected' => 2]]);
});

it('marks items that were not scanned as missing when closing', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LOPAT', 'location_id' => $fixture['chata']]);

    $this->get(route('stocktaking.results', ['id' => $id]))->assertOk()->assertSee('Zatím nenaskenováno (2)');
    $this->post(route('stocktaking.close', ['id' => $id]))
        ->assertRedirect(route('stocktaking.results', ['id' => $id]))
        ->assertSessionHas('flash.message', 'Inventarizace byla uzavřena. Nenalezených položek: 2.');

    expect(DB::table('stocktaking_scans')->where('result', 'missing')->pluck('inventory_item_id')->map(fn ($v) => (int) $v)->sort()->values()->all())
        ->toBe([$fixture['lano'], $fixture['plachta']]);
    $this->get(route('stocktaking.show', ['id' => $id]))->assertRedirect(route('stocktaking.results', ['id' => $id]));
    $this->get(route('stocktaking.results', ['id' => $id]))->assertOk()->assertSee('Nenalezeno (2)')->assertSee('Na místě (1)');
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LANOO', 'location_id' => $fixture['chata']])->assertStatus(422);
});

it('renders the scanning screen with known location codes', function (): void {
    stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();

    $this->get(route('stocktaking.show', ['id' => $id]))->assertOk()
        ->assertSee('Zapnout kameru')
        ->assertSee('"CHATA":{"id"', false);
    $this->get(route('stocktaking.index'))->assertOk()->assertSee('probíhá');
});

it('confirms an item without a label by its id', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();

    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['item_id' => $fixture['lopata']])
        ->assertOk()->assertJson(['type' => 'need_location']);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['item_id' => $fixture['lano'], 'location_id' => $fixture['chata'], 'scan_id' => 'm-1'])
        ->assertOk()->assertJson(['result' => 'elsewhere', 'manual' => true, 'name' => 'Lano']);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['item_id' => 999999, 'location_id' => $fixture['chata']])->assertStatus(422);

    expect(DB::table('stocktaking_scans')->value('method'))->toBe('manual')
        ->and(DB::table('inventory_items')->where('id', $fixture['lano'])->value('last_seen_location_id'))->toBe($fixture['chata']);
});

it('confirms a not scanned item and moves a misplaced one from the results page', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();

    $this->get(route('stocktaking.results', ['id' => $id]))->assertOk()->assertSee('Potvrdit nalezení');
    $this->post(route('stocktaking.confirm', ['id' => $id]), ['item_id' => $fixture['lopata'], 'location_id' => $fixture['chata']])
        ->assertRedirect(route('stocktaking.results', ['id' => $id]))
        ->assertSessionHas('flash.message', 'Lopata: Na místě. Na místě.');
    $this->post(route('stocktaking.confirm', ['id' => $id]), ['item_id' => $fixture['plachta'], 'location_id' => $fixture['chata']]);

    $scanId = DB::table('stocktaking_scans')->where('inventory_item_id', $fixture['plachta'])->value('id');
    $this->get(route('stocktaking.results', ['id' => $id]))->assertSee('ručně (bez štítku)')->assertSee('Přesunout sem');
    $this->post(route('stocktaking.move', ['id' => $id, 'scan' => $scanId]))
        ->assertRedirect(route('stocktaking.results', ['id' => $id]))
        ->assertSessionHas('flash.type', 'success');

    expect((int) DB::table('inventory_items')->where('id', $fixture['plachta'])->value('warehouse_id'))->toBe($fixture['chata']);
    $this->post(route('stocktaking.close', ['id' => $id]))->assertSessionHas('flash.message', 'Inventarizace byla uzavřena. Nenalezených položek: 1.');
});

it('offers items for manual confirmation on the scanning screen', function (): void {
    stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();

    $this->get(route('stocktaking.show', ['id' => $id]))->assertOk()
        ->assertSee('Věc bez štítku')
        ->assertSee('"name":"Lopata"', false)
        ->assertDontSee('"name":"Sekera"', false);
});

it('exports labels for items confirmed without a label', function (): void {
    $fixture = stocktakingFixture();
    stocktakingUser();
    $id = startStocktaking();
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['code' => 'LOPAT', 'location_id' => $fixture['chata']]);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['item_id' => $fixture['plachta'], 'location_id' => $fixture['chata']]);
    $this->postJson(route('stocktaking.scan', ['id' => $id]), ['item_id' => $fixture['sekera'], 'location_id' => $fixture['chata']]);

    $this->get(route('stocktaking.results', ['id' => $id]))->assertOk()->assertSee('Ručně potvrzených věcí (bez štítku nebo s nečitelným štítkem): <strong>1</strong>', false);

    $csv = $this->get(route('stocktaking.labels', ['id' => $id]))->assertOk()->assertDownload('stitky-inventarizace-'.$id.'.csv')->streamedContent();
    expect($csv)->toStartWith("\u{FEFF}kod;qr;inventarni_cislo;nazev;misto")
        ->toContain('PLACH;'.route('inventory.code', ['code' => 'PLACH']).';25-003;Plachta;Sklep')
        ->not->toContain('LOPAT')
        ->not->toContain('SEKER');
});
