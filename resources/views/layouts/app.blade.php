<!doctype html>
<html lang="cs">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') – Středisková rada</title>
    <meta name="theme-color" content="{{ str_contains($bodyClass ?? '', 'landing') ? '#4a6741' : '#eaf0e9' }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Roboto:wght@400;500;700&display=swap">
    <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=block">
    <link rel="stylesheet" href="{{ asset('style.css') }}">
    <link rel="stylesheet" href="{{ asset('material.css') }}">
    @stack('head')
</head>
<body class="{{ $bodyClass ?? '' }}">
@php($user = \App\Support\Access::user())
@if ($user)
    @include('partials.topbar', ['user' => $user])
@endif
@yield('content')
<footer class="container footer">Středisková rada · <a href="{{ route('release-notes') }}" title="Novinky v aplikaci">verze {{ config('strediskova.version') }}</a></footer>
@stack('scripts')
<script src="{{ asset('app.js') }}"></script>
</body>
</html>
