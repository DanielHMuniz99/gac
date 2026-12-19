<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePlatformAdminHost
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->attributes->get('platform_admin_host', false)) {
            return response()->json(['message' => 'Não encontrado.'], 404);
        }

        return $next($request);
    }
}
