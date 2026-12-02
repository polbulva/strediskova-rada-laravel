@extends('layouts.app')

@section('title', 'Inventarizace')

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Inventarizace</h1>
        <p>Na místě naskenujte štítek místa a pak štítky věcí. Aplikace hned řekne, jestli je věc na správném místě; věc nalezenou jinde jde přesunout sem. Po uzavření se nenaskenované věci označí jako nenalezené.</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')

    <section class="card">
        <h2>{!! icon('add') !!} Nová inventarizace</h2>
        <form method="post" action="{{ route('stocktaking.store') }}" class="form-grid">
            @csrf
            <label>Název
                <input type="text" name="name" maxlength="255" placeholder="např. Inventarizace 2026 – chata">
            </label>
            <label>Rozsah
                <select name="location_id">
                    <option value="">Celé středisko</option>
                    @foreach ($locations as $location)
                        <option value="{{ $location['id'] }}">{{ $location['path'] }} (i s podmísty)</option>
                    @endforeach
                </select>
            </label>
            <div class="actions wide">
                <button class="button" type="submit">{!! icon('qr_code_scanner') !!} Začít inventarizaci</button>
            </div>
        </form>
    </section>

    <section class="card">
        <h2>Inventarizace</h2>
        @if (! $stocktakings)
            <p class="muted">Zatím žádná inventarizace neproběhla.</p>
        @else
            <ul class="stocktaking-list">
                @foreach ($stocktakings as $stocktaking)
                    <li>
                        <a href="{{ route($stocktaking['closed_at'] ? 'stocktaking.results' : 'stocktaking.show', ['id' => $stocktaking['id']]) }}"><strong>{{ $stocktaking['name'] }}</strong></a>
                        <div class="muted">
                            {{ $stocktaking['location_path'] ?: 'Celé středisko' }} ·
                            zahájeno {{ \App\Support\Format::date($stocktaking['created_at']) }}{{ $stocktaking['started_by'] ? ' ('.$stocktaking['started_by'].')' : '' }} ·
                            {{ $stocktaking['closed_at'] ? 'uzavřeno '.\App\Support\Format::date($stocktaking['closed_at']) : 'probíhá' }}
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>
</main>
@endsection
