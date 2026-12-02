{{-- Rozpis schůzek pro PDF jako tabulka (Dompdf nezná CSS grid): $clubrooms, $meetings. --}}
@foreach (\App\Support\Schedule::pdfSections($clubrooms, $meetings) as $section)
    <p class="pdf-room"><strong>{{ $section['label'] }}</strong></p>
    <table class="doc-table">
        <tbody>
            @foreach ($section['days'] as $dayName => $dayMeetings)
                <tr>
                    <th>{{ $dayName }}</th>
                    <td>
                        @foreach ($dayMeetings as $meeting)
                            @php($meta = \App\Support\Schedule::meetingMeta($meeting))
                            @unless ($loop->first)<br><br>@endunless
                            <strong>{{ trim(\App\Support\Schedule::timeRange($meeting).' '.$meeting['group_name']) }}</strong>@if ($meta !== '') <span class="muted">({{ $meta }})</span>@endif
                            @if ($meeting['leaders'] !== '')<br>{{ $meeting['leaders'] }}@endif
                        @endforeach
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endforeach
