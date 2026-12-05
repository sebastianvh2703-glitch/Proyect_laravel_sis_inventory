<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class CredencialesUsuario extends Mailable
{
    public function __construct(
        public string $nombre,
        public string $nickname,
        public string $clave
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Sus credenciales de acceso a Inventra');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.credencialesUsuario', with: ['enlace' => rtrim((string) config('app.url'), '/')]);
    }
}
