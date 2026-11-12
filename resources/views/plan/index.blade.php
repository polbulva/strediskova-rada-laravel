@use('App\Support\Events')
@use('App\Support\Format')
@use('App\Support\Plan')
@use('App\Support\RichText')
@extends('layouts.app')

@section('title', 'Plán akcí')

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Plán akcí, svátky a prázdniny</h1>
        <p>Rok {{ $season }} (září – srpen). Akce z plánu se nabízejí jako chystané akce v zápisech a akce přidané v zápisu se objeví tady.</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @if ($databaseError)<p class="message error">{{ $databaseError }}</p>@endif
    @foreach ($errors as $error)<p class="message error">{{ $error }}</p>@endforeach

    @if (! $databaseError)
        <section class="card">
            <form method="get" action="{{ route('plan.index') }}" class="toolbar-inline">
                <label>Rok
                    <select name="season" onchange="this.form.submit()">
                        @foreach ($seasons as $option)
                            <option value="{{ $option }}"@selected($option === $season)>{{ $option }}</option>
                        @endforeach
                    </select>
                </label>
                <noscript><button class="button" type="submit">Zobrazit</button></noscript>
                <label class="check"><input type="checkbox" id="plan-notes-toggle" checked> Zobrazit poznámky k akcím</label>
                <a class="button secondary" id="plan-pdf-full" href="{{ route('plan.pdf', ['season' => $season]) }}">Stáhnout PDF</a>
                <a class="button secondary" href="{{ route('plan.pdf', ['season' => $season, 'simple' => 1]) }}">PDF: jen termíny a názvy</a>
            </form>
            @if ($canEdit && ($calendarUrl !== '' || $googleConfigured))
                <form method="post" action="{{ route('plan.sync') }}" class="toolbar-inline">
                    @csrf
                    <input type="hidden" name="season" value="{{ $season }}">
                    <button class="button secondary" type="submit">{!! icon('sync') !!} Synchronizovat s kalendářem</button>
                    <span class="muted">Odešle akce roku {{ $season }} do Google Kalendáře{{ $calendarUrl !== '' ? ' a načte z něj nové akce' : '' }}.</span>
                </form>
            @endif
            @if ($canEdit && $calendarUrl === '' && ! $googleConfigured)
                <p class="muted">Synchronizaci s Google Kalendářem nastavíte v Administraci → Připojení.</p>
            @endif
            <form method="get" action="{{ route('plan.pdf') }}" class="toolbar-inline">
                <label>Export za kalendářní rok
                    <input type="number" name="year" min="2000" max="2099" value="{{ date('Y') }}" style="width: 6rem">
                </label>
                <label class="check"><input type="checkbox" name="simple" value="1"> jen termíny a názvy</label>
                <label class="check"><input type="checkbox" name="notes" value="0"> bez poznámek</label>
                <button class="button secondary" type="submit">Stáhnout PDF</button>
            </form>
        </section>

        @if ($canEdit)
            <section class="card" id="event-form">
                <h2>{{ $formEvent['id'] ? 'Upravit akci' : 'Přidat akci' }}</h2>
                <form method="post" action="{{ $formEvent['id'] ? route('plan.events.update', $formEvent['id']) : route('plan.events.store') }}">
                    @csrf
                    @if ($formEvent['id'])@method('PUT')@endif
                    <input type="hidden" name="season" value="{{ $season }}">
                    <input type="hidden" name="events[0][id]" value="{{ $formEvent['id'] }}">
                    <div class="form-grid">
                        <label>Název akce <span class="required">*</span>
                            <input type="text" name="events[0][name]" required maxlength="255" value="{{ $formEvent['name'] ?? '' }}">
                        </label>
                        <label>Termín <span class="required">*</span>
                            <input type="date" name="events[0][date]" required value="{{ $formEvent['event_date'] ?? '' }}">
                        </label>
                        <label>Čas (nepovinně)
                            <input type="time" name="events[0][time]" value="{{ substr((string) ($formEvent['event_time'] ?? ''), 0, 5) }}">
                        </label>
                        <label>Konec (nepovinně)
                            <input type="date" name="events[0][end_date]" value="{{ $formEvent['end_date'] ?? '' }}">
                        </label>
                        <label>Čas konce (nepovinně)
                            <input type="time" name="events[0][end_time]" value="{{ substr((string) ($formEvent['end_time'] ?? ''), 0, 5) }}">
                        </label>
                        <label>Garant
                            <input type="text" name="events[0][patron]" maxlength="255" value="{{ $formEvent['patron'] ?? '' }}">
                        </label>
                    </div>
                    <div class="event-summary"><span>Shrnutí</span>{!! RichText::renderRichEditor((string) ($formEvent['notes'] ?? ''), 'notes', 'events[0][notes]') !!}</div>
                    <button class="button" type="submit">{{ $formEvent['id'] ? 'Uložit změny' : 'Přidat do plánu' }}</button>
                    @if ($formEvent['id'])<a class="button secondary" href="{{ route('plan.index', ['season' => $season]) }}">Zrušit</a>@endif
                </form>
            </section>
        @endif

        @if (! $timeline)<p class="muted">V tomto roce zatím nejsou žádné akce.</p>@endif
        @if ($canEdit && $events)
            <form method="post" action="{{ route('plan.events.destroyMany') }}" id="bulk-delete" class="card toolbar-inline" onsubmit="return confirm('Opravdu smazat všechny vybrané akce?');">
                @csrf
                <input type="hidden" name="season" value="{{ $season }}">
                <label class="check"><input type="checkbox" id="plan-select-all"> Vybrat všechny akce</label>
                <button class="button danger small" type="submit">Smazat vybrané</button>
                <span class="muted">Zaškrtněte akce v seznamu níže.</span>
            </form>
        @endif
        @foreach ($timeline as $month => $entries)
            <section class="card plan-month">
                <h2>{{ Plan::MONTH_NAMES[(int) substr($month, 5, 2)] }} {{ substr($month, 0, 4) }}</h2>
                <ul class="plan-list">
                    @foreach ($entries as $entry)
                        @if ($entry['kind'] === 'event')
                            @php($event = $entry['event'])
                            <li class="plan-event">
                                <span class="plan-date">{{ Events::eventWhen($event) }}</span>
                                <div>
                                    <strong>{{ $event['name'] }}</strong>{!! $event['patron'] !== '' ? ' · garant: '.e($event['patron']) : '' !!}
                                    <div class="plan-notes">{!! RichText::renderNotes((string) $event['notes']) !!}</div>
                                </div>
                                @if ($canEdit)
                                    <span class="plan-actions">
                                        <input type="checkbox" name="ids[]" value="{{ (int) $event['id'] }}" form="bulk-delete" class="plan-select" title="Vybrat ke smazání" style="width: auto">
                                        <a class="button secondary small" href="{{ route('plan.index', ['season' => $season, 'edit' => (int) $event['id']]) }}#event-form">Upravit</a>
                                        <form method="post" action="{{ route('plan.events.destroy', (int) $event['id']) }}" onsubmit="return confirm('Opravdu smazat tuto akci?');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="season" value="{{ $season }}">
                                            <button class="button danger small" type="submit">Smazat</button>
                                        </form>
                                    </span>
                                @endif
                            </li>
                        @elseif ($entry['kind'] === 'holiday')
                            <li class="plan-holiday"><span class="plan-date">{{ Format::date($entry['date']) }}</span><div>{!! icon('flag') !!} {{ $entry['label'] }} <span class="muted">(státní svátek)</span></div></li>
                        @else
                            <li class="plan-break">
                                <span class="plan-date">{{ Format::date($entry['from_real']) }}{{ $entry['to'] !== $entry['from_real'] ? ' – '.Format::date($entry['to']) : '' }}</span>
                                <div>{!! icon('school') !!} {{ $entry['label'] }} <span class="muted">(školní prázdniny)</span></div>
                                @if ($canEdit)
                                    <span class="plan-actions">
                                        <form method="post" action="{{ route('plan.breaks.destroy', (int) $entry['id']) }}" onsubmit="return confirm('Smazat tyto prázdniny?');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="season" value="{{ $season }}">
                                            <button class="button danger small" type="submit">Smazat</button>
                                        </form>
                                    </span>
                                @endif
                            </li>
                        @endif
                    @endforeach
                </ul>
            </section>
        @endforeach

        @if ($canEdit)
            <section class="card">
                <h2>Přidat školní prázdniny</h2>
                <p class="muted">Státní svátky se doplňují automaticky. Termíny školních prázdnin (např. jarních, které se liší podle okresu) zadejte ručně.</p>
                <form method="post" action="{{ route('plan.breaks.store') }}">
                    @csrf
                    <input type="hidden" name="season" value="{{ $season }}">
                    <div class="form-grid">
                        <label>Název <input type="text" name="break_name" required maxlength="150" placeholder="např. Jarní prázdniny"></label>
                        <label>Od <input type="date" name="break_from" required></label>
                        <label>Do <input type="date" name="break_to"></label>
                    </div>
                    <button class="button" type="submit">Přidat prázdniny</button>
                </form>
            </section>
        @endif
    @endif
</main>
@endsection

@push('scripts')
<script>
(function () {
    var toggle = document.getElementById('plan-notes-toggle');
    var pdf = document.getElementById('plan-pdf-full');
    if (!toggle) { return; }
    var base = pdf.getAttribute('href');
    function apply() {
        document.querySelectorAll('.plan-notes').forEach(function (el) { el.hidden = !toggle.checked; });
        pdf.setAttribute('href', base + (toggle.checked ? '' : '&notes=0'));
        try { localStorage.setItem('planNotes', toggle.checked ? '1' : '0'); } catch (e) {}
    }
    try { toggle.checked = localStorage.getItem('planNotes') !== '0'; } catch (e) {}
    var all = document.getElementById('plan-select-all');
    if (all) {
        all.addEventListener('change', function () {
            document.querySelectorAll('.plan-select').forEach(function (box) { box.checked = all.checked; });
        });
    }
    toggle.addEventListener('change', apply);
    apply();
})();
</script>
@endpush
