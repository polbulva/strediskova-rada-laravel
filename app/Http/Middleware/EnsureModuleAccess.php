<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureModuleAccess
{
    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! Access::canCurrent($module)) {
            return response()->view('denied', [], 403);
        }

        return $next($request);
    }
}
