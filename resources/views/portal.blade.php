@extends('layouts.app')

@section('title', 'Rozcestník')

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Rozcestník</p>
        <h1>Ahoj, {{ $user['name'] }}</h1>
        <p>{{ $user['role_name'] ? 'Přihlášen/a jako '.$user['role_name'].($user['unit_name'] ? ' – '.$user['unit_name'] : '') : 'Přihlášen/a bez role' }}</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @if ($visible)
        <div class="tiles">
            @foreach ($visible as $key => $module)
                <a class="tile tile-{{ $key }}" href="{{ route($module['route']) }}">
                    <span class="tile-icon" aria-hidden="true">{!! icon($module['icon']) !!}</span>
                    <strong>{{ $module['title'] }}</strong>
                    <span>{{ $module['description'] }}</span>
                </a>
            @endforeach
        </div>
    @else
        <section class="card">
            <h2>Zatím nemáte přístup do žádné části</h2>
            <p>Vaše role ({{ $user['role_name'] ?: 'bez role' }}) zatím nemá přiřazená oprávnění. Požádejte správce aplikace, aby vám přístup nastavil.</p>
        </section>
    @endif
    @if ($nextEvent)
        <section class="card next-meeting">
            <p class="eyebrow">Nejbližší středisková rada</p>
            <h2>{{ $nextEvent['title'] }}</h2>
            <p class="doc-meta">
                <span><strong>Datum:</strong> {{ \App\Support\Format::date($nextEvent['start']->format('Y-m-d')) }}</span>
                @if (! $nextEvent['all_day'])
                    <span><strong>Čas:</strong> {{ $nextEvent['start']->format('G:i') }}{{ $nextEvent['end'] ? ' – '.$nextEvent['end']->format('G:i') : '' }}</span>
                @endif
                @if ($nextEvent['location'] !== '')<span><strong>Místo:</strong> {{ $nextEvent['location'] }}</span>@endif
            </p>
            @if (\App\Support\Access::can($user, 'minutes') && ($nextMinutesId || \App\Support\Access::can($user, 'minutes_edit')))
                <a class="button" href="{{ $nextMinutesId ? route('minutes.index', ['id' => $nextMinutesId]) : route('minutes.index', ['event' => $nextEvent['key']]) }}">
                    {{ $nextMinutesId ? 'Otevřít zápis' : 'Vytvořit zápis' }}
                </a>
            @endif
        </section>
    @elseif ($calendarProblem)
        <p class="message error">{{ $calendarProblem }}</p>
    @elseif (! $calendarConfigured)
        <p class="message error">Kalendář střediskových rad zatím není připojen.
            @if (\App\Support\Access::can($user, 'admin'))
                Nastavte ho v <a href="{{ route('admin.index') }}">Administraci</a>.
            @endif
        </p>
    @else
        <p class="message error">V kalendáři nebyla nalezena žádná nadcházející událost.
            @if ($calendarDebug)<br><small>{{ $calendarDebug }}</small>@endif</p>
    @endif
</main>
@endsection
