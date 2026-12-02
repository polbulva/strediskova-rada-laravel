@extends('layouts.app')

@section('title', 'Inventář')

@php
    use App\Support\Format;
    use App\Support\Inventory;

    $isEditing = $form['id'] !== '';
@endphp

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Inventář střediska</h1>
        <p>Drobný hmotný majetek střediska. Inventární číslo má tvar RR-NNN (rok a pořadí, např. 25-001); sklady, kategorie a způsoby pořízení se spravují v Administraci → Číselníky.</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @if ($databaseError)
        <p class="message error">{{ $databaseError }}</p>
    @else
        <section class="card">
            <form method="get" action="{{ route('inventory.index') }}" class="toolbar-inline">
                <label>Hledat
                    <input type="search" name="q" value="{{ $search }}" placeholder="název, doklad, sklad, kategorie, číslo">
                </label>
                <label class="check"><input type="checkbox" name="disposed" value="1" @checked($showDisposed)> Zobrazit i vyřazené</label>
                <button class="button secondary" type="submit">Zobrazit</button>
                @if ($canEdit)
                    <button class="button" type="button" data-inventory-add>{!! icon('add') !!} Přidat položku</button>
                @endif
            </form>
            <p class="actions">
                <a class="button secondary small" href="{{ route('inventory.labels', array_filter(['q' => $search, 'disposed' => $showDisposed ? 1 : null])) }}" title="CSV pro P-touch Editor s položkami podle hledání">{!! icon('download') !!} Štítky položek (CSV)</a>
                <a class="button secondary small" href="{{ route('inventory.labels', ['what' => 'locations']) }}" title="CSV pro P-touch Editor se všemi místy">{!! icon('download') !!} Štítky míst (CSV)</a>
            </p>

            @if (! $items)
                <p class="muted">Žádné položky k zobrazení.</p>
            @else
                <div class="table-wrap">
                    <table class="doc-table">
                        <thead>
                            <tr>
                                <th>Inv. č.</th><th>Kód</th><th>Foto</th><th>Název</th><th>Kategorie</th><th>Sklad</th><th>Způsob pořízení</th><th>Pořízeno</th><th>Zaúčtováno</th><th>Doklad</th><th>Pořizovací cena</th><th>Aktuální cena</th>
                                @if ($showDisposed)<th>Vyřazení</th>@endif
                                @if ($canEdit)<th></th>@endif
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                @php($photoUrl = Inventory::photoUrl($item['photo']))
                                <tr>
                                    <td>{{ $item['inventory_number'] }}</td>
                                    <td><code>{{ $item['label_code'] }}</code></td>
                                    <td>@if ($photoUrl)<a href="{{ $photoUrl }}" target="_blank" rel="noopener"><img class="inventory-thumb" src="{{ $photoUrl }}" alt="" loading="lazy"></a>@endif</td>
                                    <td><a href="{{ route('inventory.show', ['id' => $item['id']]) }}">{{ $item['name'] }}</a>@if ((string) $item['note'] !== '')<div class="muted">{{ $item['note'] }}</div>@endif</td>
                                    <td>{{ $item['category_label'] }}</td>
                                    <td>{{ $item['location_path'] }}</td>
                                    <td>{{ $item['acquisition_label'] }}</td>
                                    <td>{{ Format::date($item['acquired_on']) }}</td>
                                    <td>{{ Format::date($item['booked_on']) }}</td>
                                    <td>{{ $item['document'] }}</td>
                                    <td>{{ Inventory::formatPrice($item['price']) }}</td>
                                    <td>{{ Inventory::formatPrice($item['current_price']) }}</td>
                                    @if ($showDisposed)
                                        <td>{{ trim(Format::date($item['disposed_on']).' '.$item['disposal_note']) }}</td>
                                    @endif
                                    @if ($canEdit)
                                        <td class="inventory-actions">
                                            @if (Inventory::isDisposed($item))
                                                <form method="post" action="{{ route('inventory.restore', ['id' => $item['id']]) }}" onsubmit="return confirm('Vrátit položku zpět do inventáře?');">
                                                    @csrf
                                                    <button class="button secondary small" type="submit">Vrátit</button>
                                                </form>
                                            @else
                                                <a class="button secondary small" href="{{ route('inventory.index', ['edit' => $item['id']]) }}">Upravit</a>
                                                <button class="button danger small" type="button" data-dispose="{{ route('inventory.dispose', ['id' => $item['id']]) }}" data-dispose-name="{{ $item['inventory_number'].' '.$item['name'] }}">Vyřadit</button>
                                            @endif
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="muted">Položek: {{ count($items) }} · pořizovací cena celkem: {{ Inventory::formatPrice($totalPrice) }} · aktuální cena celkem: {{ Inventory::formatPrice($totalCurrentPrice) }}</p>
            @endif
        </section>

        @if ($canEdit)
            <dialog id="inventory-dialog" data-editing="{{ $isEditing ? '1' : '' }}" data-open="{{ $openDialog ? '1' : '' }}">
                <form method="post" enctype="multipart/form-data" action="{{ $isEditing ? route('inventory.update', ['id' => $form['id']]) : route('inventory.store') }}">
                    @csrf
                    <h3>{{ $isEditing ? 'Upravit položku inventáře' : 'Přidat položku do inventáře' }}</h3>
                    @foreach ($formErrors as $error)
                        <p class="message error">{{ $error }}</p>
                    @endforeach
                    <div class="form-grid">
                        <label>Název <span class="required">*</span>
                            <input type="text" name="name" required maxlength="255" value="{{ $form['name'] }}">
                        </label>
                        @include('inventory.select', ['label' => 'Sklad', 'name' => 'warehouse_id', 'rows' => $warehouses])
                        @include('inventory.select', ['label' => 'Kategorie', 'name' => 'category_id', 'rows' => $categories])
                        <label>Inv. číslo
                            <input type="text" name="inventory_number" maxlength="20" pattern="\d{2}-\d{3,6}" placeholder="{{ $suggestedNumber }}" value="{{ $form['inventory_number'] }}" title="Tvar RR-NNN; prázdné = další volné číslo v roce pořízení">
                        </label>
                        <label>Vlastní čárový kód
                            <input type="text" name="barcode" maxlength="100" value="{{ $form['barcode'] }}" title="Nepovinné: kód, který už na věci je (starý štítek, výrobní číslo)">
                        </label>
                        @if ($form['label_code'] !== '')
                            <p class="muted">Kód štítku: <code>{{ $form['label_code'] }}</code></p>
                        @endif
                        <label>Ilustrační foto
                            @if ($editPhotoUrl = Inventory::photoUrl($editPhoto))<img class="inventory-thumb" src="{{ $editPhotoUrl }}" alt="">@endif
                            <input type="file" name="photo" accept="image/png,image/jpeg,image/gif,image/webp">
                        </label>
                    </div>
                    <h4>Informace o pořízení</h4>
                    <div class="form-grid">
                        @include('inventory.select', ['label' => 'Způsob pořízení', 'name' => 'acquisition_method_id', 'rows' => $methods])
                        <label>Datum pořízení
                            <input type="date" name="acquired_on" value="{{ $form['acquired_on'] }}">
                        </label>
                        <label>Datum zaúčtování
                            <input type="date" name="booked_on" value="{{ $form['booked_on'] }}">
                        </label>
                        <label>Číslo dokladu v účetnictví
                            <input type="text" name="document" maxlength="100" value="{{ $form['document'] }}">
                        </label>
                        <label>Pořizovací cena (Kč)
                            <input type="text" name="price" inputmode="decimal" maxlength="20" value="{{ $form['price'] }}">
                        </label>
                        <label>Aktuální cena (Kč)
                            <input type="text" name="current_price" inputmode="decimal" maxlength="20" value="{{ $form['current_price'] }}">
                        </label>
                    </div>
                    <label>Poznámka
                        <textarea name="note" rows="3">{{ $form['note'] }}</textarea>
                    </label>
                    <div class="dialog-actions">
                        <button class="button" type="submit" name="after" value="save">Uložit</button>
                        @unless ($isEditing)
                            <button class="button secondary" type="submit" name="after" value="next">Uložit a vložit další</button>
                            <button class="button secondary" type="submit" name="after" value="copy">Uložit a vytvořit kopii</button>
                        @endunless
                        <button class="button secondary" type="button" data-inventory-cancel>Storno</button>
                    </div>
                </form>
            </dialog>

            <dialog id="inventory-dispose-dialog">
                <form method="post" action="">
                    @csrf
                    <h3>Vyřadit položku z inventáře</h3>
                    <p class="muted" data-dispose-title></p>
                    <label>Datum vyřazení <span class="required">*</span>
                        <input type="date" name="disposed_on" required value="{{ date('Y-m-d') }}">
                    </label>
                    <label>Důvod vyřazení <span class="required">*</span>
                        <textarea name="disposal_note" rows="3" required maxlength="255" placeholder="např. zničeno, ztraceno, prodáno, darováno"></textarea>
                    </label>
                    <div class="dialog-actions">
                        <button class="button danger" type="submit">Vyřadit</button>
                        <button class="button secondary" type="button" data-dispose-cancel>Storno</button>
                    </div>
                </form>
            </dialog>
        @endif
    @endif
</main>
@endsection

@push('scripts')
<script>
(function () {
    var dialog = document.getElementById('inventory-dialog');
    var dispose = document.getElementById('inventory-dispose-dialog');
    if (!dialog || !dispose) { return; }
    var show = function (element) { if (element.showModal) { element.showModal(); } else { element.setAttribute('open', ''); } };
    var editing = dialog.dataset.editing === '1';
    var listUrl = @json(route('inventory.index'));

    document.querySelector('[data-inventory-add]').addEventListener('click', function () {
        if (editing) { window.location = listUrl + '?add=1'; } else { show(dialog); }
    });
    dialog.querySelector('[data-inventory-cancel]').addEventListener('click', function () {
        if (editing) { window.location = listUrl; } else { dialog.close(); }
    });
    if (dialog.dataset.open === '1') { show(dialog); }

    document.querySelectorAll('[data-dispose]').forEach(function (button) {
        button.addEventListener('click', function () {
            dispose.querySelector('form').action = button.dataset.dispose;
            dispose.querySelector('[data-dispose-title]').textContent = button.dataset.disposeName;
            show(dispose);
        });
    });
    dispose.querySelector('[data-dispose-cancel]').addEventListener('click', function () { dispose.close(); });
})();
</script>
@endpush
