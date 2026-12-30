<?php

namespace App\Modulos\Sitio\Infraestructura\Correos;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class CorreoDeReclamacion extends Mailable
{
    /**
     * @param  list<string>  $parrafos
     * @param  array<string, string>  $filas
     * @param  array{0: string, 1: string}|null  $boton
     */
    public function __construct(private readonly string $asunto, public readonly string $encabezado, public readonly array $parrafos, public readonly array $filas, public readonly string $nota, public readonly ?array $boton = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->asunto);
    }

    public function content(): Content
    {
        return new Content(view: 'sitio::reclamacion', text: 'sitio::reclamacion-texto', with: ['logo' => app_path('Modulos/Acceso/Infraestructura/Correos/logo.png')]);
    }
}
