@extends('layouts.app')

@section('title', $stocktaking['name'])

@php
    use App\Support\Format;
    use App\Support\Stocktaking;

    $isOpen = $stocktaking['closed_at'] === null;
@endphp

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow"><a href="{{ route('stocktaking.index') }}">Inventarizace</a> · {{ $locationPath ?: 'Celé středisko' }}</p>
        <h1>{{ $stocktaking['name'] }}</h1>
        <p>
            Nalezeno {{ $summary['found'] }} z {{ $summary['expected'] }} položek.
            @if ($isOpen)
                Inventarizace probíhá. <a href="{{ route('stocktaking.show', ['id' => $stocktaking['id']]) }}">Pokračovat ve skenování</a>
            @else
                Uzavřeno {{ Format::date($stocktaking['closed_at']) }}{{ $stocktaking['closed_by'] ? ' ('.$stocktaking['closed_by'].')' : '' }}.
            @endif
        </p>
    </div>
</header>

<main class="container">
    @include('partials.flash')

    @if ($manualCount)
        <section class="card">
            <p>Ručně potvrzených věcí (bez štítku nebo s nečitelným štítkem): <strong>{{ $manualCount }}</strong>. Stáhněte jim nové štítky pro P-touch Editor (stejný formát jako export v Inventáři).</p>
            <a class="button secondary" href="{{ route('stocktaking.labels', ['id' => $stocktaking['id']]) }}">{!! icon('download') !!} Štítky ručně potvrzených věcí (CSV)</a>
        </section>
    @endif

    @if ($isOpen)
        <section class="card">
            <h2>Zatím nenaskenováno ({{ count($notScanned) }})</h2>
            @if (! $notScanned)
                <p class="muted">Všechny položky z rozsahu inventarizace už byly naskenovány.</p>
            @else
                <div class="table-wrap">
                    <table class="doc-table">
                        <thead><tr><th>Inv. č.</th><th>Kód</th><th>Název</th><th>Má být</th><th>Věc bez štítku je</th></tr></thead>
                        <tbody>
                            @foreach ($notScanned as $item)
                                <tr>
                                    <td>{{ $item['inventory_number'] }}</td>
                                    <td><code>{{ $item['label_code'] }}</code></td>
                                    <td><a href="{{ route('inventory.show', ['id' => $item['id']]) }}">{{ $item['name'] }}</a></td>
                                    <td>{{ $item['location_path'] ?: '–' }}</td>
                                    <td>
                                        <form method="post" action="{{ route('stocktaking.confirm', ['id' => $stocktaking['id']]) }}" class="confirm-form">
                                            @csrf
                                            <input type="hidden" name="item_id" value="{{ $item['id'] }}">
                                            <select name="location_id" aria-label="Kde věc je" required>
                                                <option value="">– místo –</option>
                                                @foreach ($locations as $location)
                                                    <option value="{{ $location['id'] }}" @selected((int) $item['warehouse_id'] === $location['id'])>{{ $location['path'] }}</option>
                                                @endforeach
                                            </select>
                                            <button class="button secondary small" type="submit">Potvrdit nalezení</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    @endif

    @foreach (Stocktaking::RESULTS as $result => $label)
        @continue(! $groups[$result])
        <section class="card">
            <h2>{{ $label }} ({{ count($groups[$result]) }})</h2>
            <div class="table-wrap">
                <table class="doc-table">
                    <thead><tr><th>Inv. č.</th><th>Kód</th><th>Název</th><th>Nalezeno na</th><th>Má být</th><th>Jak</th><th>Kdo</th></tr></thead>
                    <tbody>
                        @foreach ($groups[$result] as $scan)
                            <tr>
                                <td>{{ $scan['inventory_number'] }}</td>
                                <td><code>{{ $scan['code'] }}</code></td>
                                <td>@if ($scan['item_id'])<a href="{{ route('inventory.show', ['id' => $scan['item_id']]) }}">{{ $scan['name'] }}</a>@else – @endif</td>
                                <td>
                                    {{ $scan['location_label'] ?: '–' }}
                                    @if ($isOpen && $result === 'elsewhere')
                                        <form method="post" action="{{ route('stocktaking.move', ['id' => $stocktaking['id'], 'scan' => $scan['id']]) }}" class="confirm-form">
                                            @csrf
                                            <button class="button small" type="submit">Přesunout sem</button>
                                        </form>
                                    @endif
                                </td>
                                <td>{{ $scan['expected_label'] ?: '–' }}</td>
                                <td>{{ $result === 'missing' ? '–' : ($scan['manual'] ? 'ručně (bez štítku)' : 'sken') }}</td>
                                <td>{{ $scan['user_name'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>
    @endforeach
</main>
@endsection
