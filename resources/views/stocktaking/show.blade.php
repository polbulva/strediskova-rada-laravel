@extends('layouts.app')

@section('title', $stocktaking['name'])

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow"><a href="{{ route('stocktaking.index') }}">Inventarizace</a></p>
        <h1>{{ $stocktaking['name'] }}</h1>
    </div>
</header>

<main class="container stocktaking"
      id="stocktaking"
      data-id="{{ $stocktaking['id'] }}"
      data-scan-url="{{ route('stocktaking.scan', ['id' => $stocktaking['id']]) }}"
      data-move-url="{{ route('stocktaking.move', ['id' => $stocktaking['id'], 'scan' => '__SCAN__']) }}">
    @include('partials.flash')

    <section class="card scan-panel">
        <label>Jsem na místě
            <select data-location>
                <option value="">– naskenujte štítek místa nebo vyberte –</option>
                @foreach ($locations as $location)
                    <option value="{{ $location['id'] }}">{{ $location['path'] }}</option>
                @endforeach
            </select>
        </label>

        <div class="scan-camera" data-camera hidden>
            <video data-video playsinline muted></video>
        </div>
        <div class="actions">
            <button class="button" type="button" data-camera-toggle>{!! icon('photo_camera') !!} <span>Zapnout kameru</span></button>
        </div>
        <p class="muted" data-camera-note hidden>Tento prohlížeč neumí číst kódy kamerou (např. Safari na iPhonu). Zadejte kód ručně nebo použijte čtečku připojenou přes Bluetooth.</p>

        <form class="scan-manual" data-manual>
            <label>Kód ze štítku
                <input type="text" name="code" autocomplete="off" autocapitalize="characters" enterkeyhint="send" placeholder="např. A7K3Q">
            </label>
            <button class="button secondary" type="submit">Zadat</button>
        </form>

        <details class="scan-search">
            <summary>{!! icon('search') !!} Věc bez štítku</summary>
            <label>Hledat podle názvu, inventárního čísla nebo kódu
                <input type="search" data-item-search autocomplete="off" placeholder="např. stan, 25-014">
            </label>
            <ul class="scan-search-results" data-item-results></ul>
        </details>

        <p class="scan-feedback" data-feedback aria-live="assertive"></p>
        <p class="muted" data-pending hidden></p>
        <p class="muted">Nalezeno <strong data-found>{{ $summary['found'] }}</strong> z <strong data-expected>{{ $summary['expected'] }}</strong> položek.</p>
    </section>

    <section class="card">
        <h2>Naskenované položky</h2>
        <ul class="scan-list" data-scans></ul>
        <p class="muted" data-empty>Zatím nic nenaskenováno.</p>
    </section>

    <section class="card">
        <div class="actions">
            <a class="button secondary" href="{{ route('stocktaking.results', ['id' => $stocktaking['id']]) }}">{!! icon('fact_check') !!} Průběžné výsledky</a>
            <form method="post" action="{{ route('stocktaking.close', ['id' => $stocktaking['id']]) }}" onsubmit="return confirm('Uzavřít inventarizaci? Položky, které se nenaskenovaly, budou označeny jako nenalezené.');">
                @csrf
                <button class="button danger" type="submit">{!! icon('lock') !!} Uzavřít inventarizaci</button>
            </form>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
window.STOCKTAKING_SCANS = @json($scans);
window.STOCKTAKING_ITEMS = @json($items);
window.STOCKTAKING_LOCATIONS = @json(collect($locations)->filter(fn ($location) => $location['code'])->mapWithKeys(fn ($location) => [$location['code'] => ['id' => $location['id'], 'path' => $location['path']]]));
</script>
<script src="{{ asset('stocktaking.js') }}"></script>
@endpush
