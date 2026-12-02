@extends('layouts.app', ['bodyClass' => 'landing'])

@section('title', 'Přihlášení')

@section('content')
<main class="landing">
    <section class="landing-hero">
        <div class="container">
            <p class="eyebrow">Skautské středisko</p>
            <h1>{!! icon('camping') !!} Středisková rada</h1>
            <p class="lead">Interní nástroje střediska na jednom místě. Přihlaste se svým účtem skautIS.</p>
        </div>
    </section>

    <div class="container landing-cards">
        @include('partials.flash')

        <section class="card login-card">
            <h2>Přihlášení přes skautIS</h2>
            <p class="muted">Použijte své běžné přihlašovací údaje do skautISu. Po přihlášení uvidíte jen ty části aplikace, na které má vaše role oprávnění.</p>
            @if ($loginUrl)
                <a class="button big" href="{{ $loginUrl }}">Přihlásit se přes skautIS</a>
            @else
                <p class="message error">{{ $loginProblem }}</p>
                <span class="button big disabled" aria-disabled="true">Přihlásit se přes skautIS</span>
            @endif
        </section>

        @if ($demoEnabled)
            <section class="card login-card demo">
                <h2>Testovací vstup bez přihlášení</h2>
                <p class="muted">Jen pro vývoj a testování, dokud není skautIS připojen. Vyberte, za jakou roli se chcete vydávat – tak si vyzkoušíte i omezení přístupu.</p>
                <form method="post" action="{{ route('login.demo') }}">
                    @csrf
                    @if ($next)<input type="hidden" name="next" value="{{ $next }}">@endif
                    <label>Role
                        <select name="role">
                            @foreach ($demoRoles as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button class="button secondary big" type="submit">Vstoupit bez přihlášení</button>
                </form>
            </section>
        @endif
    </div>
</main>
@endsection
