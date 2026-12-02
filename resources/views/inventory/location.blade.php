@extends('layouts.app')

@section('title', $location['label'])

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow"><a href="{{ route('inventory.index') }}">Inventář</a> · místo · kód <code>{{ $location['code'] }}</code></p>
        <h1>{{ $location['path'] }}</h1>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @if ($children)
        <section class="card">
            <h2>{!! icon('shelves') !!} Podmísta</h2>
            <ul>
                @foreach ($children as $child)
                    <li><a href="{{ route('inventory.location', ['id' => $child['id']]) }}">{{ $child['label'] }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    <section class="card">
        <h2>{!! icon('inventory_2') !!} Položky na místě{{ $children ? ' a v podmístech' : '' }}</h2>
        @if (! $items)
            <p class="muted">Na tomto místě nejsou žádné položky.</p>
        @else
            <div class="table-wrap">
                <table class="doc-table">
                    <thead><tr><th>Inv. č.</th><th>Kód</th><th>Název</th><th>Místo</th></tr></thead>
                    <tbody>
                        @foreach ($items as $item)
                            <tr>
                                <td>{{ $item['inventory_number'] }}</td>
                                <td><code>{{ $item['label_code'] }}</code></td>
                                <td><a href="{{ route('inventory.show', ['id' => $item['id']]) }}">{{ $item['name'] }}</a></td>
                                <td>{{ $item['location_path'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="muted">Položek: {{ count($items) }}</p>
        @endif
    </section>
</main>
@endsection
