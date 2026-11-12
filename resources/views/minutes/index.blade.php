@extends('layouts.app')

@section('title', 'Zápisy z rady')

@php
    use App\Support\Format;
@endphp

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Zápisy z rady</h1>
        <p>{{ $canEdit ? 'Vytvořte, uložte a vytiskněte zápis z rady.' : 'Zápisy z rad ke čtení a stažení do PDF.' }}</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @if ($notice)
        <p class="message success">{{ $notice }}</p>
    @endif
    @foreach ($formErrors as $error)
        <p class="message error">{{ $error }}</p>
    @endforeach

    @if ($meeting)
        <article class="card minutes">
            <div class="minutes-toolbar">
                <a class="button secondary" href="{{ route('minutes.index') }}">{!! icon('arrow_back') !!} Zpět</a>
                @if ($canEdit)<a class="button secondary" href="{{ route('minutes.index', ['edit' => (int) $meeting['id']]) }}">Upravit</a>@endif
                <button class="button secondary" type="button" onclick="window.print()">Tisknout</button>
                <a class="button secondary" href="{{ route('minutes.pdf', ['id' => (int) $meeting['id']]) }}">Stáhnout PDF</a>
                @if ($canEdit)
                    <form method="post" action="{{ route('minutes.destroy', ['id' => (int) $meeting['id']]) }}" onsubmit="return confirm('Opravdu smazat tento zápis?');">
                        @csrf
                        <button class="button danger" type="submit">Smazat</button>
                    </form>
                @endif
            </div>

            @include('minutes.document', ['meeting' => $meeting, 'pdfMode' => false])
        </article>
    @endif

    <section class="layout single">
        @if ($showForm)
            @include('minutes.form')
        @endif

        @if (! $showForm)
        <aside class="card recent-card">
            <h2>Zápisy</h2>
            @if ($canEdit)<p><a class="button" href="{{ route('minutes.index', ['new' => 1]) }}">＋ Nový zápis bez události</a></p>@endif

            @if ($calendarConfigured)
                <h3>Rady z kalendáře</h3>
                @if ($calendarError)
                    <p class="message error">{{ $calendarError }}</p>
                @else
                    <ul class="meeting-list">
                        @foreach (array_reverse($calendarEvents) as $calendarEvent)
                            @php($linkedId = $linkedKeys[$calendarEvent['key']] ?? null)
                            @continue(! $linkedId && ! $canEdit)
                            <li>
                                <a href="{{ route('minutes.index', $linkedId ? ['id' => (int) $linkedId] : ['event' => $calendarEvent['key']]) }}">
                                    <strong>{{ Format::date($calendarEvent['start']->format('Y-m-d')) }}{{ $calendarEvent['all_day'] ? '' : ' '.$calendarEvent['start']->format('G:i') }} – {{ $calendarEvent['title'] }}</strong>
                                    <span>{!! $linkedId ? icon('check_circle').' Zápis existuje' : icon('add').' Vytvořit zápis' !!}</span>
                                </a>
                            </li>
                        @endforeach
                        @if (! $calendarEvents)<li class="muted">V kalendáři nejsou žádné události.</li>@endif
                    </ul>
                    <p class="muted"><a href="{{ route('minutes.index', ['refresh' => 1]) }}">Načíst kalendář znovu</a> · @if ($showAllCalendar)<a href="{{ route('minutes.index') }}">Jen nejbližší</a>@else<a href="{{ route('minutes.index', ['allcal' => 1]) }}">Zobrazit všechny</a>@endif</p>
                @endif
                <h3>Všechny zápisy</h3>
            @endif
            @if ($allMeetings)
                <ul class="meeting-list">
                    @foreach ($allMeetings as $item)
                        <li>
                            <a href="{{ route('minutes.index', ['id' => (int) $item['id']]) }}">
                                <strong>č. {{ (int) $item['meeting_number'] }} – {{ Format::date($item['meeting_date']) }}</strong>
                                <span>{{ $item['place'] }} · {{ $item['season'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                <p class="muted">Zatím zde nejsou žádné uložené zápisy.</p>
            @endif
        </aside>
        @endif
    </section>
</main>
@endsection
