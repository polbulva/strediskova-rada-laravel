@php($parentLabels = ['unit' => 'Oddíl', 'clubroom' => 'Klubovna', 'warehouse' => 'Nadřazené místo'])
<form method="post" action="{{ route('admin.lookups.save') }}" class="admin-form">
    @csrf
    @foreach ($lookupTypes as $type => $typeLabel)
        @php($parentType = $parentTypes[$type] ?? null)
        <section class="card lookup-card">
            <h2>{{ $typeLabel }}</h2>
            <p class="muted">Pořadí určují šipky. Smazáním názvu nebo zaškrtnutím „Smazat“ se položka odebere (u schůzek, které ji používají, zůstane nevyplněná).</p>
            <div class="lookup-list" data-lookup="{{ $type }}">
                @foreach ($lookupData[$type] ?? [] as $row)
                    <div class="lookup-row">
                        <input type="text" maxlength="100" name="lookups[{{ $type }}][{{ (int) $row['id'] }}][label]" value="{{ $row['label'] }}">
                        @if ($parentType)
                            <select name="lookups[{{ $type }}][{{ (int) $row['id'] }}][parent]" title="{{ $parentLabels[$parentType] }}">
                                <option value="">– {{ mb_strtolower($parentLabels[$parentType]) }} –</option>
                                @foreach ($lookupData[$parentType] ?? [] as $parent)
                                    <option value="{{ (int) $parent['id'] }}" @selected((int) $row['parent_id'] === (int) $parent['id'])>{{ $parent['label'] }}</option>
                                @endforeach
                            </select>
                        @endif
                        <button type="button" data-lookup-move="-1" title="Nahoru">▲</button>
                        <button type="button" data-lookup-move="1" title="Dolů">▼</button>
                        <label class="check"><input type="checkbox" name="lookups[{{ $type }}][{{ (int) $row['id'] }}][delete]" value="1"> Smazat</label>
                    </div>
                @endforeach
            </div>
            <label>Přidat novou položku
                <input type="text" maxlength="100" name="new[{{ $type }}][]" placeholder="Nový název">
            </label>
            @if ($parentType)
                <label>{{ $parentLabels[$parentType] }} nové položky
                    <select name="newparent[{{ $type }}][]">
                        <option value="">–</option>
                        @foreach ($lookupData[$parentType] ?? [] as $parent)
                            <option value="{{ (int) $parent['id'] }}">{{ $parent['label'] }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
        </section>
    @endforeach
    <button class="button" type="submit">Uložit číselníky</button>
</form>
@push('scripts')
<script>
document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-lookup-move]');
    if (!button) { return; }
    var row = button.closest('.lookup-row');
    var direction = parseInt(button.dataset.lookupMove, 10);
    if (direction < 0 && row.previousElementSibling) {
        row.parentElement.insertBefore(row, row.previousElementSibling);
    } else if (direction > 0 && row.nextElementSibling) {
        row.parentElement.insertBefore(row.nextElementSibling, row);
    }
});
</script>
@endpush
