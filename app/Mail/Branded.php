<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Correo con la plantilla de la marca (encabezado, código destacado, botón opcional, pie).
 * Para códigos, avisos y enlaces; los correos de la app de clientes usan sus propias vistas (Code, Activation).
 */
class Branded extends Mailable
{
    /**
     * @param string[] $lines Párrafos del cuerpo.
     * @param array{code?: string, expires?: int, button?: array{0: string, 1: string}, note?: string} $extra
     */
    public function __construct(
        private string $mailSubject,
        private string $heading,
        private array $lines,
        private array $extra = [],
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->mailSubject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mails.generic',
            with: [
                'heading' => $this->heading,
                'lines' => $this->lines,
                'code' => $this->extra['code'] ?? null,
                'expires' => $this->extra['expires'] ?? null,
                'buttonLabel' => $this->extra['button'][0] ?? null,
                'buttonUrl' => $this->extra['button'][1] ?? null,
                'note' => $this->extra['note'] ?? null,
            ],
        );
    }
}
