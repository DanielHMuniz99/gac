<?php

namespace Tests\Feature;

use App\Http\Middleware\EnsureTenantHost;
use App\Jobs\RecordAuditEvent;
use App\Models\Tenant;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class AuditRequestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['audit.enabled' => true]);
        Queue::fake();
    }

    public function test_audit_can_be_disabled_without_dispatching_jobs(): void
    {
        config(['audit.enabled' => false]);

        $this->postJson('/api/session', ['email' => 'bad@example.test', 'password' => 'secret'])->assertUnprocessable();
        Queue::assertNothingPushed();
    }

    public function test_records_tenant_user_and_created_resource_without_patient_data(): void
    {
        $tenant = new Tenant;
        $tenant->id = 42;
        $this->app->instance(EnsureTenantHost::class, new class($tenant)
        {
            public function __construct(private Tenant $tenant) {}

            public function handle(Request $request, Closure $next)
            {
                $request->attributes->set('tenant', $this->tenant);

                return $next($request);
            }
        });
        $user = User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]);
        $response = $this->actingAs($user)->postJson('/api/patients', [
            'name' => 'Paciente privado', 'birth_date' => '2010-01-01', 'email' => 'private@example.test',
        ])->assertCreated();
        $uid = $response->json('patient.uid');

        Queue::assertPushedOn('audit', RecordAuditEvent::class, function (RecordAuditEvent $job) use ($user, $uid): bool {
            return $job->connection === 'rabbitmq'
                && $job->event['tenant_id'] === 42
                && $job->event['actor_id'] === $user->id
                && $job->event['actor_type'] === 'tenant_user'
                && $job->event['method'] === 'POST'
                && $job->event['route'] === 'api/patients'
                && $job->event['status'] === 201
                && $job->event['resource_uid'] === $uid
                && is_int($job->event['occurred_at'])
                && ! str_contains(json_encode($job->event), 'Paciente privado')
                && ! str_contains(json_encode($job->event), 'private@example.test');
        });
    }

    public function test_records_failed_login_and_keeps_actor_on_logout(): void
    {
        $this->postJson('/api/session', ['email' => 'bad@example.test', 'password' => 'sensitive-password'])
            ->assertUnprocessable();
        Queue::assertPushed(RecordAuditEvent::class, fn (RecordAuditEvent $job): bool => $job->event['route'] === 'api/session'
            && $job->event['status'] === 422
            && $job->event['actor_id'] === null
            && ! str_contains(json_encode($job->event), 'sensitive-password'));

        $user = User::factory()->create(['is_active' => true]);
        $this->actingAs($user)->deleteJson('/api/session')->assertOk();
        Queue::assertPushed(RecordAuditEvent::class, fn (RecordAuditEvent $job): bool => $job->event['method'] === 'DELETE'
            && $job->event['actor_id'] === $user->id);
    }

    public function test_queue_failure_is_reported_without_reversing_successful_business_action(): void
    {
        $user = User::factory()->create(['role' => 'master', 'is_active' => true, 'must_change_password' => false]);
        Bus::shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Queue unavailable'));
        Log::shouldReceive('error')->once()->withArgs(fn (string $message, array $context): bool => $message === 'Falha ao enfileirar evento de auditoria.'
            && $context['exception'] === RuntimeException::class);

        $this->actingAs($user)->postJson('/api/patients', [
            'name' => 'Paciente', 'birth_date' => '2010-01-01',
        ])->assertCreated();
        $this->assertDatabaseCount('patients', 1);
    }
}
