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

            return redirect()->route('home');
        }

        return $next($request);
    }
}
