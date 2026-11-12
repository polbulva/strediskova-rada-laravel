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
                    <p class="muted">Zatím se nikdo přes skautIS nepřihlásil, takže nejsou známé žádné role. Klíč role můžete zadat ručně.</p>
                @endif
            </div>

            <label>Další role (klíče oddělené čárkou)
                <input type="text" name="extra_roles[{{ $key }}]" placeholder="např. vedouciStrediska">
            </label>
        </section>
    @endforeach

    <button class="button" type="submit">Uložit oprávnění</button>
</form>

<section class="card">
    <h2>Vaše aktuální role</h2>
    <p>Klíč role, podle kterého se přiděluje přístup: <code>{{ $currentUser['role_key'] ?: '—' }}</code> ({{ $currentUser['role_name'] ?: 'bez role' }})</p>
    <p class="muted">Seznam rolí se plní průběžně z přihlášení uživatelů přes skautIS. Má-li někdo přistupovat s rolí, která se ještě nepřihlásila, zadejte její klíč ručně.</p>
</section>
