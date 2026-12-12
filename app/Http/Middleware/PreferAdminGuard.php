<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class PreferAdminGuard
{
    /**
     * Admins only ever authenticate on the 'admin' guard, never 'web', so guard-less
     * helpers (Auth::check(), Auth::user(), $request->user()) never see them as
     * logged in unless this runs before 'auth'/'auth:admin' on the route. Only
     * switches when there is no 'web' session at all, so a browser that somehow
     * holds both a general-user and an admin session keeps resolving as the
     * general user it already did, rather than flipping to the admin.
     *
     * @param  Request  $request  the current HTTP request.
     * @param  Closure  $next  the next middleware/handler in the pipeline.
     * @return Response the next handler's response.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::guard('web')->check() && Auth::guard('admin')->check()) {
            Auth::shouldUse('admin');
        }

        return $next($request);
    }
}
