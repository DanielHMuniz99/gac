<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTenantHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('tenancy.enabled')) {
            return $next($request);
        }

        if (! $request->attributes->has('tenant')) {
            return response()->json(['message' => 'Empresa não encontrada.'], 404);
        }

        return $next($request);
    }
}
