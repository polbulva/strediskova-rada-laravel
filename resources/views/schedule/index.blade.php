@extends('layouts.app')

@section('title', 'Rozpis schůzek')

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Rozpis schůzek družin</h1>
        <p>Sezóna {{ $season }} (září – červen). Rozpis se zobrazuje i v každém zápisu z rady.</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @if ($databaseError)<p class="message error">{{ $databaseError }}</p>@endif

    @unless ($databaseError)
        <section class="card">
            <form method="get" action="{{ route('schedule.index') }}" class="toolbar-inline">
                <label>Sezóna
                    <select name="season" onchange="this.form.submit()">
                        @foreach ($seasons as $option)
                            <option value="{{ $option }}"@selected($option === $season)>{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button class="button" type="submit">Zobrazit</button></noscript>
            </form>

            @if ($canEdit && ! $meetings)
                <form method="post" action="{{ route('schedule.store') }}" class="toolbar-inline copy-form">
                    @csrf
                    <input type="hidden" name="action" value="copy">
                    <input type="hidden" name="season" value="{{ $season }}">
                    <label>Převzít rozpis ze sezóny
                        <select name="from_season">
                            @foreach ($seasons as $option)
                                @if ($option !== $season)
                                    <option value="{{ $option }}"@selected($option === \App\Support\Schedule::previousSeason($season))>{{ $option }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label>
                    <button class="button secondary" type="submit">Převzít</button>
                </form>
            @endif
            @if ($canEdit)
                <p class="muted">Schůzku přidáte tlačítkem + u dne, upravíte kliknutím na kartu a do jiného dne nebo klubovny ji přesunete přetažením.</p>
            @endif
        </section>

        <div class="tt-wrap">
            @include('schedule._timetables', ['editable' => $canEdit])
        </div>

        @if ($canEdit)
            @include('schedule._dialog')
        @endif
    @endunless
</main>
@push('scripts')
    @include('schedule._script', ['season' => $season, 'editable' => $canEdit, 'ajax' => false])
@endpush
@endsection
