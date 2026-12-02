<nav class="topbar">
    <div class="container topbar-inner">
        <a class="brand" href="{{ route('portal') }}">@if ($logo = \App\Support\Logo::url())<img class="brand-logo" src="{{ $logo }}" alt="">@else{!! icon('camping') !!} @endif Středisková rada</a>
        <button class="nav-toggle" type="button" aria-label="Menu" aria-expanded="false" aria-controls="topbar-nav" data-nav-toggle title="Menu">{!! icon('menu') !!}</button>
        <div class="topbar-nav" id="topbar-nav">
            <a class="nav-link{{ request()->routeIs('portal') ? ' active' : '' }}" href="{{ route('portal') }}"@if (request()->routeIs('portal')) aria-current="page"@endif>{!! icon('home') !!} Rozcestník</a>
            @foreach (\App\Support\Access::modules() as $moduleKey => $module)
                @if ($moduleKey !== 'admin' && ($module['tile'] ?? true) && \App\Support\Access::can($user, $moduleKey))
                    @php($active = request()->routeIs(explode('.', $module['route'])[0].'.*'))
                    <a class="nav-link{{ $active ? ' active' : '' }}" href="{{ route($module['route']) }}"@if ($active) aria-current="page"@endif>{!! icon($module['icon']) !!} {{ $module['title'] }}</a>
                @endif
            @endforeach
        </div>
        <div class="topbar-user">
            <span class="who">
                <strong>{{ $user['name'] }}</strong>
                @php($userRoles = (array) ($user['roles'] ?? []))
                @if (count($userRoles) >= 1)
                    <form class="role-switch" method="post" action="{{ route('role.switch') }}">
                        @csrf
                        <select name="role" aria-label="Role" title="Zobrazit aplikaci pod rolí" onchange="this.form.submit()">
                            @foreach ($userRoles as $roleIndex => $roleOption)
                                <option value="{{ $roleIndex }}"@selected($roleOption['role_key'] === $user['role_key'] && ($roleOption['unit_id'] ?? null) === ($user['unit_id'] ?? null))>{{ ($roleOption['unit_name'] !== '' ? $roleOption['unit_name'].': ' : '').($roleOption['role_name'] ?: 'bez role') }}</option>
                            @endforeach
                        </select>
                    </form>
                @else
                    <small>{{ $user['role_name'] ?: 'bez role' }}{{ $user['type'] === 'demo' ? ' · testovací vstup' : '' }}</small>
                @endif
            </span>
            @if (\App\Support\Access::can($user, 'admin'))
                <a class="icon-button{{ request()->routeIs('admin.*') ? ' active' : '' }}" href="{{ route('admin.index') }}" title="Administrace" aria-label="Administrace">{!! icon('settings') !!}</a>
            @endif
            <a class="button secondary small" href="{{ route('logout') }}">Odhlásit</a>
        </div>
    </div>
</nav>
