@use('App\Support\Events')
@use('App\Support\Format')
@use('App\Support\Plan')
@use('App\Support\RichText')
@if ($logo)<img class="doc-logo" src="{{ $logo }}" alt="">@endif
<h2 class="doc-title">Plán akcí {{ $season }}</h2>
@if ($simple)
<table class="doc-table">
    <thead><tr><th style="width: 30%">Termín</th><th>Akce</th></tr></thead>
    <tbody>
    @foreach ($timeline as $entries)
        @foreach ($entries as $entry)
            @if ($entry['kind'] === 'event')
                <tr>
                    <td>{{ Events::eventWhen($entry['event'], false, false) }}</td>
                    <td>{{ $entry['event']['name'] }}</td>
                </tr>
            @endif
        @endforeach
    @endforeach
    </tbody>
</table>
@else
<p class="muted">Akce, státní svátky a školní prázdniny (září – srpen)</p>
@if (! $timeline)<p class="muted">V tomto roce zatím nejsou žádné akce.</p>@endif
@foreach ($timeline as $month => $entries)
    <h3>{{ Plan::MONTH_NAMES[(int) substr($month, 5, 2)] }} {{ substr($month, 0, 4) }}</h3>
    <table class="doc-table">
        <thead><tr><th style="width: 24%">Termín</th><th>Akce</th><th style="width: 22%">Garant</th></tr></thead>
        <tbody>
        @foreach ($entries as $entry)
            @if ($entry['kind'] === 'event')
                @php($event = $entry['event'])
                <tr>
                    <td>{{ Events::eventWhen($event) }}</td>
                    <td><strong>{{ $event['name'] }}</strong>{!! $withNotes ? RichText::renderNotes((string) $event['notes']) : '' !!}</td>
                    <td>{{ $event['patron'] }}</td>
                </tr>
            @elseif ($entry['kind'] === 'holiday')
                <tr class="plan-holiday-row">
                    <td>{{ Format::date($entry['date']) }}</td>
                    <td colspan="2" class="muted">{{ $entry['label'] }} (státní svátek)</td>
                </tr>
            @else
                <tr class="plan-break-row">
                    <td>{{ Format::date($entry['from_real']) }}{{ $entry['to'] !== $entry['from_real'] ? ' – '.Format::date($entry['to']) : '' }}</td>
                    <td colspan="2" class="muted">{{ $entry['label'] }} (školní prázdniny)</td>
                </tr>
            @endif
        @endforeach
        </tbody>
    </table>
@endforeach
@endif
