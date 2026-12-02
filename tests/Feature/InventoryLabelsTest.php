<?php

use App\Http\Controllers\LoginController;
use App\Support\Access;
use App\Support\AppSettings;
use App\Support\InventoryLabels;
use Illuminate\Support\Facades\DB;

function labelsAdmin(): void
{
    test()->withSession(['user' => Access::demoUser(Access::DEMO_ADMIN_ROLE, [])]);
}

function location(string $label, ?int $parentId = null): int
{
    return DB::table('lookups')->insertGetId(['type' => 'warehouse', 'label' => $label, 'position' => 1, 'parent_id' => $parentId, 'code' => InventoryLabels::newCode()]);
}

it('gives every new item a stable label code that opens its detail', function (): void {
    labelsAdmin();
    $this->post(route('inventory.store'), ['name' => 'Stan', 'barcode' => 'EAN-123'])->assertSessionHas('flash.type', 'success');
    $item = DB::table('inventory_items')->first();

    expect($item->label_code)->toMatch('/^['.InventoryLabels::ALPHABET.']{5}$/');

    $this->post(route('inventory.update', ['id' => $item->id]), ['name' => 'Stan velký', 'barcode' => 'EAN-123', 'inventory_number' => '26-099']);
    expect(DB::table('inventory_items')->value('label_code'))->toBe($item->label_code);

    $this->get('/k/'.strtolower($item->label_code))->assertRedirect(route('inventory.show', ['id' => $item->id]));
    $this->get('/k/EAN-123')->assertRedirect(route('inventory.show', ['id' => $item->id]));
    $this->get('/k/NEZNAM')->assertRedirect(route('inventory.index'))->assertSessionHas('flash.type', 'error');
    $this->get(route('inventory.show', ['id' => $item->id]))->assertOk()->assertSee('Stan velký')->assertSee($item->label_code);
});

it('rejects a barcode that already belongs to another item or location', function (): void {
    labelsAdmin();
    $shelf = location('Regál');
    $this->post(route('inventory.store'), ['name' => 'Kotlík', 'barcode' => 'X1']);

    $this->post(route('inventory.store'), ['name' => 'Kotlík 2', 'barcode' => 'X1'])
        ->assertSessionHas('inventoryErrors', ['Čárový kód X1 už patří jiné položce nebo místu.']);
    $code = DB::table('lookups')->where('id', $shelf)->value('code');
    $this->post(route('inventory.store'), ['name' => 'Kotlík 3', 'barcode' => $code])
        ->assertSessionHas('inventoryErrors', ['Čárový kód '.$code.' už patří jiné položce nebo místu.']);
});

it('records moves between locations in the item history', function (): void {
    labelsAdmin();
    $chata = location('Chata');
    $puda = location('Půda', $chata);
    $sklep = location('Sklep');

    $this->post(route('inventory.store'), ['name' => 'Plachta', 'warehouse_id' => $puda]);
    $id = DB::table('inventory_items')->value('id');
    $this->post(route('inventory.update', ['id' => $id]), ['name' => 'Plachta', 'warehouse_id' => $puda]);
    $this->post(route('inventory.update', ['id' => $id]), ['name' => 'Plachta', 'warehouse_id' => $sklep]);

    expect(DB::table('inventory_movements')->orderBy('id')->get(['from_label', 'to_label', 'source'])->map(fn ($row) => (array) $row)->all())
        ->toBe([
            ['from_label' => '', 'to_label' => 'Chata › Půda', 'source' => 'create'],
            ['from_label' => 'Chata › Půda', 'to_label' => 'Sklep', 'source' => 'manual'],
        ]);
    $this->get(route('inventory.show', ['id' => $id]))->assertSee('Chata › Půda')->assertSee('Úprava');
});

it('shows items of a location including its sublocations', function (): void {
    labelsAdmin();
    $chata = location('Chata');
    $puda = location('Půda', $chata);
    DB::table('inventory_items')->insert([
        ['inventory_number' => '25-001', 'name' => 'Lopata', 'warehouse_id' => $chata, 'label_code' => 'AAAAA'],
        ['inventory_number' => '25-002', 'name' => 'Lano', 'warehouse_id' => $puda, 'label_code' => 'BBBBB'],
        ['inventory_number' => '25-003', 'name' => 'Ešus', 'warehouse_id' => null, 'label_code' => 'CCCCC'],
    ]);
    $chataCode = DB::table('lookups')->where('id', $chata)->value('code');

    $this->get('/k/'.$chataCode)->assertRedirect(route('inventory.location', ['id' => $chata]));
    $this->get(route('inventory.location', ['id' => $chata]))->assertOk()
        ->assertSee('Lopata')->assertSee('Lano')->assertDontSee('Ešus')->assertSee('Chata › Půda');
    $this->get(route('inventory.location', ['id' => $puda]))->assertOk()->assertSee('Lano')->assertDontSee('Lopata');
});

it('assigns codes and parents to locations saved in the administration', function (): void {
    labelsAdmin();
    $chata = location('Chata');

    $this->post(route('admin.lookups.save'), [
        'lookups' => ['warehouse' => [$chata => ['label' => 'Chata', 'parent' => $chata]]],
        'new' => ['warehouse' => ['Půda']],
        'newparent' => ['warehouse' => [$chata]],
    ])->assertSessionHas('flash.type', 'success');

    $puda = DB::table('lookups')->where('label', 'Půda')->first();
    expect($puda->code)->not->toBeNull()
        ->and((int) $puda->parent_id)->toBe($chata)
        ->and(DB::table('lookups')->where('id', $chata)->value('parent_id'))->toBeNull();
});

it('exports labels as csv for the P-touch Editor', function (): void {
    labelsAdmin();
    location('Chata');
    DB::table('inventory_items')->insert(['inventory_number' => '25-001', 'name' => 'Lopata', 'label_code' => 'AB2CD']);

    $items = $this->get(route('inventory.labels'))->assertOk()->streamedContent();
    expect($items)->toStartWith("\u{FEFF}kod;qr;inventarni_cislo;nazev;misto")
        ->toContain('AB2CD;'.route('inventory.code', ['code' => 'AB2CD']).';25-001;Lopata;');

    $locations = $this->get(route('inventory.labels', ['what' => 'locations']))->assertOk()->streamedContent();
    expect($locations)->toContain(';Chata;');
});

it('returns to the scanned label after logging in', function (): void {
    config(['strediskova.demo_login' => true]);
    AppSettings::flush();
    DB::table('inventory_items')->insert(['inventory_number' => '25-001', 'name' => 'Lopata', 'label_code' => 'AB2CD']);

    $this->get('/k/AB2CD')->assertRedirect(route('home', ['next' => '/k/AB2CD']));
    $this->get(route('home', ['next' => '/k/AB2CD']))->assertOk()->assertSee('name="next" value="/k/AB2CD"', false);
    $this->post(route('login.demo'), ['role' => Access::DEMO_ADMIN_ROLE, 'next' => '/k/AB2CD'])->assertRedirect('/k/AB2CD');
});

it('accepts only local return paths', function (mixed $path, ?string $expected): void {
    expect(LoginController::safeReturnPath($path))->toBe($expected);
})->with([
    ['/k/AB2CD', '/k/AB2CD'],
    ['//evil.example', null],
    ['https://evil.example', null],
    ['/\\evil.example', null],
    [null, null],
]);
