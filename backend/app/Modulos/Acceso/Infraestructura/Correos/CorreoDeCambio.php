<?php

namespace App\Modulos\Acceso\Infraestructura\Correos;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class CorreoDeCambio extends Mailable
{
    public function __construct(public readonly string $nombre, public readonly string $empresa, public readonly string $que, public readonly bool $esSobreUsted = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Cambio en los accesos de {$this->empresa}");
    }

    public function content(): Content
    {
        return new Content(view: 'acceso::cambio', text: 'acceso::cambio-texto', with: ['logo' => __DIR__.'/logo.png']);
    }
}
