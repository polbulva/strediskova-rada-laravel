<?php

namespace App\Http\Controllers;

use App\Support\Inventory;
use App\Support\InventoryLabels;
use App\Support\InventoryLocations;
use App\Support\Lookups;
use App\Support\Stocktaking;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StocktakingController extends Controller
{
    public function index(): View
    {
        return view('stocktaking.index', [
            'stocktakings' => Stocktaking::all(),
            'locations' => InventoryLocations::all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $locationId = Lookups::idOrNull('warehouse', $request->input('location_id', ''));
        $id = Stocktaking::create((string) $request->input('name', ''), $locationId);

        return redirect()->route('stocktaking.show', ['id' => $id]);
    }

    /** Obrazovka skenování (otevřená inventarizace), nebo výsledky (uzavřená). */
    public function show(int $id): View|RedirectResponse
    {
        $stocktaking = $this->findOrFail($id);
        if ($stocktaking['closed_at'] !== null) {
            return redirect()->route('stocktaking.results', ['id' => $id]);
        }
        $scope = Stocktaking::scopeLocationIds($stocktaking);
        $locations = InventoryLocations::all();

        return view('stocktaking.show', [
            'stocktaking' => $stocktaking,
            'locations' => $scope === null ? $locations : array_intersect_key($locations, array_flip($scope)),
            'scans' => Stocktaking::scans($id),
            'summary' => Stocktaking::summary($stocktaking),
            'items' => array_map(static fn (array $item): array => [
                'id' => (int) $item['id'],
                'number' => (string) $item['inventory_number'],
                'name' => (string) $item['name'],
                'code' => (string) $item['label_code'],
                'path' => (string) $item['location_path'],
            ], Inventory::items()),
        ]);
    }

    public function scan(Request $request, int $id): JsonResponse
    {
        $stocktaking = $this->findOrFail($id);
        $locationId = ctype_digit((string) $request->input('location_id')) ? (int) $request->input('location_id') : null;
        $scanUuid = (string) $request->input('scan_id', '');
        try {
            $response = ctype_digit((string) $request->input('item_id'))
                ? Stocktaking::confirm($stocktaking, (int) $request->input('item_id'), $locationId, $scanUuid)
                : Stocktaking::scan($stocktaking, (string) $request->input('code', ''), $locationId, $scanUuid);
        } catch (RuntimeException $exception) {
            return response()->json(['type' => 'error', 'message' => $exception->getMessage()], 422);
        }

        return response()->json($response + ['summary' => Stocktaking::summary($stocktaking)]);
    }

    /** Přesun věci nalezené jinde; obrazovka skenování volá JSON, výsledky posílají formulář. */
    public function move(Request $request, int $id, int $scan): JsonResponse|RedirectResponse
    {
        $stocktaking = $this->findOrFail($id);
        try {
            $response = Stocktaking::moveHere($stocktaking, $scan);
        } catch (RuntimeException $exception) {
            return $request->expectsJson()
                ? response()->json(['type' => 'error', 'message' => $exception->getMessage()], 422)
                : redirect()->route('stocktaking.results', ['id' => $id])->withFlash($exception->getMessage(), 'error');
        }

        return $request->expectsJson()
            ? response()->json($response + ['summary' => Stocktaking::summary($stocktaking)])
            : redirect()->route('stocktaking.results', ['id' => $id])->withFlash($response['name'].': '.$response['message']);
    }

    /** Potvrzení nalezení z výsledků (věc bez štítku, o které víme, kde je). */
    public function confirm(Request $request, int $id): RedirectResponse
    {
        $stocktaking = $this->findOrFail($id);
        $locationId = Lookups::idOrNull('warehouse', $request->input('location_id', ''));
        try {
            $response = Stocktaking::confirm($stocktaking, (int) $request->input('item_id', 0), $locationId);
        } catch (RuntimeException $exception) {
            $response = ['type' => 'error', 'message' => $exception->getMessage()];
        }
        $redirect = redirect()->route('stocktaking.results', ['id' => $id]);

        return $response['type'] === 'scan'
            ? $redirect->withFlash($response['name'].': '.$response['result_label'].'. '.$response['message'])
            : $redirect->withFlash($response['message'], 'error');
    }

    /** CSV štítků pro věci potvrzené ručně (bez štítku nebo s nečitelným štítkem). */
    public function labels(int $id): StreamedResponse
    {
        $this->findOrFail($id);

        return InventoryLabels::download(
            InventoryLabels::itemRows(Stocktaking::manuallyConfirmedItems($id)),
            'stitky-inventarizace-'.$id.'.csv'
        );
    }

    public function close(int $id): RedirectResponse
    {
        $stocktaking = $this->findOrFail($id);
        try {
            $missing = Stocktaking::close($stocktaking);
        } catch (RuntimeException $exception) {
            return redirect()->route('stocktaking.results', ['id' => $id])->withFlash($exception->getMessage(), 'error');
        }

        return redirect()->route('stocktaking.results', ['id' => $id])
            ->withFlash('Inventarizace byla uzavřena. Nenalezených položek: '.$missing.'.', $missing ? 'error' : 'success');
    }

    public function results(int $id): View
    {
        $stocktaking = $this->findOrFail($id);
        $scans = Stocktaking::scans($id);
        $groups = array_fill_keys(array_keys(Stocktaking::RESULTS), []);
        foreach ($scans as $scan) {
            $groups[$scan['result']][] = $scan;
        }

        return view('stocktaking.results', [
            'stocktaking' => $stocktaking,
            'locationPath' => InventoryLocations::path($stocktaking['location_id']),
            'groups' => $groups,
            'notScanned' => $stocktaking['closed_at'] === null ? Stocktaking::notScannedItems($stocktaking) : [],
            'summary' => Stocktaking::summary($stocktaking),
            'locations' => InventoryLocations::all(),
            'manualCount' => count(Stocktaking::manuallyConfirmedItems($id)),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function findOrFail(int $id): array
    {
        $stocktaking = Stocktaking::find($id);
        abort_if($stocktaking === null, 404);

        return $stocktaking;
    }
}
