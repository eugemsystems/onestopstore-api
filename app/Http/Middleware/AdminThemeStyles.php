<?php

namespace App\Http\Middleware;

use App\Support\DarkStyles;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AdminThemeStyles
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        if ($response instanceof Response
            && str_contains((string) $response->headers->get('Content-Type', 'text/html'), 'text/html')
            && is_string($content = $response->getContent()) && $content !== '') {
            // Keeps the view object on the response, which setContent() would drop.
            $original = $response->original;
            $response->setContent(DarkStyles::apply($content));
            $response->original = $original;
        }

        return $response;
    }
}
