<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    /**
     * Handle an incoming request and authorize the required application permission.
     */
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        Gate::authorize($permission);

        return $next($request);
    }
}
