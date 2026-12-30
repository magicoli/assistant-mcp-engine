<?php

namespace Magicoli\AssistantMcpEngine\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Answers in JSON, never with a redirect, also when the caller asked for nothing in particular. */
class ExpectsJson
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
