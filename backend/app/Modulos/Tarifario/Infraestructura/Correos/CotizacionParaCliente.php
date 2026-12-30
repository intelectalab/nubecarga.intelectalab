<?php

namespace App\Modulos\Tarifario\Infraestructura\Correos;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Lo recibe el cliente de la empresa: va a nombre de la empresa, no de NubeCarga. */
final class CotizacionParaCliente extends Mailable
{
    public function __construct(
        public readonly string $numero, public readonly string $empresa, public readonly string $mensaje,
        public readonly string $responde, public readonly string $responderA, private readonly string $pdf, private readonly string $archivo,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(config('mail.from.address'), "{$this->empresa} (por NubeCarga)"),
            replyTo: [new Address($this->responderA, $this->responde)],
            subject: "Cotización {$this->numero} de {$this->empresa}",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'tarifario::cotizacion', text: 'tarifario::cotizacion-texto');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->archivo)->withMime('application/pdf')];
    }
}
