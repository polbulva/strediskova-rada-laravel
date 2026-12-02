<section class="card">
    <h2>{!! icon('groups') !!} Členové střediskové rady</h2>
    <p class="muted">Seznam se načítá ze skautISu: všichni, kdo ve vaší jednotce mají některou z vybraných rolí. Používá se v zápisu pro výběr účasti. Načítání probíhá pod vaším přihlášením, proto musíte být přihlášeni přes skautIS.</p>
    @include('admin.roles-sync', ['returnTab' => 'members'])
    <form method="post" action="{{ route('admin.members.sync') }}">
        @csrf
        <h3>Role, které se synchronizují</h3>
        <div class="role-grid">
            @foreach ($roleOptions as $roleId => $roleLabel)
                <label class="check role-option">
                    <input type="checkbox" name="council_roles[]" value="{{ $roleId }}" @checked(in_array((string) $roleId, $selectedRoles, true))>
                    <span>{{ $roleLabel }}<small>ID {{ $roleId }}</small></span>
                </label>
            @endforeach
        </div>
        <label>Další role (názvy ze skautISu, jeden na řádek)
            <textarea name="extra_council_roles" rows="2" placeholder="např. Středisko: aktivní činovník">{{ implode("\n", array_diff($selectedRoles, array_map('strval', array_keys($roleOptions)))) }}</textarea>
        </label>
        <div class="actions">
            <button class="button secondary" type="submit" formaction="{{ route('admin.council-roles.save') }}">{!! icon('save') !!} Uložit výběr rolí</button>
            <button class="button" type="submit">{!! icon('sync') !!} Načíst členy ze skautISu</button>
        </div>
    </form>
    @if ($councilMembers)
        <p class="muted">Poslední načtení: {{ \App\Support\Format::date($councilMembers[0]['synced_at']) }}</p>
        <ul>
            @foreach ($councilMembers as $member)<li>{{ $member['name'] }}</li>@endforeach
        </ul>
    @else
        <p class="muted">Zatím nejsou načtení žádní členové.</p>
    @endif
</section>

<section class="card">
    <h2>{!! icon('badge') !!} Obsazení funkcí v jednotce</h2>
    <p class="muted">Platné funkce ve vaší jednotce ze skautISu (vedoucí, zástupce, hospodář apod.). Načítají se jen po kliknutí na tlačítko.</p>
    <form method="post" action="{{ route('admin.functions.sync') }}">
        @csrf
        <button class="button" type="submit">{!! icon('sync') !!} Načíst funkce ze skautISu</button>
    </form>
    @if ($unitFunctions)
        <div class="table-wrap">
            <table class="doc-table">
                <thead><tr><th>Funkce</th><th>Osoba</th><th>Jednotka</th></tr></thead>
                <tbody>
                    @foreach ($unitFunctions as $function)
                        <tr><td>{{ $function['function_name'] }}</td><td>{{ $function['person_name'] }}</td><td>{{ $function['unit_name'] }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="muted">Zatím nejsou načtené žádné funkce.</p>
    @endif
</section>
