<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureLoggedIn
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Access::user()) {
            session()->flash('flash', ['message' => 'Pro vstup se nejdřív přihlaste.', 'type' => 'error']);

            // po přihlášení se vrátíme na požadovanou stránku (např. adresu z QR kódu na štítku)
            $returnToPage = $request->isMethod('GET') && ! $request->routeIs('portal');

            return redirect()->route('home', $returnToPage ? ['next' => $request->getRequestUri()] : []);
        }

        return $next($request);
    }
}
