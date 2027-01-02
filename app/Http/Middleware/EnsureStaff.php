<?php

namespace App\Http\Middleware;

use App\Support\AccessGuard;
use Closure;
use Illuminate\Http\Request;

class EnsureStaff
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(AccessGuard::isStaff($request->user()), 403);

        return $next($request);
    }
}
