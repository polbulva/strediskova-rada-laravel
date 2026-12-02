@php
        use App\Support\Format;
    use App\Support\Logo;
    use App\Support\Minutes;
            
    $pdfMode = $pdfMode ?? false;
    $numbered = Minutes::numberedItems($meeting['items']);
    $chapters = count(array_filter($numbered, static fn (array $item): bool => (int) $item['level'] === 1));
    $logo = $pdfMode ? Logo::path() : Logo::url();
    $shownTypes = [];
@endphp
@if ($logo)<img class="doc-logo" src="{{ $logo }}" alt="Logo střediska">@endif
<h2 class="doc-title">Zápis ze střediskové rady č. {{ (int) $meeting['meeting_number'] }} rok {{ $meeting['season'] }}</h2>
<p class="doc-meta">
    <span><strong>Místo:</strong> {{ $meeting['place'] }}</span>
    <span><strong>Datum konání:</strong> {{ Format::date($meeting['meeting_date']) }}</span>
    @if ($meeting['time_from'])
        <span><strong>Čas konání:</strong> {{ Format::time($meeting['time_from']) }}{{ $meeting['time_to'] ? ' – '.Format::time($meeting['time_to']) : '' }}</span>
    @endif
</p>

<h3>Docházka</h3>
<p><strong>Přítomni:</strong> {{ $meeting['attendees'] }}</p>
@if ($meeting['online_attendees'])<p><strong>Online:</strong> {{ $meeting['online_attendees'] }}</p>@endif
<p><strong>Omluveni:</strong> {{ $meeting['absentees'] }}</p>

@if ($numbered || $meeting['resolutions'])
    <h3>Osnova rady:</h3>
    <ol class="toc">
        @foreach ($numbered as $item)
            <li class="level-{{ (int) $item['level'] }}">{{ $item['label'] }} {{ $item['title'] }}</li>
        @endforeach
        @if ($meeting['resolutions'])
            <li class="level-1">{{ $chapters + 1 }}. Usnesení</li>
        @endif
    </ol>
@endif

@foreach ($numbered as $item)
    <section class="doc-item level-{{ (int) $item['level'] }}">
        @if ((int) $item['level'] === 1)
            <h3>{{ $item['label'] }} {{ $item['title'] }}</h3>
        @else
            <h4>{{ $item['label'] }} {{ $item['title'] }}</h4>
        @endif
        <x-rich-notes :notes="$item['notes']" />
        @php($type = $item['item_type'] ?? '')
        @if ($type !== '' && empty($shownTypes[$type]))
            @php($shownTypes[$type] = true)
            @if ($type === 'timetable')
                @include('schedule._season', ['season' => $meeting['season'], 'forPdf' => $pdfMode, 'editable' => false])
            @elseif ($type === 'trips')
                @include('minutes._trip-tables', ['trips' => $meeting['trips'] ?? []])
            @elseif ($type === 'past')
                @include('minutes._event-blocks', ['events' => $meeting['events_past'], 'summaryField' => 'evaluation', 'empty' => 'Žádné proběhlé akce k vyhodnocení.'])
            @elseif ($type === 'upcoming')
                @include('minutes._event-blocks', ['events' => $meeting['events_upcoming'], 'summaryField' => 'notes', 'empty' => 'Žádné chystané akce.'])
            @endif
        @endif
    </section>
@endforeach

@if (empty($shownTypes['trips']) && ! empty($meeting['trips']))
    <section class="doc-item level-1">
        <h3>Výpravy</h3>
        @include('minutes._trip-tables', ['trips' => $meeting['trips']])
    </section>
@endif

@if ($meeting['resolutions'])
    <section class="doc-item level-1">
        <h3>{{ $chapters + 1 }}. Usnesení</h3>
        @foreach ($meeting['resolutions'] as $resolution)
            <div class="resolution">
                <p>{!! nl2br(e($resolution['text'])) !!}</p>
                <p class="votes-line">
                    Pro: {{ (string) $resolution['votes_for'] }}
                    Proti: {{ (string) $resolution['votes_against'] }}
                    Zdržel se: {{ (string) $resolution['votes_abstain'] }}
                </p>
            </div>
        @endforeach
    </section>
@endif

<footer class="doc-footer">
    @if ($meeting['next_meeting_date'])
        <p><strong>Další rada:</strong> {{ Format::date($meeting['next_meeting_date']) }}{{ $meeting['next_meeting_time'] ? ' v '.Format::time($meeting['next_meeting_time']) : '' }}</p>
    @endif
    <p>{{ Minutes::CLOSING_TEXT }}</p>
    <p class="signatures">
        <span><strong>Zapsal:</strong> {{ $meeting['author'] }}@if (! empty($meeting['author_signature']))<br><img class="sign-img" src="{{ $meeting['author_signature'] }}" alt="Podpis">@endif</span>
        <span><strong>Ověřil:</strong> {{ $meeting['verifier'] }}@if (! empty($meeting['verifier_signature']))<br><img class="sign-img" src="{{ $meeting['verifier_signature'] }}" alt="Podpis">@endif</span>
    </p>
</footer>
