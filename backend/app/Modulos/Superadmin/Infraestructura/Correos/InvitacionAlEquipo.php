<?php

namespace App\Modulos\Superadmin\Infraestructura\Correos;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class InvitacionAlEquipo extends Mailable
{
    public function __construct(public readonly string $nombre, public readonly string $direccion) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Active su acceso a la administración de NubeCarga');
    }

    public function content(): Content
    {
        return new Content(view: 'superadmin::invitacion', text: 'superadmin::invitacion-texto', with: ['logo' => app_path('Modulos/Acceso/Infraestructura/Correos/logo.png'), 'horas' => config('superadmin.invitacion_horas')]);
    }
}
