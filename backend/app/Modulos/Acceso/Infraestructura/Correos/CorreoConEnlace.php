<?php

namespace App\Modulos\Acceso\Infraestructura\Correos;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class CorreoConEnlace extends Mailable
{
    public function __construct(
        public readonly string $tipo,
        public readonly string $nombre,
        public readonly string $empresa,
        public readonly string $direccion,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->tipo === 'INVITACION'
            ? "{$this->empresa} le dio acceso a NubeCarga"
            : 'Cree una contraseña nueva en NubeCarga');
    }

    public function content(): Content
    {
        return new Content(view: 'acceso::enlace', text: 'acceso::enlace-texto', with: ['logo' => __DIR__.'/logo.png']);
    }
}
