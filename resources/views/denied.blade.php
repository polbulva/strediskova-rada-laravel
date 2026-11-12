@extends('layouts.app')

@section('title', 'Přístup odepřen')

@section('content')
<main class="container"><section class="card"><h2>Přístup odepřen</h2>
    <p>Vaše role nemá oprávnění k této části aplikace.</p>
    <p><a class="button" href="{{ route('portal') }}">Zpět na rozcestník</a></p></section></main>
@endsection
