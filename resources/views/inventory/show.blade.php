@extends('layouts.app')

@section('title', $item['name'])

@php
    use App\Support\Format;
    use App\Support\Inventory;

    $photoUrl = Inventory::photoUrl($item['photo']);
@endphp

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow"><a href="{{ route('inventory.index') }}">Inventář</a> · {{ $item['inventory_number'] }}</p>
        <h1>{{ $item['name'] }}</h1>
        @if (Inventory::isDisposed($item))
            <p class="message error">Vyřazeno {{ Format::date($item['disposed_on']) }}: {{ $item['disposal_note'] }}</p>
        @endif
    </div>
</header>

<main class="container">
    @include('partials.flash')
    <section class="card">
        @if ($photoUrl)
            <a href="{{ $photoUrl }}" target="_blank" rel="noopener"><img class="inventory-photo" src="{{ $photoUrl }}" alt=""></a>
        @endif
        <dl class="inventory-facts">
            <dt>Kód štítku</dt><dd><code>{{ $item['label_code'] }}</code></dd>
            @if ($item['barcode'])<dt>Vlastní čárový kód</dt><dd><code>{{ $item['barcode'] }}</code></dd>@endif
            <dt>Místo</dt><dd>@if ($item['warehouse_id'] && $locationPath !== '')<a href="{{ route('inventory.location', ['id' => $item['warehouse_id']]) }}">{{ $locationPath }}</a>@else – @endif</dd>
            <dt>Naposledy viděno</dt><dd>{{ $item['last_seen_at'] ? Format::date($item['last_seen_at']).($lastSeenPath !== '' ? ' · '.$lastSeenPath : '') : 'zatím neinventarizováno' }}</dd>
            <dt>Kategorie</dt><dd>{{ $category ?: '–' }}</dd>
            <dt>Způsob pořízení</dt><dd>{{ $acquisition ?: '–' }}</dd>
            <dt>Pořízeno</dt><dd>{{ Format::date($item['acquired_on']) ?: '–' }}</dd>
            <dt>Zaúčtováno</dt><dd>{{ Format::date($item['booked_on']) ?: '–' }}</dd>
            <dt>Doklad</dt><dd>{{ $item['document'] ?: '–' }}</dd>
            <dt>Pořizovací cena</dt><dd>{{ Inventory::formatPrice($item['price']) ?: '–' }}</dd>
            <dt>Aktuální cena</dt><dd>{{ Inventory::formatPrice($item['current_price']) ?: '–' }}</dd>
        </dl>
        @if ((string) $item['note'] !== '')
            <p>{{ $item['note'] }}</p>
        @endif
        @if ($canEdit && ! Inventory::isDisposed($item))
            <a class="button secondary" href="{{ route('inventory.index', ['edit' => $item['id']]) }}">{!! icon('edit') !!} Upravit</a>
        @endif
    </section>

    <section class="card">
        <h2>{!! icon('history') !!} Historie přesunů</h2>
        @if (! $movements)
            <p class="muted">Položka zatím nebyla přesunuta.</p>
        @else
            <div class="table-wrap">
                <table class="doc-table">
                    <thead><tr><th>Kdy</th><th>Odkud</th><th>Kam</th><th>Jak</th><th>Kdo</th></tr></thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            <tr>
                                <td>{{ Format::date($movement['created_at']) }}</td>
                                <td>{{ $movement['from_label'] ?: '–' }}</td>
                                <td>{{ $movement['to_label'] ?: '–' }}</td>
                                <td>{{ Inventory::MOVEMENT_SOURCES[$movement['source']] ?? $movement['source'] }}</td>
                                <td>{{ $movement['user_name'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
</main>
@endsection
