<?php

namespace App\Http\Middleware;

use App\Jobs\RecordAuditEvent;
use App\Models\Tenant;
use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuditRequest
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('audit.enabled') || ! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $next($request);
        }

        $platform = $request->attributes->get('platform_admin_host', false);
        $guard = Auth::guard($platform ? 'platform' : null);
        $actorBefore = $guard->user();
        $response = $next($request);
        $actor = $guard->user() ?? $actorBefore;
        $tenant = $request->attributes->get('tenant');
        $route = $request->route();
        $target = $route?->parameter('uid');
        $targetTenant = $route?->parameter('tenant');
        $routeUri = $route?->uri();

        if ($response instanceof JsonResponse && $response->isSuccessful()) {
            $body = $response->getData(true);
            $createdKey = match ($routeUri) {
                'api/patients' => 'patient.uid',
                'api/therapists' => 'therapist.uid',
                'api/anamnesis-templates' => 'template.uid',
                default => null,
            };
            if ($createdKey && ! $target) {
                $target = data_get($body, $createdKey);
            }
            if ($routeUri === 'api/platform/tenants') {
                $targetTenant = data_get($body, 'tenant.id');
            }
        }

        $event = [
            '_id' => (string) Str::uuid(),
            'occurred_at' => (int) now()->valueOf(),
            'scope' => $platform ? 'platform' : 'tenant',
            'tenant_id' => $tenant instanceof Tenant ? $tenant->id : null,
            'actor_id' => $actor instanceof Authenticatable ? $actor->getAuthIdentifier() : null,
            'actor_type' => $actor ? ($platform ? 'platform_admin' : 'tenant_user') : null,
            'method' => $request->method(),
            'route' => $routeUri,
            'status' => $response->getStatusCode(),
            'resource_uid' => is_string($target) && preg_match('/\A[0-9a-f]{32}\z/', $target) ? $target : null,
            'target_tenant_id' => $targetTenant instanceof Tenant ? $targetTenant->id : (is_int($targetTenant) ? $targetTenant : null),
        ];

        try {
            RecordAuditEvent::dispatch($event);
        } catch (Throwable $exception) {
            Log::error('Falha ao enfileirar evento de auditoria.', [
                'audit_event_id' => $event['_id'],
                'exception' => $exception::class,
            ]);
        }

        return $response;
    }
}
