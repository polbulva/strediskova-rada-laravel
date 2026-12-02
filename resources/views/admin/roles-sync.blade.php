<form method="post" action="{{ route('admin.roles.sync') }}" class="roles-sync">
    @csrf
    <input type="hidden" name="return_tab" value="{{ $returnTab }}">
    <p class="muted">Načte katalog rolí ze skautISu (UserManagement/RoleAll) podle typu jednotky a přidá je do seznamu rolí.</p>
    <div class="policy">
        @foreach ($unitTypes as $unitType => $unitLabel)
            <label class="check"><input type="checkbox" name="unit_types[]" value="{{ $unitType }}" @checked($unitType === 'stredisko')> {{ $unitLabel }}</label>
        @endforeach
    </div>
    <button class="button secondary" type="submit">{!! icon('sync') !!} Načíst role ze skautISu</button>
</form>
