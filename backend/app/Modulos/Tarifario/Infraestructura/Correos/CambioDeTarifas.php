<?php

namespace App\Modulos\Tarifario\Infraestructura\Correos;

use App\Modulos\Acceso\Infraestructura\Correos\CorreoDeCambio;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use ReflectionClass;

final class CambioDeTarifas extends Mailable
{
    public function __construct(public readonly string $nombre, public readonly string $empresa, public readonly string $quien, public readonly int $cuantas) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Cambio en las tarifas de {$this->empresa}");
    }

    public function content(): Content
    {
        return new Content(view: 'tarifario::cambio', text: 'tarifario::cambio-texto', with: [
            'que' => "{$this->quien} cambió ".($this->cuantas === 1 ? '1 tarifa' : "{$this->cuantas} tarifas").'.',
            // El mismo marco y logo de los demás correos.
            'logo' => dirname((new ReflectionClass(CorreoDeCambio::class))->getFileName()).'/logo.png',
        ]);
    }
}
