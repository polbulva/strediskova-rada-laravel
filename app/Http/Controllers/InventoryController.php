<?php

namespace App\Http\Controllers;

use App\Support\Access;
use App\Support\Inventory;
use App\Support\InventoryLabels;
use App\Support\InventoryLocations;
use App\Support\Lookups;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InventoryController extends Controller
{
    private const DATABASE_ERROR = 'Zkontrolujte, že je databáze připravena podle database/migrations.';

    public function index(Request $request): View
    {
        $canEdit = Access::canCurrent('inventory_edit');
        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);
        $showDisposed = $request->has('disposed');
        $form = array_fill_keys(Inventory::FIELDS, '') + ['id' => '', 'label_code' => ''];
        $openDialog = false;
        $editPhoto = '';
        $errors = (array) session('inventoryErrors', []);

        $data = ['items' => [], 'warehouses' => [], 'categories' => [], 'methods' => [], 'suggestedNumber' => '', 'databaseError' => ''];
        try {
            if ($canEdit) {
                $isEdit = ctype_digit((string) $request->query('edit'));
                $sourceId = (string) ($isEdit ? $request->query('edit') : $request->query('copy'));
                $source = ctype_digit($sourceId) ? Inventory::find((int) $sourceId) : null;
                if ($source) {
                    foreach (Inventory::FIELDS as $key) {
                        $form[$key] = in_array($key, ['inventory_number', 'barcode'], true) ? '' : (string) ($source[$key] ?? '');
                    }
                    if ($isEdit) {
                        $form['id'] = (string) $source['id'];
                        $form['inventory_number'] = (string) $source['inventory_number'];
                        $form['barcode'] = (string) $source['barcode'];
                        $form['label_code'] = (string) $source['label_code'];
                        $editPhoto = (string) $source['photo'];
                    }
                    $openDialog = true;
                } elseif ($request->has('add')) {
                    $openDialog = true;
                }
                if ($errors) {
                    foreach (Inventory::FIELDS as $key) {
                        $form[$key] = (string) $request->old($key, '');
                    }
                    $openDialog = true;
                }
            }

            $data = [
                'items' => Inventory::items($search, $showDisposed),
                'warehouses' => array_map(static fn (array $location): array => ['id' => $location['id'], 'label' => $location['path']], array_values(InventoryLocations::all())),
                'categories' => Lookups::load('inventory_category'),
                'methods' => Lookups::load('acquisition_method'),
                'suggestedNumber' => Inventory::nextNumber(),
                'databaseError' => '',
            ];
        } catch (Throwable) {
            $data['databaseError'] = 'Inventář nelze načíst. '.self::DATABASE_ERROR;
        }

        return view('inventory.index', $data + [
            'canEdit' => $canEdit,
            'search' => $search,
            'showDisposed' => $showDisposed,
            'form' => $form,
            'openDialog' => $openDialog,
            'editPhoto' => $editPhoto,
            'formErrors' => $errors,
            'totalPrice' => array_sum(array_map(static fn (array $item): float => (float) $item['price'], $data['items'])),
            'totalCurrentPrice' => array_sum(array_map(static fn (array $item): float => (float) $item['current_price'], $data['items'])),
        ]);
    }

    /** Adresa z QR kódu na štítku: otevře položku nebo místo. */
    public function code(string $code): RedirectResponse
    {
        $found = InventoryLabels::resolve($code);
        if ($found === null) {
            return redirect()->route('inventory.index')
                ->withFlash('Kód '.$code.' nepatří žádné položce ani místu.', 'error');
        }

        return redirect()->route($found['type'] === 'item' ? 'inventory.show' : 'inventory.location', ['id' => $found['id']]);
    }

    public function show(int $id): View
    {
        $item = Inventory::find($id);
        abort_if($item === null, 404);
        $lookupLabel = static fn (?int $lookupId): string => $lookupId ? (string) DB::table('lookups')->where('id', $lookupId)->value('label') : '';

        return view('inventory.show', [
            'item' => $item,
            'locationPath' => InventoryLocations::path($item['warehouse_id']),
            'lastSeenPath' => InventoryLocations::path($item['last_seen_location_id']),
            'category' => $lookupLabel($item['category_id']),
            'acquisition' => $lookupLabel($item['acquisition_method_id']),
            'movements' => Inventory::movements($id),
            'canEdit' => Access::canCurrent('inventory_edit'),
        ]);
    }

    public function location(int $id): View
    {
        $locations = InventoryLocations::all();
        abort_unless(isset($locations[$id]), 404);
        $childIds = InventoryLocations::withChildren($id);

        return view('inventory.location', [
            'location' => $locations[$id],
            'children' => array_filter($locations, static fn (array $location): bool => $location['parent_id'] === $id),
            'items' => Inventory::items('', false, $childIds),
        ]);
    }

    /** Štítky pro P-touch Editor: CSV s kódem, adresou pro QR kód a popisky (položky podle hledání, nebo místa). */
    public function labels(Request $request): StreamedResponse
    {
        if ($request->query('what') === 'locations') {
            $rows = [];
            foreach (InventoryLocations::all() as $location) {
                $rows[] = [$location['code'], route('inventory.code', ['code' => $location['code']]), '', $location['path'], ''];
            }

            return InventoryLabels::download($rows, 'stitky-mista.csv');
        }

        $search = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        return InventoryLabels::download(InventoryLabels::itemRows(Inventory::items($search, $request->has('disposed'))), 'stitky-inventar.csv');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->save($request, null);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        return $this->save($request, $id);
    }

    public function dispose(Request $request, int $id): RedirectResponse
    {
        try {
            $error = Inventory::dispose($id, trim((string) $request->input('disposed_on', '')), (string) $request->input('disposal_note', ''));
        } catch (Throwable) {
            $error = 'Změnu se nepodařilo uložit. '.self::DATABASE_ERROR;
        }
        if ($error !== null) {
            return redirect()->route('inventory.index')->withFlash($error, 'error');
        }

        return redirect()->route('inventory.index')->withFlash('Položka byla vyřazena z inventáře.');
    }

    public function restore(int $id): RedirectResponse
    {
        Inventory::restore($id);

        return redirect()->route('inventory.index', ['disposed' => 1])
            ->withFlash('Položka byla vrácena do inventáře.');
    }

    private function save(Request $request, ?int $editId): RedirectResponse
    {
        [$item, $errors] = Inventory::parseForm($request->all());
        $photo = '';
        if (! $errors) {
            [$photo, $photoError] = Inventory::savePhoto($request->file('photo'));
            if ($photoError !== null) {
                $errors[] = $photoError;
            }
        }

        if (! $errors) {
            $item['photo'] = $photo;
            try {
                if ($editId !== null) {
                    Inventory::removePhoto(Inventory::update($editId, $item));

                    return redirect()->route('inventory.index')->withFlash('Položka byla upravena.');
                }

                $created = Inventory::create($item);
                $after = (string) $request->input('after', '');
                $target = match ($after) {
                    'copy' => ['copy' => $created['id']],
                    'next' => ['add' => 1],
                    default => [],
                };

                return redirect()->route('inventory.index', $target)
                    ->withFlash('Položka byla přidána do inventáře pod číslem '.$created['inventory_number'].'.');
            } catch (RuntimeException $exception) {
                $errors[] = $exception->getMessage();
            } catch (Throwable) {
                $errors[] = 'Položku se nepodařilo uložit. '.self::DATABASE_ERROR;
            }
            Inventory::removePhoto($photo);
        }

        return redirect()->route('inventory.index', $editId !== null ? ['edit' => $editId] : ['add' => 1])
            ->withInput($request->except('photo'))
            ->with('inventoryErrors', $errors);
    }
}
