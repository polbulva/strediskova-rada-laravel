<?php

use App\Support\Access;
use App\Support\Inventory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

function inventoryUser(string $role): void
{
    test()->withSession(['user' => Access::demoUser($role, [])]);
}

function grantInventory(string $role, bool $edit = false): void
{
    DB::table('module_access')->insert(['module' => 'inventory', 'role_key' => $role]);
    if ($edit) {
        DB::table('module_access')->insert(['module' => 'inventory_edit', 'role_key' => $role]);
    }
    Access::flushCache();
}

/** Malý obrázek PNG (falešné obrázky Laravelu potřebují rozšíření GD). */
function inventoryPhoto(): UploadedFile
{
    return UploadedFile::fake()->createWithContent('stan.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='));
}

function lookupId(string $type, string $label): int
{
    return DB::table('lookups')->insertGetId(['type' => $type, 'label' => $label, 'position' => 1]);
}

afterEach(function (): void {
    foreach (DB::table('inventory_items')->pluck('photo') as $photo) {
        Inventory::removePhoto($photo);
    }
});

it('limits the inventory to permitted roles', function (): void {
    inventoryUser('nikdo');
    $this->get(route('inventory.index'))->assertForbidden();

    grantInventory('hospodar');
    inventoryUser('hospodar');
    $this->get(route('inventory.index'))->assertOk()->assertDontSee('Přidat položku');
    $this->post(route('inventory.store'), ['name' => 'Stan'])->assertForbidden();
});

it('adds an item with the next free number of its acquisition year', function (): void {
    grantInventory('hospodar', true);
    inventoryUser('hospodar');
    $warehouse = lookupId('warehouse', 'Chata');
    DB::table('inventory_items')->insert(['inventory_number' => '25-007', 'name' => 'Starý stan']);

    $this->post(route('inventory.store'), [
        'name' => 'Stan Jamboree',
        'warehouse_id' => $warehouse,
        'acquired_on' => '2025-05-01',
        'price' => '12 500,50',
        'photo' => inventoryPhoto(),
    ])->assertRedirect(route('inventory.index'))->assertSessionHas('flash.type', 'success');

    $item = DB::table('inventory_items')->where('name', 'Stan Jamboree')->first();
    expect($item->inventory_number)->toBe('25-008')
        ->and((float) $item->price)->toBe(12500.5)
        ->and((int) $item->warehouse_id)->toBe($warehouse)
        ->and(Inventory::photoUrl($item->photo))->not->toBe('')
        ->and(is_file(Inventory::photoDirectory().'/'.$item->photo))->toBeTrue();

    $this->get(route('inventory.index', ['q' => 'chata']))->assertOk()->assertSee('Stan Jamboree')->assertDontSee('Starý stan');
});

it('keeps the form open with errors for invalid input', function (): void {
    grantInventory('hospodar', true);
    inventoryUser('hospodar');
    DB::table('inventory_items')->insert(['inventory_number' => '25-001', 'name' => 'Kotlík']);

    $this->post(route('inventory.store'), ['name' => '', 'price' => 'abc'])
        ->assertRedirect(route('inventory.index', ['add' => 1]))
        ->assertSessionHas('inventoryErrors', ['Vyplňte název položky.', 'Pořizovací cena není platné číslo.']);

    $this->post(route('inventory.store'), ['name' => 'Kotlík 2', 'inventory_number' => '25-001'])
        ->assertSessionHas('inventoryErrors', ['Inventární číslo 25-001 už je použité.']);

    expect(DB::table('inventory_items')->count())->toBe(1);
});

it('redirects to a prefilled copy after saving with copy', function (): void {
    grantInventory('hospodar', true);
    inventoryUser('hospodar');

    $response = $this->post(route('inventory.store'), ['name' => 'Ešus', 'document' => 'FA-1', 'after' => 'copy']);
    $id = DB::table('inventory_items')->value('id');
    $response->assertRedirect(route('inventory.index', ['copy' => $id]));

    $this->get(route('inventory.index', ['copy' => $id]))->assertOk()->assertSee('value="FA-1"', false);
});

it('updates an item and keeps its number when left empty', function (): void {
    grantInventory('hospodar', true);
    inventoryUser('hospodar');
    $id = DB::table('inventory_items')->insertGetId(['inventory_number' => '24-003', 'name' => 'Lano']);

    $this->get(route('inventory.index', ['edit' => $id]))->assertOk()->assertSee('Upravit položku inventáře');
    $this->post(route('inventory.update', ['id' => $id]), ['name' => 'Lano 20 m', 'current_price' => '300'])
        ->assertSessionHas('flash.type', 'success');

    $item = DB::table('inventory_items')->find($id);
    expect($item->name)->toBe('Lano 20 m')
        ->and($item->inventory_number)->toBe('24-003')
        ->and((float) $item->current_price)->toBe(300.0);
});

it('disposes and restores an item', function (): void {
    grantInventory('hospodar', true);
    inventoryUser('hospodar');
    $id = DB::table('inventory_items')->insertGetId(['inventory_number' => '24-004', 'name' => 'Sekera']);

    $this->post(route('inventory.dispose', ['id' => $id]), ['disposed_on' => '2026-11-30', 'disposal_note' => ''])
        ->assertSessionHas('flash.type', 'error');
    $this->post(route('inventory.dispose', ['id' => $id]), ['disposed_on' => '2026-11-30', 'disposal_note' => 'Ztracena'])
        ->assertSessionHas('flash.type', 'success');

    $this->get(route('inventory.index'))->assertDontSee('Sekera');
    $this->get(route('inventory.index', ['disposed' => 1]))->assertSee('Sekera')->assertSee('Ztracena');

    $this->post(route('inventory.restore', ['id' => $id]))->assertSessionHas('flash.type', 'success');
    expect(DB::table('inventory_items')->where('id', $id)->value('disposed_on'))->toBeNull();
});

it('parses prices from the form', function (string $text, ?string $expected): void {
    expect(Inventory::parsePrice($text))->toBe($expected);
})->with([
    ['1 234,50', '1234.50'],
    ['0', '0.00'],
    ['', null],
    ['-5', null],
    ['abc', null],
]);
