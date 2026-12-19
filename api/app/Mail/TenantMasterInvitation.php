<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class TenantMasterInvitation extends Mailable implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public string $name,
        public string $url,
    ) {
        $this->onConnection(config('queue.welcome_mail_connection'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Convite para acessar sua empresa no GACC');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.tenant-master-invitation',
            with: ['name' => $this->name, 'url' => $this->url],
        );
    }
}
