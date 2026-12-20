<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Client;
use Throwable;

class RecordAuditEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [5, 15, 30];

    public function __construct(public array $event)
    {
        $this->onConnection('rabbitmq');
        $this->onQueue('audit');
    }

    public function handle(): void
    {
        $client = new Client(config('audit.mongodb_uri'), [
            'serverSelectionTimeoutMS' => 3000,
            'connectTimeoutMS' => 3000,
        ]);
        $event = $this->event;
        $event['occurred_at'] = new UTCDateTime($event['occurred_at']);

        $client->selectCollection(config('audit.database'), 'audit_events')->updateOne(
            ['_id' => $event['_id']],
            ['$setOnInsert' => $event],
            ['upsert' => true],
        );
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Falha ao gravar evento de auditoria no MongoDB.', [
            'audit_event_id' => $this->event['_id'],
            'exception' => $exception ? $exception::class : null,
        ]);
    }
}
