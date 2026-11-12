@extends('layouts.app')

@section('title', 'Novinky')

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Novinky v aplikaci</h1>
        <p>Aktuální verze {{ config('strediskova.version') }}</p>
    </div>
</header>

<main class="container">
    @foreach ($releases as $release)
        <section class="card">
            <h2>Verze {{ $release['version'] }} <small class="muted">({{ \App\Support\Format::date($release['date']) }})</small></h2>
            <ul>
                @foreach ($release['changes'] as $change)<li>{{ $change }}</li>@endforeach
            </ul>
        </section>
    @endforeach
</main>
@endsection
