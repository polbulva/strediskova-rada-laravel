@extends('layouts.app')

@section('title', 'Administrace')

@section('content')
<header class="site-header">
    <div class="container">
        <p class="eyebrow">Středisková rada</p>
        <h1>Administrace</h1>
        <p>Určete, které role ze skautISu mají přístup do jednotlivých částí aplikace.</p>
    </div>
</header>

<main class="container">
    @include('partials.flash')
    @foreach ($loadErrors as $error)
        <p class="message error">{{ $error }}</p>
    @endforeach

    <nav class="tabs">
        <a href="{{ route('admin.index', ['tab' => 'permissions']) }}"@class(['active' => $tab === 'permissions'])>Oprávnění</a>
        <a href="{{ route('admin.index', ['tab' => 'lookups']) }}"@class(['active' => $tab === 'lookups'])>Číselníky</a>
        <a href="{{ route('admin.index', ['tab' => 'agenda']) }}"@class(['active' => $tab === 'agenda'])>Osnova zápisu</a>
        <a href="{{ route('admin.index', ['tab' => 'members']) }}"@class(['active' => $tab === 'members'])>Členové rady</a>
        <a href="{{ route('admin.index', ['tab' => 'connections']) }}"@class(['active' => $tab === 'connections'])>Připojení</a>
    </nav>

    @if (! $loadErrors)
        @include('admin.'.$tab)
    @endif
</main>
@endsection
