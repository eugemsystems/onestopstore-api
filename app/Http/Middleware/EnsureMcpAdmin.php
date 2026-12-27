<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only admin users may use the MCP orders connector (orders hold customer personal data).
 */
class EnsureMcpAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('mcp');

        if (!$user || !$user->hasRole('admin')) {
            return response()->json(['message' => 'Only admin users can use this connector.'], 403);
        }

        return $next($request);
    }
}
