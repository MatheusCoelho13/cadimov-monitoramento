<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class AlertaMail extends Mailable
{
    /** @param  list<string>  $linhas */
    public function __construct(public string $titulo, public array $linhas) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titulo);
    }

    public function content(): Content
    {
        return new Content(text: 'emails.alerta');
    }
}
