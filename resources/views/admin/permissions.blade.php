<section class="card">
    <h2>Role ze skautISu</h2>
    @include('admin.roles-sync', ['returnTab' => 'permissions'])
</section>

<form method="post" action="{{ route('admin.permissions.save') }}" class="admin-form">
    @csrf
    @foreach ($modules as $key => $module)
        @php($setting = $settings[$key])
        <section class="card module-card" data-module="{{ $key }}">
            <h2><span aria-hidden="true">{!! icon($module['icon']) !!}</span> {{ $module['title'] }}</h2>
            <p class="muted">{{ $module['description'] }}</p>

            @if ($key === 'admin')
                <p class="muted">Do administrace mají vždy přístup správci uvedení v <code>admin_usernames</code> v <code>config/strediskova.php</code> a vybrané role níže.</p>
            @else
                <div class="policy">
                    <label class="check"><input type="radio" name="policy[{{ $key }}]" value="all" @checked($setting['policy'] === 'all')> Každý přihlášený</label>
                    <label class="check"><input type="radio" name="policy[{{ $key }}]" value="roles" @checked($setting['policy'] === 'roles')> Jen vybrané role</label>
                </div>
            @endif

            <div class="role-grid">
                @foreach ($known as $roleKey => $role)
                    <label class="check role-option">
                        <input type="checkbox" name="roles[{{ $key }}][]" value="{{ $roleKey }}" @checked(in_array((string) $roleKey, $setting['roles'], true))>
                        <span>{{ $role['label'] ?: $roleKey }}<small>{{ $roleKey }}</small></span>
                    </label>
                @endforeach
                @if (! $known)
                    <p class="muted">Role zatím nejsou načtené. Použijte tlačítko „Načíst role ze skautISu“ výše; klíč role můžete zadat i ručně.</p>
                @endif
            </div>

            <label>Další role (klíče oddělené čárkou)
                <input type="text" name="extra_roles[{{ $key }}]" placeholder="např. vedouciStrediska">
            </label>
        </section>
    @endforeach

    <button class="button" type="submit">Uložit oprávnění</button>
</form>

@if ($allKnown)
    <section class="card">
        <h2>Filtr rolí</h2>
        <p class="muted">Zaškrtnuté role se v seznamech výše nezobrazují (např. role získané účastí na sněmu). Role, která už má někde přidělený přístup, zůstane viditelná.</p>
        <form method="post" action="{{ route('admin.roles.filter') }}" class="admin-form">
            @csrf
            <div class="actions">
                <button class="button secondary small" type="button" data-check-all="hidden_roles[]">Vybrat vše</button>
                <button class="button secondary small" type="button" data-check-none="hidden_roles[]">Zrušit výběr</button>
            </div>
            <div class="role-grid">
                @foreach ($allKnown as $roleKey => $role)
                    <label class="check role-option">
                        <input type="checkbox" name="hidden_roles[]" value="{{ $roleKey }}" @checked($role['hidden'])>
                        <span>{{ $role['label'] ?: $roleKey }}<small>{{ $roleKey }}</small></span>
                    </label>
                @endforeach
            </div>
            <button class="button" type="submit">Uložit filtr</button>
        </form>
    </section>
@endif

<section class="card">
    <h2>Vaše aktuální role</h2>
    <p>Klíč role, podle kterého se přiděluje přístup: <code>{{ $currentUser['role_key'] ?: '—' }}</code> ({{ $currentUser['role_name'] ?: 'bez role' }})</p>
    <p class="muted">Seznam rolí pochází z katalogu skautISu (tlačítko „Načíst role ze skautISu“). Potřebujete-li roli, která v katalogu není, zadejte její klíč ručně.</p>
</section>
