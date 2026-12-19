<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeTherapist extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    // A senha temporária nunca entra no payload, pois ele fica armazenado na fila.
    public function __construct(public string $name)
    {
        $this->onConnection(config('queue.welcome_mail_connection'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Bem-vindo(a) à plataforma');
    }

    public function content(): Content
    {
        return new Content(text: 'mail.welcome-therapist');
    }
}
