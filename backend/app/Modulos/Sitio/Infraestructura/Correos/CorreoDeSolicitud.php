<?php

namespace App\Modulos\Sitio\Infraestructura\Correos;

use App\Modulos\Sitio\Aplicacion\ContenidoPublico;
use App\Modulos\Sitio\Dominio\Flota;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

final class CorreoDeSolicitud extends Mailable
{
    /** @param array<string, string|null> $solicitud */
    public function __construct(public readonly array $solicitud) {}

    public function envelope(): Envelope
    {
        // Al responder, la respuesta va a la persona que escribió.
        return new Envelope(
            replyTo: [new Address($this->solicitud['email'], $this->solicitud['nombre'])],
            subject: "Solicitud de demostración: {$this->solicitud['empresa']}",
        );
    }

    public function content(): Content
    {
        $s = $this->solicitud;

        return new Content(view: 'sitio::solicitud', text: 'sitio::solicitud-texto', with: [
            'logo' => app_path('Modulos/Acceso/Infraestructura/Correos/logo.png'),
            'direccion' => config('acceso.url_web').'/superadmin/solicitudes/'.$s['id'],
            'filas' => [
                'Nombre' => $s['nombre'],
                'Empresa' => $s['empresa'],
                'RUC' => $s['ruc'] ?? 'No lo indicó',
                'WhatsApp' => $s['telefono'] ?? 'No lo indicó',
                'Correo' => $s['email'],
                'Unidades en flota' => Flota::from($s['flota'])->nombre(),
                'Plan de interés' => ContenidoPublico::nombresDePlanes()[$s['plan_interes']],
                'Qué necesita resolver' => $s['mensaje'] ?? 'No lo indicó',
            ],
        ]);
    }
}
