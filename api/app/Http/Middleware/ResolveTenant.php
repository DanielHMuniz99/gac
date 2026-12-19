<?php

namespace App\Http\Middleware;

use App\Models\Tenant;
use App\Services\TenantDatabaseManager;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenant
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('tenancy.enabled') || $request->is('up')) {
            return $next($request);
        }

        $rootDomain = strtolower(trim((string) config('tenancy.root_domain'), '.'));
        $host = strtolower(rtrim($request->getHost(), '.'));

        if ($rootDomain !== '' && $host === 'admin.'.$rootDomain) {
            return $this->withDatabaseContext(
                $request,
                $next,
                config('tenancy.registry_connection'),
                'platform-admin',
                null,
                true,
            );
        }

        $slug = $this->slugFromHost($host, $rootDomain);
        $tenant = $slug
            ? Tenant::query()
                ->where('slug', $slug)
                ->where('is_active', true)
                ->where('status', 'active')
                ->whereNotNull('database_username')
                ->whereNotNull('database_password')
                ->first()
            : null;

        if (! $tenant) {
            return response()->json(['message' => 'Empresa não encontrada.'], 404);
        }

        return $this->withDatabaseContext(
            $request,
            $next,
            config('tenancy.runtime_connection'),
            $tenant->slug,
            $tenant,
            false,
        );
    }

    private function withDatabaseContext(
        Request $request,
        Closure $next,
        string $connection,
        string $cookieSuffix,
        ?Tenant $tenant,
        bool $platformAdmin,
    ): Response {
        $previousConnection = DB::getDefaultConnection();
        $previousCookie = config('session.cookie');
        $previousSessionConnection = config('session.connection');
        $previousCachePrefix = config('cache.prefix');
        $previousCacheConnection = config('cache.stores.database.connection');
        $previousCacheLockConnection = config('cache.stores.database.lock_connection');
        $runtimeConnection = config('tenancy.runtime_connection');

        try {
            if ($tenant) {
                app(TenantDatabaseManager::class)->connect($tenant);
            } else {
                DB::setDefaultConnection($connection);
            }

            $contextName = $platformAdmin ? 'platform-admin' : 'tenant-'.$cookieSuffix;
            config([
                'session.cookie' => $previousCookie.'-'.$contextName,
                'session.connection' => $connection,
                'cache.prefix' => $previousCachePrefix.$contextName.'-',
                'cache.stores.database.connection' => $connection,
                'cache.stores.database.lock_connection' => $connection,
            ]);
            app('session')->forgetDrivers();
            app('cache')->forgetDriver();
            Auth::forgetGuards();
            if ($tenant) {
                $request->attributes->set('tenant', $tenant);
            }
            $request->attributes->set('platform_admin_host', $platformAdmin);

            return $next($request);
        } finally {
            Auth::forgetGuards();
            app('session')->forgetDrivers();
            app('cache')->forgetDriver();
            config([
                'session.cookie' => $previousCookie,
                'session.connection' => $previousSessionConnection,
                'cache.prefix' => $previousCachePrefix,
                'cache.stores.database.connection' => $previousCacheConnection,
                'cache.stores.database.lock_connection' => $previousCacheLockConnection,
            ]);
            DB::setDefaultConnection($previousConnection);
            if ($connection === $runtimeConnection) {
                DB::purge($runtimeConnection);
            }
        }
    }

    private function slugFromHost(string $host, string $rootDomain): ?string
    {
        $suffix = '.'.$rootDomain;

        if ($rootDomain === '' || ! str_ends_with($host, $suffix)) {
            return null;
        }

        $slug = substr($host, 0, -strlen($suffix));

        return preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\z/', $slug) === 1
            ? $slug
            : null;
    }
}
