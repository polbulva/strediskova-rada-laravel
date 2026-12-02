{{-- Výpravy v zobrazení a PDF zápisu: jedna tabulka za každý oddíl. --}}
@foreach (\App\Support\Trips::tablesByUnit($trips) as $section)
    <table class="doc-table">
        <caption>{{ $section['label'] }}</caption>
        <thead><tr><th>Kdy</th><th>Družina</th><th>Kam</th><th>Kdo vede</th></tr></thead>
        <tbody>
            @forelse ($section['trips'] as $trip)
                <tr><td>{{ $trip['date_text'] }}</td><td>{{ (string) ($trip['group_label'] ?? '') }}</td><td>{{ $trip['destination'] }}</td><td>{{ $trip['leader'] }}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">Žádné výpravy.</td></tr>
            @endforelse
        </tbody>
    </table>
@endforeach
